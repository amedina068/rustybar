<?php

namespace App\Models;

use App\Enums\IssueStatus;
use App\Enums\Level;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A group of events with the same fingerprint. The Rust ingest inserts the
 * row and updates the counters. Laravel writes only the state columns, so
 * only these columns are fillable. docs/schema.md describes each column.
 *
 * @property int $id
 * @property int $project_id
 * @property string $fingerprint
 * @property string|null $secondary_hash
 * @property int $grouping_version
 * @property string $title
 * @property string|null $culprit
 * @property Level $level
 * @property string|null $platform
 * @property IssueStatus $status
 * @property bool $is_regression
 * @property Carbon|null $regressed_at
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_in_release
 * @property Carbon|null $muted_until
 * @property int|null $assigned_user_id
 * @property Carbon $first_seen
 * @property Carbon $last_seen
 * @property int $times_seen
 * @property int $users_seen
 * @property string|null $first_release
 * @property string|null $last_release
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['status', 'is_regression', 'resolved_at', 'resolved_in_release', 'muted_until', 'assigned_user_id'])]
class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grouping_version' => 'integer',
            'level' => Level::class,
            'status' => IssueStatus::class,
            'is_regression' => 'boolean',
            'regressed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'muted_until' => 'datetime',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'times_seen' => 'integer',
            'users_seen' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<EventTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(EventTag::class);
    }

    /**
     * @return HasMany<IssueHourlyCount, $this>
     */
    public function hourlyCounts(): HasMany
    {
        return $this->hasMany(IssueHourlyCount::class);
    }

    /**
     * @return HasMany<IssueSignal, $this>
     */
    public function signals(): HasMany
    {
        return $this->hasMany(IssueSignal::class);
    }

    /**
     * @return HasMany<IssueComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class);
    }

    /**
     * @return HasMany<IssueActivity, $this>
     */
    public function activity(): HasMany
    {
        return $this->hasMany(IssueActivity::class);
    }
}
