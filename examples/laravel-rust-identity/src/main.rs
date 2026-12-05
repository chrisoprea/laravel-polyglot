//! Serves identity.user.find over Connect and runs identity.user.export on the queue.

mod export;

use std::collections::HashMap;
use std::process::ExitCode;
use std::sync::OnceLock;

use base64::Engine;
use base64::engine::general_purpose::STANDARD_NO_PAD;
use laravel::axum::body::Bytes;
use laravel::axum::http::{HeaderMap, StatusCode, header};
use laravel::axum::response::{IntoResponse, Response};
use laravel::prelude::*;
use laravel::routing::Router;
use polyglot_contracts::identity::user::v1::{ExportRequest, ExportResponse, FindRequest, FindResponse, User};
use polyglot_contracts::polyglot::errors::v1::{Code, Error as ErrorDetail};
use serde::Deserialize;

const OPERATION: &str = "identity.user.find";
const FIND: &str = "/identity.user.v1.UserService/Find";

#[derive(Deserialize)]
struct UserRow {
    id: String,
    email: String,
    name: String,
    email_verified_at: Option<pbjson_types::Timestamp>,
    created_at: pbjson_types::Timestamp,
    updated_at: pbjson_types::Timestamp,
}

fn users() -> &'static HashMap<String, UserRow> {
    static USERS: OnceLock<HashMap<String, UserRow>> = OnceLock::new();
    USERS.get_or_init(|| {
        let path = std::env::var("FIXTURES").unwrap_or_else(|_| "../fixtures/users.json".into());
        let raw = std::fs::read(&path).expect("read fixtures");
        let rows: Vec<UserRow> = serde_json::from_slice(&raw).expect("parse fixtures");
        rows.into_iter().map(|r| (r.id.clone(), r)).collect()
    })
}

/// An error declared by the contract.
pub struct DomainError {
    pub code: Code,
    pub reason: &'static str,
    pub message: &'static str,
}

fn lookup(id: &str) -> Result<&'static UserRow, DomainError> {
    if id.is_empty() || id.len() > 64 {
        return Err(DomainError { code: Code::InvalidArgument, reason: "request.invalid", message: "user_id must be 1..64 chars" });
    }
    users().get(id).ok_or(DomainError { code: Code::NotFound, reason: "user.not_found", message: "user not found" })
}

/// Implements identity.user.export.
pub fn export(request: ExportRequest) -> Result<ExportResponse, DomainError> {
    let row = lookup(&request.user_id)?;
    let line = format!("{},{},{}
", row.id, row.email, row.name);

    Ok(ExportResponse { user_id: row.id.clone(), location: format!("exports/{}.csv", row.id), size: line.len() as u64 })
}

/// Implements identity.user.find.
fn find(request: FindRequest) -> Result<FindResponse, DomainError> {
    let row = lookup(&request.user_id)?;

    Ok(FindResponse {
        user: Some(User {
            id: row.id.clone(),
            email: row.email.clone(),
            name: row.name.clone(),
            email_verified_at: row.email_verified_at.clone(),
            created_at: Some(row.created_at.clone()),
            updated_at: Some(row.updated_at.clone()),
        }),
    })
}

/// Serves `find` over Connect.
async fn find_rpc(headers: HeaderMap, body: Bytes) -> Response {
    eprintln!(
        "call operation={OPERATION} correlation_id={}",
        headers.get("x-correlation-id").and_then(|v| v.to_str().ok()).unwrap_or("")
    );

    let request: FindRequest = match serde_json::from_slice(&body) {
        Ok(request) => request,
        Err(_) => return connect_error(Code::InvalidArgument, "request.malformed", "malformed JSON body"),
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

/// Renders the error in the Connect error format.
fn connect_error(code: Code, reason: &str, message: &str) -> Response {
    let detail = ErrorDetail {
        code: code as i32,
        reason: reason.to_owned(),
        operation: OPERATION.to_owned(),
        ..Default::default()
    };

    let (status, name) = match code {
        Code::InvalidArgument => (StatusCode::BAD_REQUEST, "invalid_argument"),
        Code::NotFound => (StatusCode::NOT_FOUND, "not_found"),
        Code::Unavailable => (StatusCode::SERVICE_UNAVAILABLE, "unavailable"),
        _ => (StatusCode::INTERNAL_SERVER_ERROR, "internal"),
    };

    let body = serde_json::json!({
        "code": name,
        "message": message,
        "details": [{
            "type": "polyglot.errors.v1.Error",
            "value": STANDARD_NO_PAD.encode(prost::Message::encode_to_vec(&detail)),
        }],
    });

    (status, [(header::CONTENT_TYPE, "application/json")], body.to_string()).into_response()
}

fn rpc(route: &mut Router) {
    route.post(FIND, find_rpc);
}

fn main() -> ExitCode {
    users();

    Application::configure()
        .with_config(|config, _| {
            config.queue.failed = laravel::config::queue::FailedJobs::Discard;
        })
        .with_routing(|routing, _| {
            routing.routes(rpc).health("/up");
        })
        .run()
}
