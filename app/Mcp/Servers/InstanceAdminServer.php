<?php

namespace App\Mcp\Servers;

use App\Mcp\Admin\Tools\CreateApiTokenTool;
use App\Mcp\Admin\Tools\CreateProjectTool;
use App\Mcp\Admin\Tools\GetIngestHealthTool;
use App\Mcp\Admin\Tools\GetInstanceStatusTool;
use App\Mcp\Admin\Tools\GetQueueHealthTool;
use App\Mcp\Admin\Tools\GetSettingsTool;
use App\Mcp\Admin\Tools\InviteUserTool;
use App\Mcp\Admin\Tools\ListApiTokensTool;
use App\Mcp\Admin\Tools\ListProjectsTool;
use App\Mcp\Admin\Tools\ListUsersTool;
use App\Mcp\Admin\Tools\ReadRecentErrorsTool;
use App\Mcp\Admin\Tools\RetryFailedJobsTool;
use App\Mcp\Admin\Tools\RevokeApiTokenTool;
use App\Mcp\Admin\Tools\RunDoctorTool;
use App\Mcp\Admin\Tools\SendTestEmailTool;
use App\Mcp\Admin\Tools\SetSettingTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

/**
 * The instance-admin MCP server. It operates the instance, not the issues of
 * a project.
 *
 * It runs over stdio by default. An agent starts it on the server:
 *
 *   ssh host docker exec -i rustybar php artisan mcp:start rustybar-admin
 *
 * With MCP_ADMIN_ENABLED=true, `/mcp/admin` also serves it over HTTP, for an
 * owner with an `instance_admin` token only (`EnsureInstanceAdminAccess`).
 *
 * Each call writes an audit line (`AdminTool`). These actions stay CLI-only:
 * create the owner, promote or demote a user, rotate keys, revoke all tokens
 * and delete data.
 */
#[Name('rustybar instance admin')]
#[Version('1.0.0')]
#[Instructions(self::INSTRUCTIONS)]
class InstanceAdminServer extends Server
{
    public const INSTRUCTIONS = <<<'MARKDOWN'
This server operates one self-hosted rustybar instance. It does not triage issues.
For issues, events and releases, use the product MCP server at `/mcp`.

Start with `get-instance-status`. When a value looks wrong, call `run-doctor`. Each
check has a `fix`. Give the `fix` to the human, or call the tool that it names.

The Rust ingest accepts the events of the Sentry and Rollbar SDKs. Call
`get-ingest-health` to read its health, the spool size and the events each minute.
`list-projects` returns the DSN and the Rollbar token of each project.
`create-project` makes a new project with its keys.

A destructive tool (`revoke-api-token`, `retry-failed-jobs`) returns a preview first
and changes nothing. A tool that makes a secret (`create-api-token`, `invite-user`)
also returns a preview first. Show the preview to the human. Call the tool again
with `confirm: true` only after the human agrees.

`create-api-token` creates product tokens only. A token expires in 90 days by default. These actions are not tools. They
stay on the command line of the server: create the owner, promote or demote a user,
rotate keys, revoke all tokens and delete data.
MARKDOWN;

    /** The handle of `php artisan mcp:start`. */
    public const HANDLE = 'rustybar-admin';

    /**
     * Every tool is on one page, so a client that does not follow
     * `nextCursor` still sees all of them.
     */
    public int $defaultPaginationLength = 50;

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        GetInstanceStatusTool::class,
        RunDoctorTool::class,
        GetIngestHealthTool::class,
        ListProjectsTool::class,
        CreateProjectTool::class,
        ListUsersTool::class,
        InviteUserTool::class,
        ListApiTokensTool::class,
        CreateApiTokenTool::class,
        RevokeApiTokenTool::class,
        GetSettingsTool::class,
        SetSettingTool::class,
        GetQueueHealthTool::class,
        RetryFailedJobsTool::class,
        ReadRecentErrorsTool::class,
        SendTestEmailTool::class,
    ];
}
