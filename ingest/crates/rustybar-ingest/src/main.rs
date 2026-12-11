//! The rustybar-ingest binary.
//!
//! At start, the binary reads the `DB_*` variables, connects to the database
//! and checks the schema. If a step fails, it writes one clear line to stderr
//! and exits. The exit code is 2 for a wrong setting and 1 for other errors.

use std::io::IsTerminal;
use std::net::SocketAddr;
use std::process::ExitCode;
use std::sync::Arc;

use ingest_db::schema::{self, EXPECTED_MIGRATION};
use ingest_db::{Db, DbConfig};
use rustybar_ingest::{Settings, SystemClock, listen_addr, router, start};
use tokio::net::TcpListener;
use tokio::sync::watch;
use tracing_subscriber::EnvFilter;

const BAD_SETTING: u8 = 2;
const FAILED: u8 = 1;

#[tokio::main]
async fn main() -> ExitCode {
    tracing_subscriber::fmt()
        .with_writer(std::io::stderr)
        .with_ansi(std::io::stderr().is_terminal())
        .with_target(false)
        .with_env_filter(
            EnvFilter::try_from_env("RUSTYBAR_INGEST_LOG")
                .unwrap_or_else(|_| EnvFilter::new("info")),
        )
        .init();

    match run().await {
        Ok(()) => ExitCode::SUCCESS,
        Err((code, message)) => {
            tracing::error!("{message}");
            ExitCode::from(code)
        }
    }
}

async fn run() -> Result<(), (u8, String)> {
    let config = DbConfig::from_env().map_err(|error| (BAD_SETTING, error.to_string()))?;
    let addr = listen_addr(std::env::var("RUSTYBAR_INGEST_ADDR").ok())
        .map_err(|message| (BAD_SETTING, message))?;
    let settings = Settings::from_lookup(|name| std::env::var(name).ok())
        .map_err(|message| (BAD_SETTING, message))?;

    let db = Db::connect(&config).await.map_err(|error| {
        (
            FAILED,
            format!(
                "rustybar-ingest cannot connect to the {} database: {error}. Check the DB_* variables.",
                config.driver()
            ),
        )
    })?;

    schema::check(&db, EXPECTED_MIGRATION)
        .await
        .map_err(|error| (FAILED, error.to_string()))?;

    let (state, worker) = start(db.clone(), &settings, Arc::new(SystemClock))
        .await
        .map_err(|error| (FAILED, error.to_string()))?;
    if state.spool().pending() > 0 {
        tracing::info!(
            "The spool has {} events from the last run. The worker writes them first.",
            state.spool().pending()
        );
    }

    let listener = TcpListener::bind(addr).await.map_err(|error| {
        (
            FAILED,
            format!("rustybar-ingest cannot listen on {addr}: {error}."),
        )
    })?;

    tracing::info!(
        "rustybar-ingest listens on {addr}. The database is {}. The spool is {}.",
        db.driver(),
        settings.spool_dir.display()
    );

    let (stop, stopped) = watch::channel(false);
    let worker_task = tokio::spawn(worker.run(stopped.clone()));
    let background_task = tokio::spawn(state.clone().run_background(stopped));

    let served = axum::serve(
        listener,
        router(state).into_make_service_with_connect_info::<SocketAddr>(),
    )
    .with_graceful_shutdown(shutdown_signal())
    .await;

    // The worker finishes its batch. The events that it did not write stay
    // in the spool for the next start.
    let _ = stop.send(true);
    let _ = worker_task.await;
    let _ = background_task.await;
    served.map_err(|error| (FAILED, format!("The HTTP server stopped: {error}.")))?;

    db.close().await;
    tracing::info!("rustybar-ingest stopped.");

    Ok(())
}

/// Waits for SIGTERM (from s6 or Docker) or for Ctrl+C.
async fn shutdown_signal() {
    let ctrl_c = async {
        let _ = tokio::signal::ctrl_c().await;
    };

    #[cfg(unix)]
    let terminate = async {
        match tokio::signal::unix::signal(tokio::signal::unix::SignalKind::terminate()) {
            Ok(mut signal) => {
                signal.recv().await;
            }
            Err(_) => std::future::pending::<()>().await,
        }
    };

    #[cfg(not(unix))]
    let terminate = std::future::pending::<()>();

    tokio::select! {
        () = ctrl_c => {},
        () = terminate => {},
    }
}
