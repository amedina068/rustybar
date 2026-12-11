<?php

use App\Http\Controllers\AgentDocsController;
use App\Http\Middleware\EnsureInstanceAdminAccess;
use App\Http\Middleware\EnsureProductToken;
use App\Mcp\Servers\InstanceAdminServer;
use App\Mcp\Servers\RustybarServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| Product MCP server
|--------------------------------------------------------------------------
|
| An agent reads the issues of the projects of the user and changes their
| state. The route accepts only a Sanctum bearer token with a product
| ability (App\Support\TokenAbilities). Each tool checks its own ability.
| No `web` group, so the route needs no CSRF token.
|
*/
Mcp::web('/mcp', RustybarServer::class)
    ->middleware(['auth:sanctum', EnsureProductToken::class, 'throttle:120,1']);

/*
|--------------------------------------------------------------------------
| Instance-admin MCP server
|--------------------------------------------------------------------------
|
| The operator server runs over stdio. An agent starts it on the server:
|
|   ssh host docker exec -i rustybar php artisan mcp:start rustybar-admin
|
| The HTTP route exists only when MCP_ADMIN_ENABLED=true. It accepts only an
| owner token with the `instance_admin` ability that expires in 7 days or less.
|
*/
Mcp::local(InstanceAdminServer::HANDLE, InstanceAdminServer::class);

if (config('mcp.admin_enabled')) {
    Mcp::web('/mcp/admin', InstanceAdminServer::class)
        ->middleware(['auth:sanctum', EnsureInstanceAdminAccess::class, 'throttle:60,1']);
}

/*
|--------------------------------------------------------------------------
| Discovery for agents
|--------------------------------------------------------------------------
|
| llms.txt and skill.md render on each request from the code, so they list
| the tools and the commands of this version.
|
*/
Route::get('llms.txt', [AgentDocsController::class, 'llms'])->name('llms');
Route::get('skill.md', [AgentDocsController::class, 'skill'])->name('skill');
