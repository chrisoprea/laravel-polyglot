// Command go-identity serves identity.user.find over Connect, gRPC and gRPC-Web.
package main

import (
	"context"
	"encoding/json"
	"log/slog"
	"net/http"
	"os"
	"time"

	"connectrpc.com/connect/v2"
	"connectrpc.com/connect/v2/connecthttp"
	"connectrpc.com/connect/v2/connectproto"
	"google.golang.org/protobuf/types/known/timestamppb"

	userv1 "polyglot/gen/go/identity/user/v1"
	"polyglot/gen/go/identity/user/v1/userv1connect"
	errorsv1 "polyglot/gen/go/polyglot/errors/v1"
)

const operation = "identity.user.find"

type userRow struct {
	ID              string     `json:"id"`
	Email           string     `json:"email"`
	Name            string     `json:"name"`
	EmailVerifiedAt *time.Time `json:"email_verified_at"`
	CreatedAt       time.Time  `json:"created_at"`
	UpdatedAt       time.Time  `json:"updated_at"`
}

type userService struct {
	userv1connect.UnimplementedUserServiceHandler
	users map[string]userRow
}

func (s *userService) Find(ctx context.Context, req *userv1.FindRequest) (*userv1.FindResponse, error) {
	if info, ok := connect.CallInfoForServerContext(ctx); ok {
		slog.InfoContext(ctx, "call",
			"operation", operation,
			"correlation_id", info.RequestHeader().Get("X-Correlation-Id"),
			"caller", info.RequestHeader().Get("X-Caller-Service"))
	}

	id := req.GetUserId()
	if id == "" || len(id) > 64 {
		return nil, domainError(connect.CodeInvalidArgument, "request.invalid", "user_id must be 1..64 chars")
	}

	row, ok := s.users[id]
	if !ok {
		return nil, domainError(connect.CodeNotFound, "user.not_found", "user not found")
	}

	user := &userv1.User{
		Id:        row.ID,
		Email:     row.Email,
		Name:      row.Name,
		CreatedAt: timestamppb.New(row.CreatedAt),
		UpdatedAt: timestamppb.New(row.UpdatedAt),
	}
	if row.EmailVerifiedAt != nil {
		user.EmailVerifiedAt = timestamppb.New(*row.EmailVerifiedAt)
	}

	return &userv1.FindResponse{User: user}, nil
}

// domainError returns a Connect error carrying the normalized error detail.
func domainError(code connect.Code, reason, message string) error {
	err := connect.NewError(code, message)
	detail, derr := connectproto.NewErrorDetail(&errorsv1.Error{
		Code:      errorsv1.Code(code),
		Reason:    reason,
		Operation: operation,
	})
	if derr == nil {
		err = err.WithDetail(detail)
	}
	return err
}

func loadUsers(path string) (map[string]userRow, error) {
	raw, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	var rows []userRow
	if err := json.Unmarshal(raw, &rows); err != nil {
		return nil, err
	}
	users := make(map[string]userRow, len(rows))
	for _, r := range rows {
		users[r.ID] = r
	}
	return users, nil
}

func env(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return fallback
}

func main() {
	users, err := loadUsers(env("FIXTURES", "../fixtures/users.json"))
	if err != nil {
		slog.Error("load fixtures", "err", err)
		os.Exit(1)
	}

	server := connect.NewServer()
	userv1connect.RegisterUserServiceHandler(server, &userService{users: users})

	mux := http.NewServeMux()
	connecthttp.Mount(mux, server)
	mux.HandleFunc("GET /healthz", func(w http.ResponseWriter, _ *http.Request) { w.WriteHeader(http.StatusNoContent) })

	protocols := new(http.Protocols)
	protocols.SetHTTP1(true)
	protocols.SetUnencryptedHTTP2(true)

	addr := env("ADDR", ":8080")
	srv := &http.Server{
		Addr:              addr,
		Handler:           mux,
		Protocols:         protocols,
		ReadHeaderTimeout: 5 * time.Second,
	}

	slog.Info("identity service listening", "addr", addr, "users", len(users))
	if err := srv.ListenAndServe(); err != nil {
		slog.Error("server stopped", "err", err)
		os.Exit(1)
	}
}
