//! The Sentry routes: `POST /api/{project_id}/envelope/` and
//! `POST /api/{project_id}/store/`.
//!
//! The key comes from 3 sources: the `X-Sentry-Auth` header, the
//! `sentry_key` query parameter, and the `dsn` of the envelope header. When
//! two sources are present, they must match. With no source, or with a key
//! that is not active or that belongs to another project, the answer is 403.

use std::collections::HashMap;
use std::io::Read;

use axum::extract::{Path, Query, Request, State};
use axum::http::{HeaderMap, HeaderValue, StatusCode};
use axum::response::{IntoResponse, Response};
use base64::Engine;
use bytes::Bytes;
use ingest_core::envelope;
use ingest_core::limits::{MAX_EVENT_BYTES, http};
use ingest_core::model::{Endpoint, Protocol};
use ingest_core::normalize;
use serde::Deserialize;
use serde_json::{Value, json};

use crate::body::{self, BodyError};
use crate::ratelimit::Limited;
use crate::spool::SpoolError;
use crate::worker::{Meta, Source};
use crate::{AppState, client_ip};

/// The seconds that an SDK waits after a 429 for a full spool.
const SPOOL_FULL_RETRY: u64 = 10;

/// A Sentry error answer: `{"detail": "..."}` and the `X-Sentry-Error`
/// header.
fn error(status: StatusCode, detail: &str) -> Response {
    let mut response = (status, axum::Json(json!({ "detail": detail }))).into_response();
    if let Ok(value) = HeaderValue::from_str(detail) {
        response.headers_mut().insert("x-sentry-error", value);
    }
    response
}

fn body_error(problem: &BodyError) -> Response {
    match problem {
        BodyError::TooLarge => error(StatusCode::PAYLOAD_TOO_LARGE, "The request is too large."),
        other => error(StatusCode::BAD_REQUEST, &other.to_string()),
    }
}

fn too_many(retry_after: u64, scope: &str, detail: &str) -> Response {
    let mut response = error(StatusCode::TOO_MANY_REQUESTS, detail);
    let headers = response.headers_mut();
    headers.insert("retry-after", HeaderValue::from(retry_after));
    if let Ok(value) = HeaderValue::from_str(&format!("{retry_after}::{scope}")) {
        headers.insert("x-sentry-rate-limits", value);
    }
    response
}

/// Reads `sentry_key` from a header value such as
/// `Sentry sentry_key=abc, sentry_version=7`.
fn header_key(headers: &HeaderMap) -> Option<String> {
    let value = headers
        .get("x-sentry-auth")
        .or_else(|| {
            headers
                .get("authorization")
                .filter(|v| v.as_bytes().starts_with(b"Sentry "))
        })?
        .to_str()
        .ok()?;
    let value = value.trim();
    let value = value.strip_prefix("Sentry ").unwrap_or(value);
    value.split(',').find_map(|part| {
        let (name, key) = part.trim().split_once('=')?;
        (name.trim() == "sentry_key").then(|| key.trim().to_string())
    })
}

/// The public key and the project id of a DSN:
/// `https://<public_key>@<host>/<project_id>`.
fn dsn_parts(dsn: &str) -> Option<(String, Option<i64>)> {
    let (_, rest) = dsn.split_once("://")?;
    let (user, after) = rest.split_once('@')?;
    let key = user.split(':').next()?.to_string();
    let project = after
        .trim_end_matches('/')
        .rsplit('/')
        .next()
        .and_then(|id| id.parse().ok());
    (!key.is_empty()).then_some((key, project))
}

/// The key that the request names, after the match rule.
fn request_key(
    query: &HashMap<String, String>,
    headers: &HeaderMap,
    dsn: Option<&str>,
    project_id: i64,
) -> Result<String, Response> {
    let mut keys: Vec<String> = Vec::new();
    if let Some(key) = query.get("sentry_key").filter(|k| !k.is_empty()) {
        keys.push(key.clone());
    }
    if let Some(key) = header_key(headers) {
        keys.push(key);
    }
    if let Some(dsn) = dsn {
        let Some((key, dsn_project)) = dsn_parts(dsn) else {
            return Err(error(
                StatusCode::FORBIDDEN,
                "The DSN of the envelope is not valid.",
            ));
        };
        if dsn_project.is_some_and(|id| id != project_id) {
            return Err(error(
                StatusCode::FORBIDDEN,
                "The DSN of the envelope names another project.",
            ));
        }
        keys.push(key);
    }
    let Some(first) = keys.first().cloned() else {
        return Err(error(
            StatusCode::FORBIDDEN,
            "The request has no key. Send the X-Sentry-Auth header or the sentry_key parameter.",
        ));
    };
    if keys.iter().any(|key| *key != first) {
        return Err(error(
            StatusCode::FORBIDDEN,
            "The keys of the request do not match.",
        ));
    }
    Ok(first)
}

/// The key row after the checks.
struct Accepted {
    key_id: i64,
    key_limit: Option<i64>,
    project_limit: Option<i64>,
}

fn check_key(state: &AppState, public_key: &str, project_id: i64) -> Result<Accepted, Response> {
    let snapshot = state.keys().snapshot();
    let key = snapshot
        .keys
        .get(public_key)
        .filter(|key| key.kind == "sentry" && key.project_id == project_id);
    let Some(key) = key else {
        return Err(error(
            StatusCode::FORBIDDEN,
            "The key is not valid for this project.",
        ));
    };
    if !key.is_active {
        return Err(error(StatusCode::FORBIDDEN, "The key is disabled."));
    }
    let project_limit = snapshot
        .project(project_id)
        .and_then(|p| p.rate_limit_per_minute);
    Ok(Accepted {
        key_id: key.id,
        key_limit: key.rate_limit_per_minute,
        project_limit,
    })
}

#[derive(Deserialize)]
struct EventProbe {
    #[serde(default)]
    event_id: Option<Value>,
}

/// Checks that the event is a JSON object, and returns its id.
fn event_id(event: &[u8], fallback: Option<&str>) -> Result<String, Response> {
    let probe: EventProbe = serde_json::from_slice(event)
        .map_err(|_| error(StatusCode::BAD_REQUEST, "The event is not a JSON object."))?;
    Ok(probe
        .event_id
        .as_ref()
        .and_then(Value::as_str)
        .or(fallback)
        .and_then(normalize::uuid)
        .unwrap_or_else(normalize::random_uuid))
}

fn project_id(raw: &str) -> Result<i64, Response> {
    raw.parse()
        .map_err(|_| error(StatusCode::NOT_FOUND, "The project id is not a number."))
}

/// `POST /api/{project_id}/envelope/`
pub async fn envelope(
    State(state): State<AppState>,
    Path(project): Path<String>,
    Query(query): Query<HashMap<String, String>>,
    request: Request,
) -> Response {
    let project_id = match project_id(&project) {
        Ok(id) => id,
        Err(response) => return response,
    };
    let client_ip = client_ip(&request);
    let (parts, body) = request.into_parts();
    let raw = match body::read(body, http::MAX_COMPRESSED_BYTES).await {
        Ok(raw) => raw,
        Err(e) => return body_error(&e),
    };
    let data = match body::decode(&parts.headers, raw, http::MAX_ENVELOPE_BYTES) {
        Ok(data) => data,
        Err(e) => return body_error(&e),
    };
    let data = match body::payload(&parts.headers, data, &["envelope", "sentry"]).await {
        Ok(data) => data,
        Err(e) => return body_error(&e),
    };
    let parsed = match envelope::parse(&data) {
        Ok(parsed) => parsed,
        Err(e) => {
            return error(
                StatusCode::BAD_REQUEST,
                &format!("The envelope is not valid: {e}."),
            );
        }
    };

    let dsn = parsed.header.get("dsn").and_then(Value::as_str);
    let public_key = match request_key(&query, &parts.headers, dsn, project_id) {
        Ok(key) => key,
        Err(response) => return response,
    };
    let accepted = match check_key(&state, &public_key, project_id) {
        Ok(accepted) => accepted,
        Err(response) => return response,
    };

    let now = state.now();
    let header_id = parsed.header.get("event_id").and_then(Value::as_str);
    let mut events: Vec<(String, &[u8])> = Vec::new();
    let mut dropped_items = 0;
    for item in &parsed.items {
        match item.ty() {
            "event" => {
                if item.payload.len() > MAX_EVENT_BYTES {
                    return error(
                        StatusCode::PAYLOAD_TOO_LARGE,
                        "The event is larger than 1 MiB.",
                    );
                }
                match event_id(item.payload, header_id) {
                    Ok(id) => events.push((id, item.payload)),
                    Err(response) => return response,
                }
            }
            "client_report" => {
                state
                    .metrics()
                    .client_discarded
                    .add(discarded_events(item.payload), &now);
                dropped_items += 1;
            }
            _ => dropped_items += 1,
        }
    }
    state.metrics().items_dropped.add(dropped_items, &now);

    if events.is_empty() {
        state.keys().mark_used(accepted.key_id, now);
        let id = header_id
            .and_then(normalize::uuid)
            .map(|id| id.replace('-', ""));
        return match id {
            Some(id) => axum::Json(json!({ "id": id })).into_response(),
            None => axum::Json(json!({})).into_response(),
        };
    }

    let first_id = events[0].0.replace('-', "");
    let source = Source {
        protocol: Protocol::Sentry,
        endpoint: Endpoint::Envelope,
        project_id,
        key_id: accepted.key_id,
    };
    let records = events
        .iter()
        .map(|(id, payload)| {
            Meta::new(&source, id.clone(), &now, client_ip.clone()).record(payload)
        })
        .collect();
    if let Err(response) = spool(&state, &accepted, project_id, records).await {
        return response;
    }
    axum::Json(json!({ "id": first_id })).into_response()
}

/// `POST /api/{project_id}/store/`. The body is one event. A very old
/// client sends the event as base64 of zlib data.
pub async fn store(
    State(state): State<AppState>,
    Path(project): Path<String>,
    Query(query): Query<HashMap<String, String>>,
    request: Request,
) -> Response {
    let project_id = match project_id(&project) {
        Ok(id) => id,
        Err(response) => return response,
    };
    let client_ip = client_ip(&request);
    let (parts, body) = request.into_parts();
    let raw = match body::read(body, http::MAX_COMPRESSED_BYTES).await {
        Ok(raw) => raw,
        Err(e) => return body_error(&e),
    };
    let data = match body::decode(&parts.headers, raw, http::MAX_EVENT_BODY_BYTES) {
        Ok(data) => data,
        Err(e) => return body_error(&e),
    };
    let data = match body::payload(&parts.headers, data, &["sentry", "event"]).await {
        Ok(data) => legacy_body(data),
        Err(e) => return body_error(&e),
    };
    if data.len() > MAX_EVENT_BYTES {
        return error(
            StatusCode::PAYLOAD_TOO_LARGE,
            "The event is larger than 1 MiB.",
        );
    }

    let public_key = match request_key(&query, &parts.headers, None, project_id) {
        Ok(key) => key,
        Err(response) => return response,
    };
    let accepted = match check_key(&state, &public_key, project_id) {
        Ok(accepted) => accepted,
        Err(response) => return response,
    };
    let id = match event_id(&data, None) {
        Ok(id) => id,
        Err(response) => return response,
    };

    let now = state.now();
    let source = Source {
        protocol: Protocol::Sentry,
        endpoint: Endpoint::Store,
        project_id,
        key_id: accepted.key_id,
    };
    let record = Meta::new(&source, id.clone(), &now, client_ip).record(&data);
    if let Err(response) = spool(&state, &accepted, project_id, vec![record]).await {
        return response;
    }
    axum::Json(json!({ "id": id.replace('-', "") })).into_response()
}

/// Applies the rate limits, writes the records to the spool and counts
/// them.
async fn spool(
    state: &AppState,
    accepted: &Accepted,
    project_id: i64,
    records: Vec<Vec<u8>>,
) -> Result<(), Response> {
    let now = state.now();
    let count = records.len() as u32;
    if let Err(Limited {
        scope, retry_after, ..
    }) = state.limiter().check(
        (accepted.key_id, accepted.key_limit),
        (project_id, accepted.project_limit),
        count,
        now,
    ) {
        state.metrics().rate_limited.add(1, &now);
        return Err(too_many(
            retry_after,
            scope.sentry_name(),
            "The key or the project is over its rate limit.",
        ));
    }
    match state.spool().append(records).await {
        Ok(()) => {
            state.metrics().accepted.add(u64::from(count), &now);
            state.keys().mark_used(accepted.key_id, now);
            Ok(())
        }
        Err(SpoolError::Full) => {
            state.metrics().rate_limited.add(1, &now);
            Err(too_many(
                SPOOL_FULL_RETRY,
                "organization",
                "The server has too many events to write. Send again later.",
            ))
        }
        Err(other) => {
            tracing::error!(error = %other, "The ingest cannot write to the spool.");
            let mut response = error(
                StatusCode::SERVICE_UNAVAILABLE,
                "The server cannot store the event now. Send again later.",
            );
            response
                .headers_mut()
                .insert("retry-after", HeaderValue::from(SPOOL_FULL_RETRY));
            Err(response)
        }
    }
}

/// The sum of `quantity` in the `discarded_events` of a client report.
fn discarded_events(payload: &[u8]) -> u64 {
    let Ok(report) = serde_json::from_slice::<Value>(payload) else {
        return 0;
    };
    report
        .get("discarded_events")
        .and_then(Value::as_array)
        .map(|items| {
            items
                .iter()
                .filter_map(|item| item.get("quantity").and_then(Value::as_u64))
                .sum()
        })
        .unwrap_or(0)
}

/// An old client sends the event as base64 of zlib data. Any other body
/// stays the same.
fn legacy_body(data: Bytes) -> Bytes {
    let first = data.iter().find(|b| !b.is_ascii_whitespace());
    if first == Some(&b'{') || first.is_none() {
        return data;
    }
    let Ok(compressed) = base64::engine::general_purpose::STANDARD.decode(data.trim_ascii()) else {
        return data;
    };
    let mut json = Vec::new();
    match flate2::read::ZlibDecoder::new(&compressed[..])
        .take(MAX_EVENT_BYTES as u64 + 1)
        .read_to_end(&mut json)
    {
        Ok(_) => Bytes::from(json),
        Err(_) => data,
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn the_auth_header_gives_the_key() {
        let mut headers = HeaderMap::new();
        headers.insert(
            "x-sentry-auth",
            HeaderValue::from_static(
                "Sentry sentry_version=7, sentry_client=sentry.php/4.19.1, sentry_key=abc123",
            ),
        );
        assert_eq!(header_key(&headers).as_deref(), Some("abc123"));
    }

    #[test]
    fn a_dsn_gives_the_key_and_the_project() {
        assert_eq!(
            dsn_parts("http://5f3a@localhost:8080/1"),
            Some(("5f3a".into(), Some(1)))
        );
        assert_eq!(
            dsn_parts("https://key:secret@example.com/path/42/"),
            Some(("key".into(), Some(42)))
        );
        assert_eq!(dsn_parts("not a dsn"), None);
    }

    #[test]
    fn client_reports_count_the_quantity() {
        let report = br#"{"discarded_events":[{"reason":"queue_overflow","category":"error","quantity":3},{"reason":"x","category":"error","quantity":2}]}"#;
        assert_eq!(discarded_events(report), 5);
        assert_eq!(discarded_events(b"nope"), 0);
    }

    #[test]
    fn a_legacy_body_is_decoded() {
        use std::io::Write;
        let mut zlib = flate2::write::ZlibEncoder::new(Vec::new(), flate2::Compression::default());
        zlib.write_all(br#"{"message":"hi"}"#).unwrap();
        let encoded = base64::engine::general_purpose::STANDARD.encode(zlib.finish().unwrap());
        assert_eq!(legacy_body(Bytes::from(encoded)), r#"{"message":"hi"}"#);
        assert_eq!(legacy_body(Bytes::from("{}")), "{}");
    }
}
