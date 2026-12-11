<?php

namespace App\Models;

use App\Enums\SignalKind;
use Database\Factories\IssueSignalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A row of the outbox from the Rust ingest to the Laravel alert dispatcher.
 * Rust inserts the row. Laravel writes only processed_at and attempts.
 *
 * @property int $id
 * @property int $project_id
 * @property int $issue_id
 * @property SignalKind $kind
 * @property string|null $event_id
 * @property int|null $alert_rule_id
 * @property array<string, mixed>|null $data
 * @property Carbon $created_at
 * @property Carbon|null $processed_at
 * @property int $attempts
 */
#[Fillable(['processed_at', 'attempts'])]
class IssueSignal extends Model
{
    /** @use HasFactory<IssueSignalFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SignalKind::class,
            'data' => 'array',
            'processed_at' => 'datetime',
            'attempts' => 'integer',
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
     * @return BelongsTo<AlertRule, $this>
     */
    public function alertRule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class);
    }
}
