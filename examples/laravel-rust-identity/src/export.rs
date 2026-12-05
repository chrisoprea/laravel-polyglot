//! The queued job of identity.user.export.

use base64::Engine;
use base64::engine::general_purpose::STANDARD;
use laravel::queue::{Attempt, Queueable, job};
use pbjson_types::{Any, Timestamp};
use polyglot_contracts::identity::user::v1::ExportRequest;
use polyglot_contracts::polyglot::envelope::v1::{Completion, Envelope, completion::Outcome};
use polyglot_contracts::polyglot::errors::v1::{Code, Error as ErrorDetail};
use prost::Message;

use crate::{DomainError, export};

#[derive(Queueable)]
pub struct ExportUser {
    /// Base64 of the binary polyglot.envelope.v1.Envelope.
    pub envelope: String,
}

#[job(name = "identity.user.export", tries = 3, backoff = [1.seconds()])]
impl ExportUser {
    async fn handle(self, attempt: &Attempt) -> laravel::Result<()> {
        let Some((envelope, request)) = decode(&self.envelope) else {
            attempt.fail(laravel::Error::msg("undecodable envelope"));
            return Ok(());
        };

        let deadline_passed = envelope.context.as_ref().and_then(|c| c.deadline.as_ref()).is_some_and(|d| d.seconds < now().seconds);

        let outcome = if deadline_passed {
            failure(&envelope, Code::DeadlineExceeded, "polyglot.deadline", "deadline passed before the job started")
        } else {
            match export(request) {
                Ok(response) => Outcome::Result(Any { type_url: RESPONSE_TYPE.into(), value: response.encode_to_vec().into() }),
                Err(DomainError { code, reason, message }) => failure(&envelope, code, reason, message),
            }
        };

        report(completion(&envelope, outcome)).await
    }

    /// Reports the failure once the job runs out of attempts.
    async fn failed(self, _error: &laravel::Error, _attempt: &Attempt) -> laravel::Result<()> {
        match decode(&self.envelope) {
            Some((envelope, _)) => report(completion(&envelope, failure(&envelope, Code::Internal, "polyglot.worker_failed", "the operation failed"))).await,
            None => Ok(()),
        }
    }
}

fn decode(encoded: &str) -> Option<(Envelope, ExportRequest)> {
    let envelope = Envelope::decode(STANDARD.decode(encoded).ok()?.as_slice()).ok()?;
    let payload = envelope.payload.as_ref()?;
    if payload.type_url != REQUEST_TYPE {
        return None;
    }
    let request = ExportRequest::decode(payload.value.as_ref()).ok()?;
    Some((envelope, request))
}

const REQUEST_TYPE: &str = "type.googleapis.com/identity.user.v1.ExportRequest";
const RESPONSE_TYPE: &str = "type.googleapis.com/identity.user.v1.ExportResponse";

fn failure(envelope: &Envelope, code: Code, reason: &str, message: &str) -> Outcome {
    Outcome::Error(ErrorDetail {
        code: code as i32,
        reason: reason.into(),
        message: message.into(),
        operation: envelope.operation.clone(),
        ..Default::default()
    })
}

fn completion(envelope: &Envelope, outcome: Outcome) -> Completion {
    Completion {
        id: uuid_like(&envelope.id),
        request_id: envelope.id.clone(),
        operation: envelope.operation.clone(),
        contract_version: envelope.contract_version.clone(),
        context: envelope.context.clone(),
        completed_at: Some(now()),
        outcome: Some(outcome),
    }
}

fn uuid_like(request_id: &str) -> String {
    format!("{request_id}-{}", now().nanos)
}

fn now() -> Timestamp {
    let elapsed = std::time::SystemTime::now().duration_since(std::time::UNIX_EPOCH).unwrap_or_default();
    Timestamp { seconds: elapsed.as_secs() as i64, nanos: elapsed.subsec_nanos() as i32 }
}

/// Posts the completion to the application that dispatched the job.
async fn report(completion: Completion) -> laravel::Result<()> {
    let url = std::env::var("POLYGLOT_COMPLETIONS_URL").unwrap_or_else(|_| "http://127.0.0.1:8000/polyglot/completions".into());
    let token = std::env::var("POLYGLOT_COMPLETIONS_TOKEN").unwrap_or_default();
    let correlation = completion.context.as_ref().map(|c| c.correlation_id.clone()).unwrap_or_default();

    laravel::http::client::post(url)
        .token(token)
        .header("X-Correlation-Id", correlation)
        .body(completion.encode_to_vec(), "application/proto")
        .ensure_successful()
        .send()
        .await?;

    Ok(())
}
