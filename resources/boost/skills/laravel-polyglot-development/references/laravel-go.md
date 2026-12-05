# Implementing operations in Laravel Go

Tested with `go.laravel.com v0.1.1` and Go 1.27. Laravel Go is in beta: pin the exact version. The complete example is `examples/laravel-go-identity` in the `chrisoprea/laravel-polyglot` repository.

The Laravel Go application depends only on code generated from the contracts and on Laravel Go. It never imports anything from the bridge.

## Code generation

Generate Go code with `protocolbuffers/go` and `connectrpc/go` into its own module:

```yaml
version: v2
managed:
  enabled: true
  override:
    - file_option: go_package_prefix
      value: app/gen/go
plugins:
  - remote: buf.build/protocolbuffers/go:v1.36.12
    out: gen/go
    opt: paths=source_relative
  - remote: buf.build/connectrpc/go:v2.0.2
    out: gen/go
    opt: paths=source_relative
inputs:
  - directory: contracts
  - directory: vendor/chrisoprea/laravel-polyglot/proto
```

## Synchronous operations

Implement the generated Connect service. Keep business logic in a plain method so the queued job can reuse it.

```go
type InvoiceService struct {
	invoices *Invoices
}

func (s *InvoiceService) Find(ctx context.Context, req *invoicev1.FindRequest) (*invoicev1.FindResponse, error) {
	invoice, err := s.invoices.Find(ctx, req.GetInvoiceId())
	if errors.Is(err, ErrNotFound) {
		return nil, domainError(connect.CodeNotFound, "invoice.not_found", "invoice not found")
	}
	if err != nil {
		return nil, err
	}

	return &invoicev1.FindResponse{InvoiceId: invoice.ID, TotalCents: invoice.TotalCents}, nil
}
```

Attach the contract's error detail so PHP receives the same `reason` as from the PHP implementation:

```go
func domainError(code connect.Code, reason, message string) error {
	err := connect.NewError(code, errors.New(message))
	if detail, derr := connectproto.NewErrorDetail(&errorsv1.Error{
		Code:      errorsv1.Code(code),
		Reason:    reason,
		Message:   message,
		Operation: "billing.invoice.find",
	}); derr == nil {
		err = err.WithDetail(detail)
	}

	return err
}
```

Mount the handler on the **bare** routes. Web routes add sessions and CSRF, and API routes add the `/api` prefix and their own error format, both of which break Connect.

```go
func main() {
	server := connect.NewServer()
	invoicev1connect.RegisterInvoiceServiceHandler(server, &InvoiceService{invoices: NewInvoices()})

	rpc := http.NewServeMux()
	connecthttp.Mount(rpc, server)

	laravel.Run(laravel.Options{
		Jobs: []any{ExportInvoice{}},
		Routes: laravel.Routes{
			Health: "/up",
			Bare: func(route *routing.Router, _ *config.Config) {
				for spec := range server.Specs() {
					route.Handle("POST "+spec.Procedure, rpc)
				}
			},
		},
	})
}
```

The same handler serves Connect, gRPC and gRPC-Web, so other Go services call it through the generated client, without the bridge.

## Asynchronous operations

The bridge pushes an ordinary Laravel Go job named after the operation. Its only field is `envelope`: the base64 of a binary `polyglot.envelope.v1.Envelope` that carries the request, tenant, correlation id, deadline, idempotency key and attempts.

```go
type ExportInvoice struct {
	Envelope string `json:"envelope"`
}

func (ExportInvoice) JobName() string { return "billing.invoice.export" }

func (j ExportInvoice) JobOptions() queue.Options {
	env, err := decodeEnvelope(j.Envelope)
	if err != nil || env.GetMaxAttempts() == 0 {
		return queue.Options{Tries: 1}
	}

	return queue.Options{Tries: int(env.GetMaxAttempts()), Backoff: []time.Duration{time.Second}}
}

func (j ExportInvoice) Handle(ctx context.Context) error {
	env, err := decodeEnvelope(j.Envelope)
	req := &invoicev1.ExportRequest{}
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

	resp, err := invoices.Export(ctx, req)
	if err != nil {
		return err
	}

	result, err := anypb.New(resp)
	if err != nil {
		return err
	}

	completion.Outcome = &envelopev1.Completion_Result{Result: result}
	completion.CompletedAt = timestamppb.Now()

	return report(ctx, completion)
}

func (j ExportInvoice) Failed(ctx context.Context, cause error) error {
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
		Outcome: &envelopev1.Completion_Error{Error: &errorsv1.Error{
			Code:      errorsv1.Code_CODE_INTERNAL,
			Reason:    "polyglot.worker_failed",
			Message:   "the operation failed",
			Operation: env.GetOperation(),
		}},
	})
}

func decodeEnvelope(encoded string) (*envelopev1.Envelope, error) {
	raw, err := base64.StdEncoding.DecodeString(encoded)
	if err != nil {
		return nil, err
	}
	env := &envelopev1.Envelope{}

	return env, proto.Unmarshal(raw, env)
}
```

`report` posts `proto.Marshal(completion)` to `POLYGLOT_COMPLETIONS_URL` (the PHP app's `/polyglot/completions`) with `Content-Type: application/proto` and `Authorization: Bearer $POLYGLOT_COMPLETIONS_TOKEN`, and returns an error on any non-2xx response so the queue retries.

Rules:

- Return `queue.Fail(err)` for an undecodable envelope: retrying cannot fix it.
- Check `env.GetContext().GetDeadline()` before working, and report `polyglot.deadline` if it passed.
- Report a domain error as `Completion_Error` with the contract's `errorsv1.Error`, not as a job failure.
- Without a failed-jobs database, set `cfg.Queue.Failed.Discard = true` in `Configure`: `Failed()` already reports the failure.

## Configuration traps

- `APP_URL` must be the hostname the bridge uses (for example `http://billing:8080`). With `APP_ENV=production`, Laravel Go rejects other hosts with 400.
- Request bodies are limited to 2 MiB by default (413 above). Keep the contract's `max_request_bytes` below it.
- The Redis connection is shared with the bridge's `laravel-native` queue, which must use no key prefix.
