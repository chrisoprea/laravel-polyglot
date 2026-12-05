// Command laravel-go-identity serves identity.user.find over Connect and
// runs identity.user.export on the queue.
package main

import (
	"net/http"
	"os"

	"connectrpc.com/connect/v2"
	"connectrpc.com/connect/v2/connecthttp"
	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/routing"

	"polyglot/examples/laravel-go-identity/identity"
	"polyglot/gen/go/identity/user/v1/userv1connect"
)

func main() {
	rows, err := identity.LoadUsers(env("FIXTURES", "../fixtures/users.json"))
	if err != nil {
		panic(err)
	}
	users = identity.NewUserService(rows)

	server := connect.NewServer()
	userv1connect.RegisterUserServiceHandler(server, users)

	rpc := http.NewServeMux()
	connecthttp.Mount(rpc, server)

	laravel.Run(laravel.Options{
		Jobs: []any{ExportUser{}},
		Configure: func(cfg *config.Config, _ *config.Env) {
			cfg.Queue.Failed.Discard = true
		},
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

func env(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return fallback
}
