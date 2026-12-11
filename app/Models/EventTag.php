<?php

namespace App\Models;

use Database\Factories\EventTagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tag of an event. project_id and issue_id are copies of the event
 * columns, so a tag search needs no join. Only the Rust ingest writes tags.
 *
 * @property int $id
 * @property int $event_id
 * @property int $project_id
 * @property int $issue_id
 * @property string $key
 * @property string $value
 */
class EventTag extends Model
{
    /** @use HasFactory<EventTagFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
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
