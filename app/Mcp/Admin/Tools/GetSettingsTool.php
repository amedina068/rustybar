<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Models\Project;
use App\Support\Instance\IngestHealth;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-settings')]
#[Title('Get settings')]
#[Description('Returns the settings that set-setting can change (allowed, with the allowed values), their current value in each project, and the read-only settings that come from the environment.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetSettingsTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        return $this->audited($request, fn (): Response => self::ok([
            'allowed' => SetSettingTool::ALLOWED,
            'projects' => Project::query()->orderBy('id')->get()->map(fn (Project $project): array => [
                'id' => $project->id,
                'slug' => $project->slug,
                'settings' => SetSettingTool::valuesOf($project),
            ])->values()->all(),
            'read_only' => [
                'app_url' => (string) config('app.url'),
                'mail_driver' => (string) config('mail.default'),
                'queue_connection' => (string) config('queue.default'),
                'cache_store' => (string) config('cache.default'),
                'database_driver' => (string) config('database.default'),
                'ingest_enabled' => IngestHealth::enabled(),
                'ingest_health_url' => IngestHealth::url(),
                'spool_path' => (string) config('rustybar.ingest.spool_path'),
                'spool_max_bytes' => (int) config('rustybar.ingest.spool_max_bytes'),
                'mcp_admin_http_enabled' => (bool) config('mcp.admin_enabled'),
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
