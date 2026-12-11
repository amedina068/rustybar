<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The tables, keys and indexes that the Rust ingest uses. The queries here
 * use the same SQL as the ingest (ON CONFLICT upserts, binary payloads), so
 * the suite proves them on SQLite and on Postgres.
 */
class IngestSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function tables(): array
    {
        return collect([
            'organizations', 'organization_user', 'teams', 'team_user', 'users',
            'projects', 'project_keys', 'issues', 'events', 'event_tags',
            'issue_hourly_counts', 'issue_signals', 'releases', 'environments',
            'alert_rules', 'alert_rule_channel', 'notification_channels',
            'issue_comments', 'issue_activity',
        ])->mapWithKeys(fn (string $table): array => [$table => [$table]])->all();
    }

    #[DataProvider('tables')]
    public function test_the_table_exists(string $table): void
    {
        $this->assertTrue(Schema::hasTable($table));
    }

    public function test_an_event_id_is_unique_for_each_project(): void
    {
        [$projectId, $issueId] = $this->projectWithIssue();
        $otherProjectId = $this->project('other');
        $otherIssueId = $this->issue($otherProjectId, str_repeat('b', 64));

        $this->event($projectId, $issueId, '0f8fad5b-d9cb-469f-a165-70867728950e');
        $this->event($otherProjectId, $otherIssueId, '0f8fad5b-d9cb-469f-a165-70867728950e');

        $this->expectException(QueryException::class);
        $this->event($projectId, $issueId, '0f8fad5b-d9cb-469f-a165-70867728950e');
    }

    public function test_a_fingerprint_is_unique_for_each_project(): void
    {
        [$projectId] = $this->projectWithIssue();

        $this->expectException(QueryException::class);
        $this->issue($projectId, str_repeat('a', 64));
    }

    public function test_the_hourly_counter_upsert_adds_to_the_count(): void
    {
        [$projectId, $issueId] = $this->projectWithIssue();
        $sql = 'insert into issue_hourly_counts (issue_id, project_id, hour, count) values (?, ?, ?, ?) '
            .'on conflict (issue_id, hour) do update set count = issue_hourly_counts.count + excluded.count';

        DB::statement($sql, [$issueId, $projectId, '2026-12-11 10:00:00', 3]);
        DB::statement($sql, [$issueId, $projectId, '2026-12-11 10:00:00', 4]);
        DB::statement($sql, [$issueId, $projectId, '2026-12-11 11:00:00', 1]);

        $this->assertSame(
            [7, 1],
            DB::table('issue_hourly_counts')->orderBy('hour')->pluck('count')->map(fn ($count): int => (int) $count)->all(),
        );
    }

    public function test_the_release_and_environment_inserts_ignore_a_second_row(): void
    {
        $projectId = $this->project('api');

        foreach (['releases' => ['version', '1.2.0'], 'environments' => ['name', 'production']] as $table => [$column, $value]) {
            $sql = "insert into {$table} (project_id, {$column}, created_at, updated_at) values (?, ?, ?, ?) "
                ."on conflict (project_id, {$column}) do nothing";

            DB::statement($sql, [$projectId, $value, '2026-12-11 10:00:00', '2026-12-11 10:00:00']);
            DB::statement($sql, [$projectId, $value, '2026-12-11 11:00:00', '2026-12-11 11:00:00']);

            $this->assertSame(1, DB::table($table)->count(), $table);
        }
    }

    public function test_the_payload_keeps_binary_bytes(): void
    {
        [$projectId, $issueId] = $this->projectWithIssue();
        // A gzip stream starts with these bytes. The NUL byte and the bytes
        // above 0x7f prove that the column is binary, not text.
        $payload = "\x1f\x8b\x08\x00\x00\x00\x00\x00\x00\xff".random_bytes(64);
        $id = $this->event($projectId, $issueId, 'b3c1d7a4-6a9f-4d2e-9a3e-1f2b3c4d5e6f');

        if (DB::getDriverName() === 'pgsql') {
            DB::update('update events set payload = decode(?, \'hex\') where id = ?', [bin2hex($payload), $id]);
        } else {
            DB::update('update events set payload = X\''.bin2hex($payload).'\' where id = ?', [$id]);
        }

        $stored = DB::table('events')->where('id', $id)->value('payload');
        $stored = is_resource($stored) ? stream_get_contents($stored) : $stored;

        $this->assertSame(bin2hex($payload), bin2hex((string) $stored));
    }

    public function test_deleting_a_project_deletes_its_issues_events_and_counters(): void
    {
        [$projectId, $issueId] = $this->projectWithIssue();
        $eventId = $this->event($projectId, $issueId, '9b2e8f4c-1d3a-4b5c-8d7e-6f5a4b3c2d1e');
        DB::table('event_tags')->insert(['event_id' => $eventId, 'project_id' => $projectId, 'issue_id' => $issueId, 'key' => 'browser', 'value' => 'Firefox']);
        DB::table('issue_hourly_counts')->insert(['issue_id' => $issueId, 'project_id' => $projectId, 'hour' => '2026-12-11 10:00:00', 'count' => 1]);
        DB::table('issue_signals')->insert(['project_id' => $projectId, 'issue_id' => $issueId, 'kind' => 'new_issue', 'created_at' => '2026-12-11 10:00:00']);

        DB::table('projects')->where('id', $projectId)->delete();

        foreach (['issues', 'events', 'event_tags', 'issue_hourly_counts', 'issue_signals'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: bool}>
     */
    public static function indexes(): array
    {
        return [
            'event tags by key and value' => ['event_tags', ['project_id', 'key', 'value'], false],
            'event tags of an issue' => ['event_tags', ['issue_id', 'key', 'value'], false],
            'events of an issue' => ['events', ['issue_id', 'received_at'], false],
            'events of a project' => ['events', ['project_id', 'received_at'], false],
            'events by release' => ['events', ['project_id', 'release'], false],
            'events by environment' => ['events', ['project_id', 'environment'], false],
            'events by user' => ['events', ['project_id', 'user_id'], false],
            'event id' => ['events', ['project_id', 'event_id'], true],
            'issue fingerprint' => ['issues', ['project_id', 'fingerprint'], true],
            'issue secondary hash' => ['issues', ['project_id', 'secondary_hash'], false],
            'issue list' => ['issues', ['project_id', 'status', 'last_seen'], false],
            'key lookup' => ['project_keys', ['public_key'], true],
            'key cache reload' => ['project_keys', ['updated_at'], false],
            'counters of a project' => ['issue_hourly_counts', ['project_id', 'hour'], false],
            'signal outbox' => ['issue_signals', ['processed_at', 'id'], false],
            'release version' => ['releases', ['project_id', 'version'], true],
            'environment name' => ['environments', ['project_id', 'name'], true],
        ];
    }

    /**
     * @param  list<string>  $columns
     */
    #[DataProvider('indexes')]
    public function test_the_index_exists(string $table, array $columns, bool $unique): void
    {
        $match = collect(Schema::getIndexes($table))->first(
            fn (array $index): bool => $index['columns'] === $columns && ($index['unique'] || $index['primary']) === $unique,
        );

        $this->assertNotNull($match, "No index on {$table} (".implode(', ', $columns).').');
    }

    public function test_the_hourly_counts_have_a_composite_primary_key(): void
    {
        $primary = collect(Schema::getIndexes('issue_hourly_counts'))->firstWhere('primary', true);

        $this->assertSame(['issue_id', 'hour'], $primary['columns'] ?? null);
    }

    private function project(string $slug): int
    {
        $organizationId = DB::table('organizations')->insertGetId([
            'name' => "Org {$slug}", 'slug' => "org-{$slug}", 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('projects')->insertGetId([
            'organization_id' => $organizationId, 'name' => ucfirst($slug), 'slug' => $slug,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function issue(int $projectId, string $fingerprint): int
    {
        return DB::table('issues')->insertGetId([
            'project_id' => $projectId,
            'fingerprint' => $fingerprint,
            'title' => 'RuntimeException: Boom',
            'level' => 'error',
            'first_seen' => '2026-12-11 10:00:00',
            'last_seen' => '2026-12-11 10:00:00',
            'times_seen' => 1,
            'created_at' => '2026-12-11 10:00:00',
            'updated_at' => '2026-12-11 10:00:00',
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function projectWithIssue(): array
    {
        $projectId = $this->project('api');

        return [$projectId, $this->issue($projectId, str_repeat('a', 64))];
    }

    private function event(int $projectId, int $issueId, string $eventId): int
    {
        return DB::table('events')->insertGetId([
            'project_id' => $projectId,
            'issue_id' => $issueId,
            'event_id' => $eventId,
            'received_at' => '2026-12-11 10:00:00',
            'level' => 'error',
            'payload' => '',
            'payload_size' => 0,
        ]);
    }
}
