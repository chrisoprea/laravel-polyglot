module polyglot/examples/go-client

go 1.26.0

require (
	connectrpc.com/connect/v2 v2.2.0
	polyglot/gen/go v0.0.0
)

require (
	github.com/coder/websocket v1.8.15 // indirect
	google.golang.org/protobuf v1.36.12 // indirect
)

replace polyglot/gen/go => ../gen/go
