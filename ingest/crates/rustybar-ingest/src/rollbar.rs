//! The Rollbar route: `POST /api/1/item/`.
//!
//! The answers follow <https://docs.rollbar.com/reference/create-item>:
//!
//! - 200 `{"err": 0, "result": {"id": null, "uuid": "..."}}`
//! - an error `{"err": 1, "message": "..."}` with 400 (the body is not
//!   valid), 401 (no access token, or not the form of a token), 403 (the
//!   token is not valid, is disabled, or has the wrong scope), 413 (larger
//!   than 1 MiB), 422 (no `data` object), or 429 (over the rate limit, with
//!   the `X-Rate-Limit-*` headers).

use axum::extract::{Request, State};
use axum::http::{HeaderValue, StatusCode};
use axum::response::{IntoResponse, Response};
use ingest_core::limits::http;
use ingest_core::model::{Endpoint, Protocol};
use ingest_core::normalize;
use serde_json::{Value, json};

use crate::body::{self, BodyError};
use crate::spool::SpoolError;
use crate::worker::{Meta, Source};
use crate::{AppState, client_ip};

/// The platforms that a `post_client_item` token accepts.
const CLIENT_PLATFORMS: [&str; 5] = ["browser", "android", "ios", "flash", "client"];
/// The seconds that an SDK waits after a 429 for a full spool.
const SPOOL_FULL_RETRY: u64 = 10;

fn error(status: StatusCode, message: &str) -> Response {
    (status, axum::Json(json!({ "err": 1, "message": message }))).into_response()
}

fn body_error(problem: BodyError) -> Response {
    match problem {
        BodyError::TooLarge => error(StatusCode::PAYLOAD_TOO_LARGE, "request entity too large"),
        other => error(StatusCode::BAD_REQUEST, &other.to_string()),
    }
}

fn rate_headers(response: &mut Response, limit: i64, remaining: u64, reset_after: u64, now: i64) {
    let headers = response.headers_mut();
    headers.insert("x-rate-limit-limit", HeaderValue::from(limit));
    headers.insert("x-rate-limit-remaining", HeaderValue::from(remaining));
    headers.insert(
        "x-rate-limit-reset",
        HeaderValue::from(now + reset_after as i64),
    );
    headers.insert(
        "x-rate-limit-remaining-seconds",
        HeaderValue::from(reset_after),
    );
}

/// A Rollbar access token is 32 hex characters.
fn token_form(token: &str) -> bool {
    token.len() == 32 && token.chars().all(|c| c.is_ascii_hexdigit())
}

/// `POST /api/1/item/`
pub async fn item(State(state): State<AppState>, request: Request) -> Response {
    let client_ip = client_ip(&request);
    let (parts, body) = request.into_parts();
    let raw = match body::read(body, http::MAX_COMPRESSED_BYTES).await {
        Ok(raw) => raw,
        Err(problem) => return body_error(problem),
    };
    let data = match body::decode(&parts.headers, raw, http::MAX_EVENT_BODY_BYTES) {
        Ok(data) => data,
        Err(problem) => return body_error(problem),
    };
    let data = match body::payload(&parts.headers, data, &["payload"]).await {
        Ok(data) => data,
        Err(problem) => return body_error(problem),
    };
    let Ok(Value::Object(mut item)) = serde_json::from_slice::<Value>(&data) else {
        return error(
            StatusCode::BAD_REQUEST,
            "The request body is not a JSON object.",
        );
    };

    let header_token = parts
        .headers
        .get("x-rollbar-access-token")
        .and_then(|value| value.to_str().ok())
        .map(str::trim)
        .filter(|token| !token.is_empty())
        .map(str::to_string);
    let body_token = item
        .get("access_token")
        .and_then(Value::as_str)
        .map(str::to_string);
    let Some(token) = header_token.or(body_token) else {
        return error(
            StatusCode::UNAUTHORIZED,
            "The access token is missing. Send the X-Rollbar-Access-Token header.",
        );
    };
    if !token_form(&token) {
        return error(
            StatusCode::UNAUTHORIZED,
            "The access token is not in the form of a Rollbar access token.",
        );
    }

    let snapshot = state.keys().snapshot();
    let Some(key) = snapshot
        .keys
        .get(&token.to_ascii_lowercase())
        .filter(|key| key.kind == "rollbar")
    else {
        return error(StatusCode::FORBIDDEN, "The access token is not valid.");
    };
    if !key.is_active {
        return error(StatusCode::FORBIDDEN, "The access token is disabled.");
    }

    let Some(Value::Object(data_object)) = item.get("data") else {
        return error(
            StatusCode::UNPROCESSABLE_ENTITY,
            "The item has no data object.",
        );
    };
    if !data_object.get("body").is_some_and(Value::is_object) {
        return error(
            StatusCode::UNPROCESSABLE_ENTITY,
            "The item has no data.body object.",
        );
    }
    if key.scope.as_deref() == Some("post_client_item") {
        let platform = data_object
            .get("platform")
            .and_then(Value::as_str)
            .unwrap_or_default()
            .to_ascii_lowercase();
        if !CLIENT_PLATFORMS.contains(&platform.as_str()) {
            return error(
                StatusCode::FORBIDDEN,
                "A post_client_item token accepts only the platforms browser, android, ios, flash and client.",
            );
        }
    }
    let given_uuid = data_object
        .get("uuid")
        .and_then(Value::as_str)
        .map(str::to_string);
    let event_id = given_uuid
        .as_deref()
        .and_then(normalize::uuid)
        .unwrap_or_else(normalize::random_uuid);
    let answer_uuid = given_uuid
        .filter(|uuid| normalize::uuid(uuid).is_some())
        .unwrap_or_else(|| event_id.clone());

    let now = state.now();
    let project_limit = snapshot
        .project(key.project_id)
        .and_then(|p| p.rate_limit_per_minute);
    if let Err(limited) = state.limiter().check(
        (key.id, key.rate_limit_per_minute),
        (key.project_id, project_limit),
        1,
        now,
    ) {
        state.metrics().rate_limited.add(1, &now);
        let mut response = error(
            StatusCode::TOO_MANY_REQUESTS,
            "The access token is over its rate limit.",
        );
        rate_headers(
            &mut response,
            limited.limit,
            limited.remaining,
            limited.reset_after,
            now.timestamp(),
        );
        response
            .headers_mut()
            .insert("retry-after", HeaderValue::from(limited.retry_after));
        return response;
    }

    // The worker never stores the access token, so the spool does not keep
    // it either.
    let bytes = if item.remove("access_token").is_some() {
        serde_json::to_vec(&item).expect("a JSON object serializes")
    } else {
        data.to_vec()
    };
    let source = Source {
        protocol: Protocol::Rollbar,
        endpoint: Endpoint::Item,
        project_id: key.project_id,
        key_id: key.id,
    };
    let record = Meta::new(&source, event_id, &now, client_ip).record(&bytes);
    match state.spool().append(vec![record]).await {
        Ok(()) => {
            state.metrics().accepted.add(1, &now);
            state.keys().mark_used(key.id, now);
            axum::Json(json!({ "err": 0, "result": { "id": null, "uuid": answer_uuid } }))
                .into_response()
        }
        Err(SpoolError::Full) => {
            state.metrics().rate_limited.add(1, &now);
            let mut response = error(
                StatusCode::TOO_MANY_REQUESTS,
                "The server has too many items to write. Send again later.",
            );
            let limit = key.rate_limit_per_minute.unwrap_or(0);
            rate_headers(&mut response, limit, 0, SPOOL_FULL_RETRY, now.timestamp());
            response
                .headers_mut()
                .insert("retry-after", HeaderValue::from(SPOOL_FULL_RETRY));
            response
        }
        Err(other) => {
            tracing::error!(error = %other, "The ingest cannot write to the spool.");
            error(
                StatusCode::SERVICE_UNAVAILABLE,
                "The server cannot store the item now. Send again later.",
            )
        }
    }
}
