# Running the bridge in production

`php artisan polyglot:doctor --ping` checks most of this list. Run it on every deploy.

## Platform

- PHP `^8.2` with `ext-bcmath`, or with `ext-protobuf` (faster, and makes `bcmath` unnecessary). Without either, the PHP protobuf runtime cannot encode timestamps as JSON.
- Laravel 12 or 13.
- Run `php artisan polyglot:cache` when deploying (`php artisan optimize` does it too). Without the cache, contracts and `#[Handles]` classes are discovered on every request.
- Disable `polyglot.strict` (`POLYGLOT_STRICT=false`) in production. It serializes every local call to prove the contract round-trips.

## Calls to native endpoints

### Encryption

Use `https://` for every endpoint that is not on the same machine or on a private network you trust. Certificates are verified against the system CA bundle. For an internal CA:

```dotenv
POLYGLOT_TLS_CA=/etc/polyglot/ca.pem
```

### Authentication

Each endpoint takes a bearer `token`, sent as `Authorization: Bearer …`. The native service should reject calls without it. With mutual TLS, the application presents a client certificate instead:

```dotenv
POLYGLOT_TLS_CERT=/etc/polyglot/client.pem
POLYGLOT_TLS_KEY=/etc/polyglot/client.key
```

The actor token (`ExecutionContext::withActorToken()`) carries the end user's identity to the implementation. It is never logged or put on a span.

### Timeouts and failures

- Every call has a deadline: the contract's `default_timeout_ms`, or less when the caller's deadline is closer. The remaining time travels with the call (`Connect-Timeout-Ms`), so the native side can stop on time.
- A fallback runs only when the native call certainly did not run (unavailable or unimplemented). Never after a timeout, since the call may have completed.
- The circuit breaker shares its state through the cache. Point it at a store every server sees (`POLYGLOT_CIRCUIT_STORE=redis`), or each server opens its own circuits later.
- There is no bulkhead in the bridge ([decision 12](decisions.md#12-no-bulkhead)). Size the PHP-FPM or Octane pool for the slowest dependency, and limit concurrency in the native service.

## Asynchronous operations

- The Redis connection used by native queues must not prefix keys (`'options' => ['prefix' => '']`). Laravel Go and Laravel Rust do not prefix theirs.
- Native workers report outcomes to `POST /polyglot/completions` with `POLYGLOT_COMPLETIONS_TOKEN`. Put the route behind the same network policy as the workers, and serve it over https.
- The completion inbox deduplicates by request id in the cache. Use a persistent store (`POLYGLOT_INBOX_STORE`), not `array`.

## Shadow comparisons

Shadow calls run on a queue, after the response. Give them their own queue (`POLYGLOT_SHADOW_QUEUE`) so a slow implementation never delays real jobs. Mismatches are logged as `polyglot.shadow_mismatch` with field paths only, never values.

## Observability

- `OperationExecuted` and `ShadowCompared` events fire for every execution and comparison (`POLYGLOT_EVENTS`).
- With `POLYGLOT_OPENTELEMETRY=true` and `open-telemetry/api` installed, executions are traced (the trace continues in the native service through `traceparent`). The `polyglot.operation.duration`, `polyglot.shadow.comparisons` and `polyglot.shadow.mismatches` metrics are recorded too.
- `polyglot.circuit_opened` is logged as a warning when a circuit opens.

## Tracking the migration

Commit `polyglot.inventory.yaml` and fail the build when it drifts:

```yaml
inventory:
  script:
    - php artisan polyglot:inventory --check
```

Publish the readiness report from the same pipeline:

```yaml
readiness:
  image: golang:1.26
  script:
    - go run github.com/chrisoprea/laravel-polyglot/tools/readiness@latest -inventory polyglot.inventory.yaml -source services/identity > readiness.md
  artifacts:
    paths: [readiness.md]
```

## Contract namespaces

The bridge resolves the PHP class of each message from the `php_namespace` option of its package. Without the option, it falls back to the namespace prefix recorded in a `composer.json` next to the descriptor (`extra.polyglot.php-namespace-prefix`), then to the protobuf package name.

## Removing the bridge

When `readiness` reports every operation PHP-free and every native source bridge-free:

1. Point the native workers' completions at their new consumer.
2. Delete the PHP handlers the report lists, then run `composer remove chrisoprea/laravel-polyglot` and delete `config/polyglot.php`.
3. Keep the contracts: the native services depend on them, not on the bridge. Copy the `polyglot/*` protos they import out of `vendor/` first.
