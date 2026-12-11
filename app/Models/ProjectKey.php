<?php

namespace App\Models;

use Database\Factories\ProjectKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Sentry public key or a Rollbar access token of a project. The Rust ingest
 * reads these rows to accept an event. docs/schema.md describes the columns.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string $kind
 * @property string $public_key
 * @property string|null $scope
 * @property bool $is_active
 * @property int|null $rate_limit_per_minute
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'kind', 'public_key', 'scope', 'is_active', 'rate_limit_per_minute'])]
class ProjectKey extends Model
{
    /** @use HasFactory<ProjectKeyFactory> */
    use HasFactory;

    public const KIND_SENTRY = 'sentry';

    public const KIND_ROLLBAR = 'rollbar';

    public const SCOPE_POST_SERVER_ITEM = 'post_server_item';

    public const SCOPE_POST_CLIENT_ITEM = 'post_client_item';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'rate_limit_per_minute' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * A new key: 32 lowercase hex characters, the format of a Sentry public
     * key and of a Rollbar access token.
     */
    public static function newPublicKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * The Sentry DSN of this key: scheme://<key>@<host>[:port][/path]/<project id>.
     * The host is the host of APP_URL. Returns null for a Rollbar token.
     */
    public function dsn(): ?string
    {
        if ($this->kind !== self::KIND_SENTRY) {
            return null;
        }

        $url = parse_url((string) config('app.url'));
        $scheme = $url['scheme'] ?? 'http';
        $host = $url['host'] ?? 'localhost';
        $port = isset($url['port']) ? ':'.$url['port'] : '';
        $path = rtrim($url['path'] ?? '', '/');

        return "{$scheme}://{$this->public_key}@{$host}{$port}{$path}/{$this->project_id}";
    }
}
