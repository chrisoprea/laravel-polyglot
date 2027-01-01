module polyglot/examples/go-identity

go 1.26.0

require (
	connectrpc.com/connect/v2 v2.2.0
	google.golang.org/protobuf v1.36.12
	polyglot/gen/go v0.0.0
)

require github.com/coder/websocket v1.8.15 // indirect

replace polyglot/gen/go => ../gen/go
