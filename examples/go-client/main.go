// Command go-client calls identity.user.find on any implementation through the
// generated Connect client, and prints one JSON line per user id.
package main

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"time"

	"connectrpc.com/connect/v2"
	"connectrpc.com/connect/v2/connecthttp"
	"connectrpc.com/connect/v2/connectproto"

	userv1 "polyglot/gen/go/identity/user/v1"
	"polyglot/gen/go/identity/user/v1/userv1connect"
	errorsv1 "polyglot/gen/go/polyglot/errors/v1"
)

type result struct {
	UserID string `json:"user_id"`
	Email  string `json:"email,omitempty"`
	Name   string `json:"name,omitempty"`
	Code   string `json:"code,omitempty"`
	Reason string `json:"reason,omitempty"`
}

func main() {
	if len(os.Args) < 3 {
		fmt.Fprintln(os.Stderr, "usage: go-client <base-url> <user-id>...")
		os.Exit(2)
	}

	transport := connecthttp.NewTransport(&http.Client{Timeout: 5 * time.Second}, os.Args[1], connecthttp.WithProtoJSON())
	client := userv1connect.NewUserServiceClient(connect.NewClient(transport))

	encoder := json.NewEncoder(os.Stdout)

	for _, id := range os.Args[2:] {
		if err := encoder.Encode(find(client, id)); err != nil {
			os.Exit(1)
		}
	}
}

func find(client userv1connect.UserServiceClient, id string) result {
	ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()

	res, err := client.Find(ctx, &userv1.FindRequest{UserId: id})
	if err == nil {
		return result{UserID: id, Email: res.GetUser().GetEmail(), Name: res.GetUser().GetName()}
	}

	var connectErr *connect.Error
	if !errors.As(err, &connectErr) {
		return result{UserID: id, Code: connect.CodeUnknown.String(), Reason: err.Error()}
	}

	return result{UserID: id, Code: connectErr.Code().String(), Reason: reason(connectErr)}
}

func reason(err *connect.Error) string {
	for _, detail := range err.Details() {
		msg, derr := connectproto.UnmarshalErrorDetail(detail)
		if normalized, ok := msg.(*errorsv1.Error); derr == nil && ok {
			return normalized.GetReason()
		}
	}

	return ""
}
