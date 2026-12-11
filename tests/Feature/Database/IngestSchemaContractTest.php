<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Rust binary starts only when the migrations table has the migration in
 * EXPECTED_MIGRATION (ingest/crates/ingest-db/src/schema.rs). These tests
 * fail when the constant and the migrations are different.
 */
class IngestSchemaContractTest extends TestCase
{
    use RefreshDatabase;

    public static function expectedMigration(): string
    {
        $source = (string) file_get_contents(base_path('ingest/crates/ingest-db/src/schema.rs'));
        preg_match('/pub const EXPECTED_MIGRATION: &str = "([^"]+)";/', $source, $match);

        return $match[1] ?? '';
    }

    public function test_the_rust_constant_names_a_migration_file(): void
    {
        $name = self::expectedMigration();

        $this->assertNotSame('', $name, 'EXPECTED_MIGRATION was not found in schema.rs.');
        $this->assertFileExists(database_path("migrations/{$name}.php"));
    }

    public function test_the_expected_migration_is_the_last_migration(): void
    {
        $files = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => basename($path, '.php'))
            ->sort()
            ->values();

        $this->assertSame(
            self::expectedMigration(),
            $files->last(),
            'A new migration changes the schema of the ingest. Add the migration, then set EXPECTED_MIGRATION in schema.rs to the name of the last migration.',
        );
    }

    public function test_migrate_writes_the_row_that_rust_reads(): void
    {
        $this->assertTrue(
            DB::table('migrations')->where('migration', self::expectedMigration())->exists(),
        );
    }
}
