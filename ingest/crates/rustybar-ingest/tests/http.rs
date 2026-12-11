//! The HTTP routes of M0: /healthz answers, and every other route is 404.

use axum::body::Body;
use axum::http::{Request, StatusCode};
use http_body_util::BodyExt;
use ingest_db::{Db, DbConfig};
use rustybar_ingest::{AppState, router};
use tower::ServiceExt;

async fn state() -> (tempfile::TempDir, AppState) {
    let dir = tempfile::tempdir().expect("temp dir");
    let path = dir.path().join("database.sqlite");
    std::fs::File::create(&path).expect("create the database file");
    let db = Db::connect(&DbConfig::Sqlite {
        path: path.to_string_lossy().into_owned(),
    })
    .await
    .expect("connect");
    (dir, AppState::new(db))
}

async fn get(state: AppState, uri: &str) -> (StatusCode, serde_json::Value) {
    let response = router(state)
        .oneshot(Request::get(uri).body(Body::empty()).expect("request"))
        .await
        .expect("response");
    let status = response.status();
    let bytes = response
        .into_body()
        .collect()
        .await
        .expect("body")
        .to_bytes();
    let json = serde_json::from_slice(&bytes).unwrap_or(serde_json::Value::Null);
    (status, json)
}

#[tokio::test]
async fn healthz_reports_the_database() {
    let (_dir, state) = state().await;

    let (status, json) = get(state, "/healthz").await;

    assert_eq!(status, StatusCode::OK);
    assert_eq!(json["status"], "ok");
    assert_eq!(json["database"]["driver"], "sqlite");
    assert_eq!(json["database"]["status"], "ok");
    assert_eq!(json["version"], env!("CARGO_PKG_VERSION"));
}

#[tokio::test]
async fn healthz_fails_when_the_database_does_not_answer() {
    let (_dir, state) = state().await;
    state.db().close().await;

    let (status, json) = get(state, "/healthz").await;

    assert_eq!(status, StatusCode::SERVICE_UNAVAILABLE);
    assert_eq!(json["status"], "fail");
    assert_eq!(json["database"]["status"], "fail");
}

#[tokio::test]
async fn every_other_route_is_not_found() {
    for uri in ["/", "/api/1/envelope/", "/api/1/item/", "/healthz/x"] {
        let (_dir, state) = state().await;
        let (status, json) = get(state, uri).await;
        assert_eq!(status, StatusCode::NOT_FOUND, "{uri}");
        assert_eq!(json["error"], "not_found", "{uri}");
    }
}

#[test]
fn the_listen_address_defaults_to_the_loopback_port_8081() {
    assert_eq!(
        rustybar_ingest::listen_addr(None).unwrap().to_string(),
        "127.0.0.1:8081"
    );
    assert_eq!(
        rustybar_ingest::listen_addr(Some("0.0.0.0:9000".into()))
            .unwrap()
            .to_string(),
        "0.0.0.0:9000"
    );
    assert!(rustybar_ingest::listen_addr(Some("localhost".into())).is_err());
}
