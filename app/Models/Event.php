<?php

namespace App\Models;

use App\Casts\AsEventPayload;
use App\Enums\Level;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One accepted event. Only the Rust ingest inserts events. The payload is
 * the normalized event of docs/event-model.md, and the other columns are
 * copies of the fields that the dashboard searches.
 *
 * @property int $id
 * @property int $project_id
 * @property int $issue_id
 * @property string $event_id
 * @property Carbon $received_at
 * @property Carbon|null $occurred_at
 * @property string|null $environment
 * @property string|null $release
 * @property Level $level
 * @property string|null $platform
 * @property string|null $user_id
 * @property array<string, mixed> $payload
 * @property int $payload_size
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'occurred_at' => 'datetime',
            'level' => Level::class,
            'payload' => AsEventPayload::class,
            'payload_size' => 'integer',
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
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * @return HasMany<EventTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(EventTag::class);
    }
}
