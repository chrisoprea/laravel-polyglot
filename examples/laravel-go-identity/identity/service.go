// Package identity implements the identity.user operations.
package identity

import (
	"context"
	"encoding/json"
	"errors"
	"log/slog"
	"os"
	"time"

	"connectrpc.com/connect/v2"
	"connectrpc.com/connect/v2/connectproto"
	"google.golang.org/protobuf/types/known/timestamppb"

	userv1 "polyglot/gen/go/identity/user/v1"
	errorsv1 "polyglot/gen/go/polyglot/errors/v1"
)

const (
	findOperation   = "identity.user.find"
	exportOperation = "identity.user.export"
)

type userRow struct {
	ID              string     `json:"id"`
	Email           string     `json:"email"`
	Name            string     `json:"name"`
	EmailVerifiedAt *time.Time `json:"email_verified_at"`
	CreatedAt       time.Time  `json:"created_at"`
	UpdatedAt       time.Time  `json:"updated_at"`
}

// DomainError is an error declared by the contract.
type DomainError struct {
	Detail  *errorsv1.Error
	Message string
}

func (e *DomainError) Error() string { return e.Message }

func domainError(operation string, code errorsv1.Code, reason, message string) *DomainError {
	return &DomainError{Detail: &errorsv1.Error{Code: code, Reason: reason, Message: message, Operation: operation}, Message: message}
}

type UserService struct {
	users map[string]userRow
}

func NewUserService(users map[string]userRow) *UserService {
	return &UserService{users: users}
}

func (s *UserService) lookup(operation, id string) (userRow, error) {
	if id == "" || len(id) > 64 {
		return userRow{}, domainError(operation, errorsv1.Code_CODE_INVALID_ARGUMENT, "request.invalid", "user_id must be 1..64 chars")
	}
	row, ok := s.users[id]
	if !ok {
		return userRow{}, domainError(operation, errorsv1.Code_CODE_NOT_FOUND, "user.not_found", "user not found")
	}
	return row, nil
}

// FindUser implements identity.user.find.
func (s *UserService) FindUser(req *userv1.FindRequest) (*userv1.FindResponse, error) {
	row, err := s.lookup(findOperation, req.GetUserId())
	if err != nil {
		return nil, err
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

// ExportUser implements identity.user.export.
func (s *UserService) ExportUser(req *userv1.ExportRequest) (*userv1.ExportResponse, error) {
	row, err := s.lookup(exportOperation, req.GetUserId())
	if err != nil {
		return nil, err
	}
	line := row.ID + "," + row.Email + "," + row.Name + "\n"
	return &userv1.ExportResponse{UserId: row.ID, Location: "exports/" + row.ID + ".csv", Size: uint64(len(line))}, nil
}

// Find serves FindUser over Connect.
func (s *UserService) Find(ctx context.Context, req *userv1.FindRequest) (*userv1.FindResponse, error) {
	if info, ok := connect.CallInfoForServerContext(ctx); ok {
		slog.InfoContext(ctx, "call", "operation", findOperation,
			"correlation_id", info.RequestHeader().Get("X-Correlation-Id"))
	}
	resp, err := s.FindUser(req)
	return resp, connectError(err)
}

// Export serves ExportUser over Connect.
func (s *UserService) Export(_ context.Context, req *userv1.ExportRequest) (*userv1.ExportResponse, error) {
	resp, err := s.ExportUser(req)
	return resp, connectError(err)
}

func connectError(err error) error {
	var domain *DomainError
	if !errors.As(err, &domain) {
		return err
	}
	cerr := connect.NewError(connect.Code(domain.Detail.GetCode()), domain.Message)
	if detail, derr := connectproto.NewErrorDetail(domain.Detail); derr == nil {
		cerr = cerr.WithDetail(detail)
	}
	return cerr
}

func LoadUsers(path string) (map[string]userRow, error) {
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
