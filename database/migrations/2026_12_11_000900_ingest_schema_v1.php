<?php

use Illuminate\Database\Migrations\Migration;

/**
 * The marker of the ingest schema, version 1. This migration changes no
 * table.
 *
 * The Rust binary starts only when the migrations table has a row with the
 * name of this file (EXPECTED_MIGRATION in ingest/crates/ingest-db/src/schema.rs).
 * When a new migration changes the schema, add it after this file and set
 * EXPECTED_MIGRATION to its name. IngestSchemaContractTest checks the two
 * names.
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
