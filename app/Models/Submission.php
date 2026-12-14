<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One team's work on one milestone (FR-59–62). Every version is kept. */
#[Fillable(['team_id', 'milestone_id', 'status'])]
class Submission extends Model
{
    /** FR-62 statuses, in order. */
    public const STATUSES = [
        'not_started' => 'Not started',
        'submitted' => 'Submitted',
        'ta_reviewed' => 'TA reviewed',
        'needs_resubmission' => 'Needs resubmission',
        'approved' => 'Approved',
        'graded' => 'Graded',
    ];

    /** Statuses that wait on a reviewer. */
    public const WAITING = ['submitted', 'ta_reviewed'];

    protected $attributes = ['status' => 'not_started'];

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /**
     * Submitted versions, newest first.
     *
     * @return HasMany<SubmissionVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SubmissionVersion::class)->whereNotNull('submitted_at')->orderByDesc('number');
    }

    /** @return HasOne<SubmissionVersion, $this> */
    public function draft(): HasOne
    {
        return $this->hasOne(SubmissionVersion::class)->whereNull('submitted_at');
    }

    /** @return HasMany<SubmissionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SubmissionEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<SubmissionFeedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(SubmissionFeedback::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasOne<Grade, $this> */
    public function grade(): HasOne
    {
        return $this->hasOne(Grade::class);
    }
}
