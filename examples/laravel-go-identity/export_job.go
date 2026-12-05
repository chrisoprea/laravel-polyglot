package main

import (
	"bytes"
	"context"
	"encoding/base64"
	"errors"
	"fmt"
	"net/http"
	"time"

	"go.laravel.com/queue"
	"google.golang.org/protobuf/proto"
	"google.golang.org/protobuf/types/known/anypb"
	"google.golang.org/protobuf/types/known/timestamppb"

	"polyglot/examples/laravel-go-identity/identity"
	userv1 "polyglot/gen/go/identity/user/v1"
	envelopev1 "polyglot/gen/go/polyglot/envelope/v1"
	errorsv1 "polyglot/gen/go/polyglot/errors/v1"
)

var users *identity.UserService

// ExportUser is the queued job of identity.user.export.
type ExportUser struct {
	// Base64 of the binary polyglot.envelope.v1.Envelope.
	Envelope string `json:"envelope"`
}

func (ExportUser) JobName() string { return "identity.user.export" }

// JobOptions returns the attempts requested by the envelope.
func (j ExportUser) JobOptions() queue.Options {
	env, err := decodeEnvelope(j.Envelope)
	if err != nil || env.GetMaxAttempts() == 0 {
		return queue.Options{Tries: 1}
	}
	return queue.Options{Tries: int(env.GetMaxAttempts()), Backoff: []time.Duration{time.Second}}
}

func (j ExportUser) Handle(ctx context.Context) error {
	env, err := decodeEnvelope(j.Envelope)
	req := &userv1.ExportRequest{}
	if err == nil {
		err = env.GetPayload().UnmarshalTo(req)
	}
	if err != nil {
		return queue.Fail(err)
	}

	completion := &envelopev1.Completion{
		Id:              queue.NewID(),
		RequestId:       env.GetId(),
		Operation:       env.GetOperation(),
		ContractVersion: env.GetContractVersion(),
		Context:         env.GetContext(),
	}

	if deadline := env.GetContext().GetDeadline(); deadline != nil && time.Now().After(deadline.AsTime()) {
		completion.Outcome = failure(env, errorsv1.Code_CODE_DEADLINE_EXCEEDED, "polyglot.deadline", "deadline passed before the job started")
	} else if resp, err := users.ExportUser(req); err == nil {
		result, err := anypb.New(resp)
		if err != nil {
			return err
		}
		completion.Outcome = &envelopev1.Completion_Result{Result: result}
	} else if domain := (*identity.DomainError)(nil); errors.As(err, &domain) {
		completion.Outcome = &envelopev1.Completion_Error{Error: domain.Detail}
	} else {
		return err
	}

	completion.CompletedAt = timestamppb.Now()
	return report(ctx, completion)
}

// Failed reports the failure once the job runs out of attempts.
func (j ExportUser) Failed(ctx context.Context, cause error) error {
	env, err := decodeEnvelope(j.Envelope)
	if err != nil {
		return nil
	}
	return report(ctx, &envelopev1.Completion{
		Id:              queue.NewID(),
		RequestId:       env.GetId(),
		Operation:       env.GetOperation(),
		ContractVersion: env.GetContractVersion(),
		Context:         env.GetContext(),
		CompletedAt:     timestamppb.Now(),
		Outcome:         failure(env, errorsv1.Code_CODE_INTERNAL, "polyglot.worker_failed", "the operation failed"),
	})
}

func failure(env *envelopev1.Envelope, code errorsv1.Code, reason, message string) *envelopev1.Completion_Error {
	return &envelopev1.Completion_Error{Error: &errorsv1.Error{Code: code, Reason: reason, Message: message, Operation: env.GetOperation()}}
}

func decodeEnvelope(encoded string) (*envelopev1.Envelope, error) {
	raw, err := base64.StdEncoding.DecodeString(encoded)
	if err != nil {
		return nil, err
	}
	env := &envelopev1.Envelope{}
	return env, proto.Unmarshal(raw, env)
}

// report posts the completion to the application that dispatched the job.
func report(ctx context.Context, completion *envelopev1.Completion) error {
	body, err := proto.Marshal(completion)
	if err != nil {
		return err
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, env("POLYGLOT_COMPLETIONS_URL", "http://127.0.0.1:8000/polyglot/completions"), bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/proto")
	req.Header.Set("Authorization", "Bearer "+env("POLYGLOT_COMPLETIONS_TOKEN", ""))
	req.Header.Set("X-Correlation-Id", completion.GetContext().GetCorrelationId())

	resp, err := http.DefaultClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	if resp.StatusCode/100 != 2 {
		return fmt.Errorf("completion for %s rejected: %s", completion.GetRequestId(), resp.Status)
	}
	return nil
}
