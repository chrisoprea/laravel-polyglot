# Compatibility with Laravel Go and Laravel Rust

Verified on 2026-12-03 (sync) and 2026-12-04 (async) with `go.laravel.com v0.1.1` (Go 1.27) and `laravel-rust =0.1.5` (Rust 1.100). Both frameworks are in beta, so pin exact versions.

## Synchronous (Bridge `ConnectDriver`): works on both

The same contract suite (`tests/Contract`) passes on PHP, Laravel Go and Laravel Rust.

| | Laravel Go | Laravel Rust |
|---|---|---|
| Example | `examples/laravel-go-identity` | `examples/laravel-rust-identity` |
| How | The generated `connect-go` handler is mounted with `route.Handle("POST /pkg.Service/Method", h)` on the **Bare** routes | An Axum handler (`route.post(...)` on `routing.routes(...)`, i.e. bare routes) implements Connect unary JSON in about 40 lines |
| gRPC as well | Yes, the same handler serves Connect, gRPC and gRPC-Web | No. Only Connect JSON. Native gRPC (tonic) would need a separate server |
| JSON | `protojson` (canonical) | `pbjson` + `pbjson-types` (see the deviation below) |
| Business logic | Package `identity`, depends only on `gen/go` | Function `find`, depends only on `polyglot-contracts` (`gen/rust`) |

### Configuration traps
- **`APP_URL` is mandatory in production (Laravel Go).** With `APP_ENV=production`, Laravel Go rejects with **400** any request whose Host does not match `APP_URL`. The Bridge calls the service by its internal hostname (e.g. `http://identity:8080`), so that hostname has to be `APP_URL`, or listed among the accepted hosts.
- **Use Bare routes.** On `Web`, Laravel adds sessions/CSRF; on `API`, it adds the `/api` prefix and its own JSON error format. Connect needs the `/pkg.Service/Method` paths and its own error format.
- **Request size limit:** Laravel Go accepts at most 2 MiB per body by default (413 above that). The contract's `max_request_bytes` should stay below that.

### Known deviation
- **Laravel Rust timestamps:** `pbjson-types` (0.8, and still 0.9.0, checked 2026-12-05) serializes `Timestamp` with `+00:00`; protojson requires `Z`. PHP and Go parse both forms correctly, and shadow comparison works on parsed messages, so there are no false mismatches (verified against the running Laravel Rust application by `scripts/test-native.sh`). The contract test reports it as *incomplete*, not as passing. Options: `prost-reflect` (canonical protojson from descriptors), or a fix upstream in pbjson.

## Native to native: no bridge involved

Verified on 2026-12-05 by `scripts/test-native-direct.sh`: a Go program (`examples/go-client`) calls `identity.user.find` on the Go service and on the Laravel Rust application through the generated Connect client only. Both return the same users and the same normalized errors (`not_found` / `user.not_found`, `invalid_argument` / `request.invalid`), read from the `polyglot.errors.v1.Error` detail. Native services therefore talk to each other through `gen/` from day one, and keep doing so after the bridge is removed.

There is no gRPC driver in PHP ([decision 3](decisions.md#3-synchronous-calls-use-connect-over-http)): PHP speaks Connect over HTTP, and the Go handlers serve gRPC to native clients from the same endpoint.

## Asynchronous: works on both

Verified with real workers: `scripts/test-native-async.sh` dispatches `identity.user.export` from PHP onto Redis, and the Laravel Go and Laravel Rust `queue:work` run it. The completion comes back over HTTP and runs the same `#[OnCompletion]` listeners as the PHP implementation (`tests/Contract/ExportAsyncContractTest.php`: success and normalized error, php vs. each worker).

### On the wire
Both frameworks use the same queue format (payload "version 1") and the same Redis layout (checked in the source of `go.laravel.com/queue` v0.1.1 and `laravel-rust-queue` 0.1.5):

```json
{"version":1,"id":"<Envelope.id>","job":"identity.user.export","data":{"envelope":"<base64 of the binary Envelope>"},"dispatched_at":1733230000}
```

- **Redis:** `HSET queues:{q}:payloads <id> <payload>`, `RPUSH queues:{q} <id>`, `RPUSH queues:{q}:notify 1`, in one Lua script (`NativeQueueDriver`). `{q}` is a literal hash tag, e.g. `queues:{identity}`.
- **The Envelope is binary protobuf, not protojson.** `pbjson-types` (Rust) cannot read or write the canonical JSON form of `google.protobuf.Any`, while binary protobuf decodes identically in PHP, Go and Rust. The completion is sent the same way (`Content-Type: application/proto`). The ingress also accepts protojson.

### Native side: an ordinary Laravel job

| | Laravel Go (`export_job.go`) | Laravel Rust (`src/export.rs`) |
|---|---|---|
| Job | struct `ExportUser` with one field, `Envelope string` (JSON `envelope`), plus `JobName()` | `#[derive(Queueable)] struct ExportUser { envelope: String }` + `#[job(name = "identity.user.export")]` |
| Registration | `laravel.Options{Jobs: []any{ExportUser{}}}` | automatic (`#[job]`) |
| Tries | `JobOptions()` reads `Envelope.max_attempts` | static `tries = 3` in `#[job]` |
| Result | `POST` binary `Completion` to the Bridge, Bearer token | same, with `laravel::http::client` |
| Undecodable envelope | `queue.Fail(err)`: fails for good, no retry | `attempt.fail(..)` |
| Gave up | `Failed()` reports a `polyglot.worker_failed` completion | `failed()` does the same |

Retries, backoff, timeout and failed jobs stay the framework's. The envelope adds what the queue format lacks: contract version, correlation/causation, tenant, actor token, deadline and idempotency key.

### Configuration traps
- **No key prefix on the Bridge's Redis connection.** Laravel PHP prefixes keys (`database.redis.options.prefix`); Laravel Go/Rust don't. Use a dedicated connection with `'options' => ['prefix' => '']`.
- **Failed jobs need a database on the native side.** Without one, Laravel Rust refuses to start the worker unless `config.queue.failed = FailedJobs::Discard` (Laravel Go: `cfg.Queue.Failed.Discard = true`). The examples discard, because `failed()` already reports the failure to the Bridge.
- **Completion ingress** (`POST /polyglot/completions`) requires `POLYGLOT_COMPLETIONS_TOKEN`; without a token it answers 401. A 2xx tells the worker the result is recorded. Anything else makes the native queue retry. Each `request_id` reaches the listeners once (inbox in the cache); a failing listener releases it, so the retry delivers again.

## Not covered by either framework
- Neither documents gRPC, Connect or protobuf. The integration above relies only on their standard HTTP extension points.
- No session/cookie compatibility with Laravel PHP is documented. The Bridge does not depend on any.
