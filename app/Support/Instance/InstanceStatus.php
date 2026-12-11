<?php

namespace App\Support\Instance;

use App\Mcp\Servers\InstanceAdminServer;
use App\Models\Event;
use App\Models\Project;
use App\Models\User;
use App\Support\InstanceSetup;
use Composer\InstalledVersions;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One snapshot of the state of this instance.
 *
 * `rustybar:status --json` prints it, and the `get-instance-status` tool of
 * the instance-admin MCP server returns it. Each value comes from a fast
 * local read or from the `/healthz` route of the ingest. The deeper checks
 * are in `InstanceDoctor`.
 */
class InstanceStatus
{
    public function __construct(private Migrator $migrator, private IngestHealth $ingest) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $database = $this->database();
        $connected = $database['connected'];
        $queueBeat = Heartbeats::last(Heartbeats::QUEUE);
        $schedulerBeat = Heartbeats::last(Heartbeats::SCHEDULER);
        $queueConnection = (string) config('queue.default');

        return [
            'version' => self::version(),
            'app_url' => (string) config('app.url'),
            'environment' => (string) config('app.env'),
            'database' => $database,
            'ingest' => $this->ingest->check(),
            'queue' => [
                'connection' => $queueConnection,
                'worker' => self::worker($queueConnection),
                'heartbeat_at' => $queueBeat?->toIso8601String(),
                // The sync driver runs each job inside the request. No worker
                // exists, so no beat is necessary.
                'healthy' => $queueConnection === 'sync' || Heartbeats::isFresh($queueBeat),
            ],
            'scheduler' => [
                'last_run_at' => $schedulerBeat?->toIso8601String(),
                'healthy' => Heartbeats::isFresh($schedulerBeat),
            ],
            'storage' => [
                'link' => file_exists(public_path('storage')),
                'writable' => is_writable(storage_path('app')),
            ],
            'mail_driver' => (string) config('mail.default'),
            'cache_driver' => (string) config('cache.default'),
            'mcp' => [
                'enabled' => true,
                'url' => McpConnect::url(),
                'admin_stdio_command' => 'php artisan mcp:start '.InstanceAdminServer::HANDLE,
                'admin_http_enabled' => (bool) config('mcp.admin_enabled'),
            ],
            'owner_exists' => $connected && $this->safely(fn (): bool => User::query()->where('is_owner', true)->exists(), false),
            'projects_count' => $connected ? $this->safely(fn (): int => Project::query()->count(), null) : null,
            'events_last_hour' => $connected ? $this->safely(fn (): int => Event::query()->where('received_at', '>=', now()->subHour())->count(), null) : null,
            'setup_url' => $connected && $this->safely(fn (): bool => InstanceSetup::isNeeded(), false) ? InstanceSetup::url() : null,
        ];
    }

    /**
     * The `APP_VERSION` of the image, or the version that Composer knows.
     */
    public static function version(): string
    {
        $configured = config('app.version');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return (string) InstalledVersions::getRootPackage()['pretty_version'];
    }

    /**
     * The process that works the queue.
     */
    public static function worker(string $connection): string
    {
        return in_array($connection, ['sync', 'null'], true) ? 'none' : 'queue:work';
    }

    /**
     * @return array{driver: string, connected: bool, pending_migrations: int|null, error: string|null}
     */
    public function database(): array
    {
        $driver = (string) DB::connection()->getDriverName();

        try {
            DB::connection()->getPdo();
        } catch (Throwable $exception) {
            return ['driver' => $driver, 'connected' => false, 'pending_migrations' => null, 'error' => class_basename($exception).': '.(strtok($exception->getMessage(), "\n") ?: '')];
        }

        return ['driver' => $driver, 'connected' => true, 'pending_migrations' => $this->pendingMigrations(), 'error' => null];
    }

    public function pendingMigrations(): ?int
    {
        try {
            $files = $this->migrator->getMigrationFiles([...$this->migrator->paths(), database_path('migrations')]);

            if (! $this->migrator->repositoryExists()) {
                return count($files);
            }

            return count(array_diff(array_keys($files), $this->migrator->getRepository()->getRan()));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * True when the migrations table has the row that the ingest needs.
     */
    public function schemaMarkerRan(): ?bool
    {
        try {
            return DB::table('migrations')->where('migration', IngestHealth::SCHEMA_MIGRATION)->exists();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $read
     * @param  T  $fallback
     * @return T
     */
    private function safely(callable $read, mixed $fallback): mixed
    {
        try {
            return $read();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
