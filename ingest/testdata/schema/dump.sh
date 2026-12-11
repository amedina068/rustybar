#!/bin/sh
# Writes the schema files that the Rust tests load. The files are the schema
# that `php artisan migrate` makes. Run this script after a migration changes
# a table. The CI job "Ingest on a migrated database" runs it and fails when
# the committed files are not current.
#
# Usage: dump.sh <sqlite file> [<postgres URL>]
#   The SQLite file and the Postgres database must be migrated.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
sqlite_file=$1
pg_url=${2:-}

# Some versions of the sqlite3 shell print "CREATE TABLE IF NOT EXISTS".
# The sed command makes the output the same for each version.
sqlite3 "$sqlite_file" .schema \
    | grep -v '^CREATE TABLE sqlite_sequence' \
    | sed 's/^CREATE TABLE IF NOT EXISTS /CREATE TABLE /' > "$here/sqlite.sql"

if [ -n "$pg_url" ]; then
    pg_dump --schema-only --no-owner --no-privileges --no-comments "$pg_url" \
        | grep -v -E '^(--|SET |SELECT pg_catalog\.set_config|\\(un)?restrict)' \
        | sed 's/public\.//g' \
        | cat -s > "$here/pgsql.sql"
fi
