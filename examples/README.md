# Examples

The same two operations, `identity.user.find` (synchronous) and `identity.user.export` (asynchronous), implemented outside PHP. The PHP implementation lives in [`tests/Fixtures/Identity`](../tests/Fixtures/Identity), and the contract suites in [`tests/Contract`](../tests/Contract) check that every implementation answers and fails the same way.

| Directory | What it shows |
|---|---|
| [`contracts`](contracts) | The contract of both operations |
| [`gen`](gen) | Code generated from it for Go, Rust and PHP, by `scripts/contracts.sh` |
| [`laravel-go-identity`](laravel-go-identity) | A Laravel Go application: the Connect handler on bare routes, and the export as a queued job |
| [`laravel-rust-identity`](laravel-rust-identity) | A Laravel Rust application: a Connect handler on Axum routes, and the export as a queued job |
| [`go-identity`](go-identity) | A plain Go service, serving Connect, gRPC and gRPC-Web from one handler |
| [`go-client`](go-client) | Go calling the other implementations directly, without the bridge |
| [`fixtures`](fixtures) | The users every implementation serves |

None of them depends on the bridge: they use only the generated code and their framework. Run them with the scripts in [`scripts`](../scripts), which need Docker.
