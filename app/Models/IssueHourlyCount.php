<?php

namespace App\Models;

use Database\Factories\IssueHourlyCountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The count of events of an issue in one hour (UTC). The primary key is
 * (issue_id, hour). Eloquent has no composite keys, so this model is for
 * reads and inserts only. Only the Rust ingest writes the rows.
 *
 * @property int $issue_id
 * @property int $project_id
 * @property Carbon $hour
 * @property int $count
 */
class IssueHourlyCount extends Model
{
    /** @use HasFactory<IssueHourlyCountFactory> */
    use HasFactory;

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hour' => 'datetime',
            'count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
