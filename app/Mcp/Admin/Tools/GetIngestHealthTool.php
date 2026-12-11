<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Models\Event;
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

#[Name('get-ingest-health')]
#[Title('Get ingest health')]
#[Description('Returns the health of the Rust ingest that accepts the Sentry and Rollbar events: the answer of its /healthz route (with the dropped events and the 429 count when the ingest reports them in details), the size of the spool and its limit, and the events that the database got in the last 5 minutes and the last hour. When the spool grows and the events each minute fall, the ingest worker cannot write to the database.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetIngestHealthTool extends AdminTool
{
    public function handle(Request $request, IngestHealth $ingest): Response
    {
        return $this->audited($request, function () use ($ingest): Response {
            $lastFive = Event::query()->where('received_at', '>=', now()->subMinutes(5))->count();

            return self::ok([
                'health' => $ingest->check(),
                'spool' => $ingest->spool(),
                'events' => [
                    'last_5_minutes' => $lastFive,
                    'per_minute' => round($lastFive / 5, 2),
                    'last_hour' => Event::query()->where('received_at', '>=', now()->subHour())->count(),
                ],
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
