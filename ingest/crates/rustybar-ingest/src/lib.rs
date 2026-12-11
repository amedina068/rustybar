//! The HTTP server of the rustybar ingest.
//!
//! In M0 the server has one route, `GET /healthz`. Every other route returns
//! 404. The ingest stream of M1 adds the Sentry and Rollbar routes.

use std::net::SocketAddr;

use axum::extract::State;
use axum::http::StatusCode;
use axum::routing::get;
use axum::{Json, Router};
use ingest_db::Db;
use serde_json::{Value, json};

/// The address when RUSTYBAR_INGEST_ADDR is not set. NGINX in the Docker
/// image sends the ingest routes to this address.
pub const DEFAULT_ADDR: &str = "127.0.0.1:8081";

pub const VERSION: &str = env!("CARGO_PKG_VERSION");

#[derive(Clone)]
pub struct AppState {
    db: Db,
}

impl AppState {
    pub fn new(db: Db) -> Self {
        Self { db }
    }

    pub fn db(&self) -> &Db {
        &self.db
    }
}

pub fn router(state: AppState) -> Router {
    Router::new()
        .route("/healthz", get(healthz))
        .fallback(not_found)
        .with_state(state)
}

/// Reads RUSTYBAR_INGEST_ADDR. An empty value is the same as no value.
pub fn listen_addr(value: Option<String>) -> Result<SocketAddr, String> {
    let value = value
        .filter(|value| !value.is_empty())
        .unwrap_or_else(|| DEFAULT_ADDR.to_string());

    value.parse().map_err(|_| {
        format!(
            "RUSTYBAR_INGEST_ADDR is \"{value}\". Use an IP address and a port, for example {DEFAULT_ADDR}."
        )
    })
}

/// Returns 200 when the database answers and 503 when it does not. Laravel
/// reads this route for `/up`, and NGINX serves it as `/ingest/healthz`.
async fn healthz(State(state): State<AppState>) -> (StatusCode, Json<Value>) {
    let driver = state.db.driver();

    match state.db.ping().await {
        Ok(()) => (
            StatusCode::OK,
            Json(json!({
                "status": "ok",
                "version": VERSION,
                "database": { "driver": driver, "status": "ok" },
            })),
        ),
        Err(error) => {
            tracing::warn!(%error, "The database did not answer the health check.");
            (
                StatusCode::SERVICE_UNAVAILABLE,
                Json(json!({
                    "status": "fail",
                    "version": VERSION,
                    "database": { "driver": driver, "status": "fail" },
                })),
            )
        }
    }
}

async fn not_found() -> (StatusCode, Json<Value>) {
    (StatusCode::NOT_FOUND, Json(json!({ "error": "not_found" })))
}
