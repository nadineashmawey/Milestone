<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** TSK-10 (FR-58): a problem a student reports, answered by a TA or the professor (academic) or the leader (independent). */
class Blocker extends Model
{
    public const CATEGORIES = [
        'technical' => 'Technical',
        'academic' => 'Academic',
        'team' => 'Team',
        'resources' => 'Resources',
        'other' => 'Other',
    ];

    public const STATUSES = ['open' => 'Open', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'];

    /** TSK-10 (FR-58): at least this many characters. */
    public const MIN_DESCRIPTION = 20;

    protected $fillable = ['team_id', 'task_id', 'reported_by', 'category', 'description', 'status', 'response', 'responded_by', 'responded_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
