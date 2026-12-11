//! The binary stops with a clear message when it cannot start.

use std::process::{Command, Output};

const BIN: &str = env!("CARGO_BIN_EXE_rustybar-ingest");

fn run(vars: &[(&str, &str)]) -> Output {
    let mut command = Command::new(BIN);
    command
        .env_clear()
        .env("RUSTYBAR_INGEST_ADDR", "127.0.0.1:0");
    for (name, value) in vars {
        command.env(name, value);
    }
    command.output().expect("run the binary")
}

fn sqlite_file(sql: &[&str]) -> (tempfile::TempDir, String) {
    let dir = tempfile::tempdir().expect("temp dir");
    let path = dir.path().join("database.sqlite");
    std::fs::File::create(&path).expect("create the database file");
    let path = path.to_string_lossy().into_owned();
    let runtime = tokio::runtime::Runtime::new().expect("runtime");
    runtime.block_on(async {
        let db = ingest_db::Db::connect(&ingest_db::DbConfig::Sqlite { path: path.clone() })
            .await
            .expect("connect");
        for statement in sql {
            db.execute(statement).await.expect("sql");
        }
        db.close().await;
    });
    (dir, path)
}

#[test]
fn it_stops_when_the_expected_migration_is_missing() {
    let (_dir, path) = sqlite_file(&[
        "create table migrations (id integer primary key autoincrement, migration varchar not null, batch integer not null)",
        "insert into migrations (migration, batch) values ('0001_01_01_000000_create_users_table', 1)",
    ]);

    let output = run(&[("DB_CONNECTION", "sqlite"), ("DB_DATABASE", &path)]);
    let stderr = String::from_utf8_lossy(&output.stderr);

    assert_eq!(output.status.code(), Some(1), "{stderr}");
    assert!(
        stderr.contains(ingest_db::schema::EXPECTED_MIGRATION),
        "{stderr}"
    );
    assert!(stderr.contains("php artisan migrate"), "{stderr}");
}

#[test]
fn it_stops_when_the_database_has_no_migrations_table() {
    let (_dir, path) = sqlite_file(&[]);

    let output = run(&[("DB_DATABASE", &path)]);
    let stderr = String::from_utf8_lossy(&output.stderr);

    assert_eq!(output.status.code(), Some(1), "{stderr}");
    assert!(stderr.contains("no migrations table"), "{stderr}");
}

#[test]
fn it_stops_when_the_driver_is_not_supported() {
    let output = run(&[("DB_CONNECTION", "mysql")]);
    let stderr = String::from_utf8_lossy(&output.stderr);

    assert_eq!(output.status.code(), Some(2), "{stderr}");
    assert!(stderr.contains("mysql"), "{stderr}");
}

#[test]
fn it_stops_when_the_sqlite_file_is_missing() {
    let dir = tempfile::tempdir().expect("temp dir");
    let path = dir.path().join("missing.sqlite");

    let output = run(&[("DB_DATABASE", &path.to_string_lossy())]);
    let stderr = String::from_utf8_lossy(&output.stderr);

    assert_eq!(output.status.code(), Some(1), "{stderr}");
    assert!(stderr.contains("cannot connect"), "{stderr}");
}
