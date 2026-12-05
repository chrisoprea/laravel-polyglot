# Implementing operations in Laravel Rust

Tested with `laravel-rust =0.1.5` and Rust 1.100. Laravel Rust is in beta: pin the exact version. The complete example is `examples/laravel-rust-identity` in the `chrisoprea/laravel-polyglot` repository.

The Laravel Rust application depends only on a crate generated from the contracts (`prost` and `pbjson`) and on Laravel Rust. It never depends on the bridge.

```toml
[dependencies]
laravel-rust = { version = "=0.1.5", default-features = false, features = ["redis"] }
contracts = { path = "../gen/rust" }
pbjson-types = "0.8"
prost = "0.14"
serde = { version = "1", features = ["derive"] }
serde_json = "1"
base64 = "0.22"
```

## Synchronous operations

Keep business logic in a plain function returning the contract's types:

```rust
pub struct DomainError {
    pub code: Code,
    pub reason: &'static str,
    pub message: &'static str,
}

fn find(request: FindRequest) -> Result<FindResponse, DomainError> {
    let invoice = invoices::find(&request.invoice_id)
        .ok_or(DomainError { code: Code::NotFound, reason: "invoice.not_found", message: "invoice not found" })?;

    Ok(FindResponse { invoice_id: invoice.id, total_cents: invoice.total_cents })
}
```

Serve it with an Axum handler that speaks Connect unary JSON, on the routes registered with `routing.routes(...)`:

```rust
use laravel::axum::body::Bytes;
use laravel::axum::http::{StatusCode, header};
use laravel::axum::response::{IntoResponse, Response};
use laravel::prelude::*;
use laravel::routing::Router;

async fn find_rpc(body: Bytes) -> Response {
    let Ok(request) = serde_json::from_slice::<FindRequest>(&body) else {
        return connect_error(Code::InvalidArgument, "request.malformed", "malformed JSON body");
    };

    match find(request) {
        Ok(response) => (
            StatusCode::OK,
            [(header::CONTENT_TYPE, "application/json")],
            serde_json::to_vec(&response).expect("serialize response"),
        )
            .into_response(),
        Err(DomainError { code, reason, message }) => connect_error(code, reason, message),
    }
}

fn rpc(route: &mut Router) {
    route.post("/billing.invoice.v1.InvoiceService/Find", find_rpc);
}

fn main() -> ExitCode {
    Application::configure()
        .with_routing(|routing, _| {
            routing.routes(rpc).health("/up");
        })
        .run()
}
```

`connect_error` renders the Connect error format: an HTTP status matching the code, and a JSON body with `code` (`not_found`, `invalid_argument`, ...), `message`, and a `details` entry of type `polyglot.errors.v1.Error` whose `value` is the base64 (no padding) of the binary error detail with the same `reason` as the PHP implementation.

Laravel Rust serves Connect JSON only, not gRPC.

## Asynchronous operations

The bridge pushes an ordinary Laravel Rust job named after the operation, with one field, `envelope`: the base64 of a binary `polyglot.envelope.v1.Envelope`.

```rust
use laravel::queue::{Attempt, Queueable, job};

#[derive(Queueable)]
pub struct ExportInvoice {
    pub envelope: String,
}

#[job(name = "billing.invoice.export", tries = 3, backoff = [1.seconds()])]
impl ExportInvoice {
    async fn handle(self, attempt: &Attempt) -> laravel::Result<()> {
        let Some((envelope, request)) = decode(&self.envelope) else {
            attempt.fail(laravel::Error::msg("undecodable envelope"));
            return Ok(());
        };

        let outcome = match export(request) {
            Ok(response) => Outcome::Result(Any { type_url: RESPONSE_TYPE.into(), value: response.encode_to_vec().into() }),
            Err(DomainError { code, reason, message }) => failure(&envelope, code, reason, message),
        };

        report(completion(&envelope, outcome)).await
    }

    async fn failed(self, _error: &laravel::Error, _attempt: &Attempt) -> laravel::Result<()> {
        match decode(&self.envelope) {
            Some((envelope, _)) => report(completion(&envelope, failure(&envelope, Code::Internal, "polyglot.worker_failed", "the operation failed"))).await,
            None => Ok(()),
        }
    }
}

const REQUEST_TYPE: &str = "type.googleapis.com/billing.invoice.v1.ExportRequest";
const RESPONSE_TYPE: &str = "type.googleapis.com/billing.invoice.v1.ExportResponse";
```

- `decode` base64-decodes the envelope, decodes it with `Envelope::decode`, checks that `payload.type_url` is `REQUEST_TYPE`, and decodes the request from `payload.value`.
- `completion` copies `id` (as `request_id`), `operation`, `contract_version` and `context` from the envelope and sets the outcome and `completed_at`.
- `report` posts `completion.encode_to_vec()` with `laravel::http::client` to `POLYGLOT_COMPLETIONS_URL`, with `Content-Type: application/proto` and `Authorization: Bearer $POLYGLOT_COMPLETIONS_TOKEN`, and returns an error on any non-2xx response so the queue retries.

Rules:

- Use binary protobuf for the envelope and the completion: `pbjson-types` cannot read or write the JSON form of `google.protobuf.Any`.
- Call `attempt.fail(..)` for an undecodable envelope: retrying cannot fix it.
- Report a domain error as `Outcome::Error`, not as a job failure.
- Without a failed-jobs database, set `config.queue.failed = laravel::config::queue::FailedJobs::Discard` in `with_config`, or the worker refuses to start. `failed()` already reports the failure.

## Known deviation

`pbjson-types` serializes `google.protobuf.Timestamp` with `+00:00` instead of `Z`. PHP and Go parse both forms, and shadow comparison works on parsed messages, so this causes no false mismatches.
