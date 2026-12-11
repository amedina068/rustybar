<?php

namespace App\Models;

use App\Enums\Level;
use App\Enums\SignalKind;
use Database\Factories\AlertRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An alert rule of a project. The trigger is the kind of signal that the
 * rule matches. The Rust ingest reads the active threshold rules.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property SignalKind $trigger
 * @property int|null $threshold_count
 * @property int|null $threshold_window_minutes
 * @property string|null $environment
 * @property Level|null $min_level
 * @property int $cooldown_minutes
 * @property bool $is_active
 * @property Carbon|null $last_fired_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['project_id', 'name', 'trigger', 'threshold_count', 'threshold_window_minutes', 'environment', 'min_level', 'cooldown_minutes', 'is_active'])]
class AlertRule extends Model
{
    /** @use HasFactory<AlertRuleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => SignalKind::class,
            'min_level' => Level::class,
            'threshold_count' => 'integer',
            'threshold_window_minutes' => 'integer',
            'cooldown_minutes' => 'integer',
            'is_active' => 'boolean',
            'last_fired_at' => 'datetime',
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
     * @return BelongsToMany<NotificationChannel, $this>
     */
    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(NotificationChannel::class, 'alert_rule_channel');
    }

    /**
     * @return HasMany<IssueSignal, $this>
     */
    public function signals(): HasMany
    {
        return $this->hasMany(IssueSignal::class);
    }
}
