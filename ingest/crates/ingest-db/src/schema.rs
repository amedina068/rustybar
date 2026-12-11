//! The schema check at start.
//!
//! Laravel owns every migration. The binary starts only when the Laravel
//! `migrations` table has a row for `EXPECTED_MIGRATION`. This keeps the two
//! processes on one schema.

use crate::Db;

/// The name of the last Laravel migration that this binary needs. When a
/// migration changes a table that the ingest reads or writes, set this name
/// to that migration. The PHP test `IngestSchemaContractTest` checks that the
/// migration file exists.
pub const EXPECTED_MIGRATION: &str = "2026_12_11_000900_ingest_schema_v1";

#[derive(Debug, thiserror::Error)]
pub enum SchemaError {
    #[error(
        "The database has no migrations table. Run php artisan migrate, then start rustybar-ingest again."
    )]
    NoMigrationsTable,
    #[error(
        "The database schema is not ready. The migrations table has no row for {expected}. Run php artisan migrate, then start rustybar-ingest again. If the error stays, the app and rustybar-ingest are from different releases."
    )]
    MissingMigration { expected: String },
    #[error("The schema check failed: {0}")]
    Database(#[from] sqlx::Error),
}

/// Returns `Ok` when the `migrations` table has a row for `expected`.
pub async fn check(db: &Db, expected: &str) -> Result<(), SchemaError> {
    let has_table: i64 = match db {
        Db::Sqlite(pool) => {
            sqlx::query_scalar(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'migrations'",
            )
            .fetch_one(pool)
            .await?
        }
        Db::Postgres(pool) => {
            sqlx::query_scalar(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'migrations'",
            )
            .fetch_one(pool)
            .await?
        }
    };

    if has_table == 0 {
        return Err(SchemaError::NoMigrationsTable);
    }

    let rows: i64 = match db {
        Db::Sqlite(pool) => {
            sqlx::query_scalar("SELECT COUNT(*) FROM migrations WHERE migration = ?")
                .bind(expected)
                .fetch_one(pool)
                .await?
        }
        Db::Postgres(pool) => {
            sqlx::query_scalar("SELECT COUNT(*) FROM migrations WHERE migration = $1")
                .bind(expected)
                .fetch_one(pool)
                .await?
        }
    };

    if rows == 0 {
        return Err(SchemaError::MissingMigration {
            expected: expected.to_string(),
        });
    }

    Ok(())
}
