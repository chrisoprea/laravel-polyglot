# Design decisions

The decisions behind the bridge, and why. Each one can be revisited; the reason says what would have to change.

## 1. Protobuf is the source of truth

Contracts are protobuf files, linted, checked for breaking changes and generated with `buf`. One set of definitions serves PHP, Go and Rust, breaking changes are caught before they ship, and protojson gives a canonical JSON form. Breaking checks use `WIRE_JSON`, so a field rename, which breaks JSON consumers, counts as breaking.

## 2. Every operation is named explicitly

Each RPC method declares its operation: `option (polyglot.options.v1.operation).id = "identity.user.find"`. Nothing is derived from service or method names, so renaming code never moves traffic.

## 3. Synchronous calls use Connect over HTTP

PHP calls native implementations with the Connect protocol (JSON or binary protobuf) over plain HTTP, so it needs no `ext-grpc`, which is hard to install on older servers. Go handlers built with `connect-go` serve Connect, gRPC and gRPC-Web from the same endpoint, so native clients can still use gRPC. There is no gRPC driver in PHP: Connect covers unary calls, and native services call each other through their generated clients (`scripts/test-native-direct.sh`).

## 4. Asynchronous operations travel in the bridge's own envelope

`polyglot.envelope.v1.Envelope` carries the input with the contract version, correlation and causation ids, tenant, actor token, deadline and idempotency key. It is always binary protobuf: `pbjson-types` (Rust) cannot read or write the JSON form of `google.protobuf.Any`. For Laravel Go and Laravel Rust workers, the envelope rides inside their own queue payload (version 1, field `data.envelope`), so retries, backoff and failed jobs stay the framework's. Any other worker can read the same envelope from its own transport through a small adapter.

## 5. Native workers report outcomes over HTTP

A worker sends a `Completion` to `POST /polyglot/completions`. A 2xx tells it the outcome is recorded; anything else makes its queue retry. PHP deduplicates by request id (an inbox in the cache) and runs the `#[OnCompletion]` listeners. No second queue and no PHP reader for the native queue format are needed, and durability comes from the native queue's retries.

## 6. Delivery is at least once

Handlers are idempotent on `idempotency_key` or `Envelope.id`. Exactly once is not promised.

## 7. Laravel Go and Laravel Rust are supported targets

Both pass the contract suites. Synchronous handlers mount on their bare routes; asynchronous jobs use their queue format. The integration uses only their standard extension points (`http.Handler`, Axum handlers, jobs), so the bridge does not depend on them. Both are in beta: pin exact versions. See [compatibility](compatibility.md).

## 8. PHP 8.2 and Laravel 12 or 13

The core needs PHP `^8.2` with `ext-bcmath` or `ext-protobuf`, since the PHP protobuf runtime needs one of them to encode timestamps as JSON. The core does not depend on Laravel; the integration requires `illuminate/* ^12 || ^13`. Laravel 11 is out of support, and Packagist blocks every 11.x release through security advisories.

## 9. No protovalidate

`protoc-gen-php` cannot generate `buf/validate` (closed enums, proto2). Input rules are documented in the `.proto` comments and checked by the contract suite, which runs against every implementation. A native-only validation file, never imported by PHP, remains possible.

## 10. No SDK on the native side

Go and Rust services depend only on code generated from the contracts and on their standard libraries. Nothing in them depends on the bridge, so it can be removed without touching them.

## 11. A circuit breaker per native implementation

After consecutive failures that mean an implementation is unhealthy (unavailable, timed out, internal, unknown), synchronous calls to it fail fast as unavailable for a cooldown. Since that is the error that allows a fallback, routes fall back to PHP with no new rule. Domain errors never count. The state lives in the cache, shared by every PHP worker. After the cooldown several processes may probe the implementation at once: a lock would need atomic operations PSR-16 does not offer, and a few extra probes are harmless.

## 12. No bulkhead

Concurrency towards a service is already bounded by the PHP-FPM or Octane pool and by each call's deadline. Concurrency limits belong in the native service, which is the resource being protected. A distributed semaphore in PHP would add a dependency and new failure modes, such as orphaned leases, for protection the pool and the deadline already give.
