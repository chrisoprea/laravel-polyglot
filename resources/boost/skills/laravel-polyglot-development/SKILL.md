---
name: laravel-polyglot-development
description: Move Laravel operations to Laravel Go and Laravel Rust with Laravel Polyglot, including protobuf contracts, #[Handles] implementations, routing, canaries, shadows, fallbacks, asynchronous operations and #[OnCompletion] listeners.
---

# Laravel Polyglot Development

## When to use this skill

Use this skill when you:

- add or change an operation in a protobuf contract;
- write or change a PHP implementation (`#[Handles]`) or a caller (`Polyglot::call`, `Polyglot::dispatch`, `#[Operation]`);
- route an operation to Laravel Go or Laravel Rust, or set up a canary, a shadow or a fallback;
- move a queued job to a Laravel Go or Laravel Rust worker and handle its outcome in PHP;
- implement an operation in Laravel Go (read `references/laravel-go.md`) or Laravel Rust (read `references/laravel-rust.md`);
- check how far the migration is, or remove the bridge.

## Workflow for moving one operation

1. Declare the operation in the contract (or confirm it exists).
2. Generate the code and mark the existing PHP code with `#[Handles]`.
3. Make callers use the operation instead of the PHP class.
4. Implement it in Laravel Go or Laravel Rust, from the same contract.
5. Shadow it, then canary it, then route it fully, with a fallback to PHP.
6. When `readiness` reports it PHP-free, delete the PHP handler.

## 1. The contract

Contracts live in `contracts/<domain>/<service>/v1/*.proto`. The bridge's protocol ships in `vendor/chrisoprea/laravel-polyglot/proto` and is listed as a second module in `buf.yaml`.

```proto
syntax = "proto3";

package billing.invoice.v1;

import "polyglot/options/v1/options.proto";

option php_metadata_namespace = "App\\Contracts\\Billing\\Invoice\\V1\\GPBMetadata";
option php_namespace = "App\\Contracts\\Billing\\Invoice\\V1";

service InvoiceService {
  rpc Find(FindRequest) returns (FindResponse) {
    option (polyglot.options.v1.operation) = {
      id: "billing.invoice.find"
      mode: EXECUTION_MODE_SYNC
      side_effects: SIDE_EFFECTS_NONE
      shadow_safe: true
      default_timeout_ms: 2000
      compare: [{ path: "invoice.updated_at", ignore: true }]
    };
  }

  rpc Export(ExportRequest) returns (ExportResponse) {
    option (polyglot.options.v1.operation) = {
      id: "billing.invoice.export"
      mode: EXECUTION_MODE_ASYNC
      side_effects: SIDE_EFFECTS_IDEMPOTENT
    };
  }
}
```

Operation options:

| Option | Meaning |
|---|---|
| `id` | `<domain>.<service>.<action>`. Stable; never encodes a runtime or host. |
| `mode` | `EXECUTION_MODE_SYNC` (`call`) or `EXECUTION_MODE_ASYNC` (`dispatch`). |
| `side_effects` | `SIDE_EFFECTS_NONE`, `SIDE_EFFECTS_IDEMPOTENT` or `SIDE_EFFECTS_NON_IDEMPOTENT`. |
| `shadow_safe` | Opt-in for shadow calls. Only with `SIDE_EFFECTS_NONE` or an isolated shadow target. |
| `default_timeout_ms` | Deadline when the caller sets none. |
| `requires_idempotency_key` | The caller must set `ExecutionContext::withIdempotencyKey()`. |
| `max_request_bytes` | Keep it under 2 MiB when Laravel Go serves the operation. |
| `compare` | Shadow comparison rules per protojson path: `ignore`, `unordered` or `tolerance`. |

After every change:

```bash
buf lint
buf breaking --against '.git#branch=main'
buf generate
buf build contracts --exclude-imports --exclude-source-info -o gen/php/descriptor.json
```

Breaking checks use `WIRE_JSON`: renaming a field is breaking. Add a new field or a `v2` package instead. Never edit files in `gen/`.

## 2. The PHP implementation

A handler is an invokable class (or a method) marked with `#[Handles]`, discovered in `app/`. Its signature must match the contract's request and response classes.

```php
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\MapError;
use Polyglot\Bridge\Core\Error\ErrorCode;

#[Handles('billing.invoice.find')]
#[MapError(ModelNotFoundException::class, ErrorCode::NotFound, 'invoice.not_found')]
#[MapError(InvoiceLocked::class, ErrorCode::FailedPrecondition, 'invoice.locked', retryable: false)]
class FindInvoice
{
    public function __invoke(FindRequest $request): FindResponse
    {
        $invoice = Invoice::findOrFail($request->getInvoiceId());

        return new FindResponse(['invoice_id' => $invoice->id, 'total_cents' => $invoice->total_cents]);
    }
}
```

- Exceptions not listed in `#[MapError]` are rethrown unchanged. Map every domain error the contract documents, with the same `reason` the native implementations use.
- `ErrorCode` follows the Connect and gRPC codes (`NotFound`, `InvalidArgument`, `FailedPrecondition`, `PermissionDenied`, `Unavailable`, ...).
- In tests, `polyglot.strict` (on when `APP_ENV=testing`) serializes every local call to prove the contract round-trips.

## 3. Callers

```php
use Polyglot\Bridge\Attributes\Operation;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\OperationCall;
use Polyglot\Bridge\Laravel\Facades\Polyglot;

public function show(string $id, #[Operation('billing.invoice.find')] OperationCall $findInvoice)
{
    return $findInvoice(new FindRequest(['invoice_id' => $id]))->getTotalCents();
}

$context = ExecutionContext::create()
    ->withTenant($tenantId)
    ->withTimeout(500)
    ->withIdempotencyKey($key);

try {
    Polyglot::call('billing.invoice.find', new FindRequest(['invoice_id' => $id]), $context);
} catch (PolyglotException $e) {
    // Same code and reason whichever runtime served the call.
}
```

The bridge already sets the correlation id, `traceparent`, caller service, locale and timezone. Add the tenant and actor token for every call once, with an invokable class set as the `context` config option:

```php
// config/polyglot.php
'context' => App\Polyglot\ContextFromRequest::class,

class ContextFromRequest
{
    public function __invoke(ExecutionContext $context, ?Request $request): ExecutionContext
    {
        return $context
            ->withTenant($request?->user()?->tenant_id)
            ->withActorToken($request?->bearerToken());
    }
}
```

Canaries `by` tenant need the tenant in the context; without it, the call stays on the primary.

## 4. Routing

`config/polyglot.php` declares the native endpoints and the routes. The most specific rule wins: operation, then service, then domain, then `default` (`php`).

```php
'endpoints' => [
    'go' => [
        'driver' => 'connect',
        'url' => env('POLYGLOT_GO_URL'),
        'token' => env('POLYGLOT_GO_TOKEN'),
        'serves' => ['billing'],
    ],
    'rust' => [
        'driver' => 'connect',
        'url' => env('POLYGLOT_RUST_URL'),
        'token' => env('POLYGLOT_RUST_TOKEN'),
        'serves' => ['billing.invoice'],
    ],
],

'routing' => [
    'default' => 'php',
    'domains' => ['billing' => 'php'],
    'services' => ['billing.invoice' => ['use' => 'go', 'fallback' => 'php']],
    'operations' => [
        'billing.invoice.find' => [
            'use' => 'php',
            'canary' => ['use' => 'go', 'percentage' => 5, 'by' => 'tenant', 'salt' => '2027-01'],
            'shadow' => ['use' => 'rust', 'percentage' => 10],
        ],
    ],
],
```

- **Rollout order:** shadow first, then a small canary, then `'use' => 'go'` with `'fallback' => 'php'`, then remove the fallback.
- **Canary:** sticky by `tenant` or `correlation` (default). Raise `percentage` to promote, `0` to roll back, change `salt` to pick other tenants. Calls outside the canary go to the primary `use`.
- **Shadow:** runs on the queue after the response, only for `shadow_safe` operations, and fires `ShadowCompared`. Mismatches are logged with field paths, never values. Use the `compare` rules for volatile fields instead of disabling the shadow.
- **Fallback:** only when the native call certainly did not run (unavailable or unimplemented), never after a timeout. A circuit opens after 5 consecutive failures and falls back without waiting for 30 seconds.
- `serves` restricts an endpoint to domains, services or operations (all by default). Routing an operation, its fallback or its shadow to an implementation that does not serve it throws a `PolyglotException` when the route is resolved. `polyglot:list` shows which implementations serve each operation.

## 5. Asynchronous operations

```php
$requestId = Polyglot::dispatch('billing.invoice.export', new ExportRequest(['invoice_id' => $id]));

class InvoiceExports
{
    #[OnCompletion('billing.invoice.export')]
    public function exported(ExportResponse $result, string $requestId): void {}

    #[OnCompletion('billing.invoice.export')]
    public function failed(PolyglotException $error, string $requestId): void {}
}
```

- Routed to `php`, the operation runs as a job on `polyglot.async.connection` and `polyglot.async.queue`.
- Routed to Laravel Go or Laravel Rust, the endpoint needs a `queue` with `'driver' => 'laravel-native'` and a Redis connection **without a key prefix**:

```php
// config/database.php
'redis' => [
    'polyglot' => [
        'url' => env('REDIS_URL'),
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'port' => env('REDIS_PORT', '6379'),
        'database' => env('REDIS_DB', '0'),
        'options' => ['prefix' => ''],
    ],
],

// config/polyglot.php, on the endpoint
'queue' => [
    'driver' => 'laravel-native',
    'connection' => 'polyglot',
    'queue' => 'billing',
    'tries' => 3,
],
```

- Native workers post the outcome to `POST /polyglot/completions` with `POLYGLOT_COMPLETIONS_TOKEN`. Each outcome reaches the listeners once; use a persistent `POLYGLOT_INBOX_STORE`.
- Delivery is at least once: make handlers idempotent on the idempotency key or the request id.

## 6. Tracking and finishing the migration

- `php artisan polyglot:inventory` writes `polyglot.inventory.yaml`; commit it and run `polyglot:inventory --check` in CI.
- `readiness -inventory polyglot.inventory.yaml -source services/billing` reports which operations are PHP-free (the PHP handler can be deleted) and which native code is bridge-free.
- To remove the bridge: point native completions at their new consumer, delete the listed handlers, copy the `polyglot/*` protos out of `vendor/`, then `composer remove chrisoprea/laravel-polyglot`.

## Production checklist

- `php artisan polyglot:cache` on deploy (`php artisan optimize` runs it).
- `POLYGLOT_STRICT=false` in production.
- `https://` endpoints with a bearer `token`, or mutual TLS (`POLYGLOT_TLS_CA`, `POLYGLOT_TLS_CERT`, `POLYGLOT_TLS_KEY`).
- A shared cache store for circuits (`POLYGLOT_CIRCUIT_STORE=redis`).
- A dedicated shadow queue (`POLYGLOT_SHADOW_QUEUE`).
- `php artisan polyglot:doctor --ping` after every deploy.

## Common mistakes

- Calling a `#[Handles]` class directly: the call bypasses routing, canaries and shadows.
- Branching on the runtime in code (`if (config(...) === 'go')`): move traffic in `routing` instead.
- Shadowing an operation that writes: only `shadow_safe` operations are shadowed.
- A Redis key prefix on the native queue connection: Laravel Go and Laravel Rust never see the jobs.
- Forgetting `APP_URL` on Laravel Go in production: requests for another host are rejected with 400.
- Editing generated code, or renaming a field instead of adding one.
