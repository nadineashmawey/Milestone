<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Submission extends Model
{
    /** Statuses that wait on the professor. */
    public const WAITING = ['Submitted', 'TA reviewed'];

    /** The status each review action gives a submission (FR-62). Drafts and comments don't change it. */
    public const REVIEW_STATUSES = ['reviewed' => 'TA reviewed', 'resubmit' => 'Needs resubmission', 'approve' => 'Approved', 'finalize' => 'Graded'];

    protected $fillable = ['team_id', 'milestone_id', 'status', 'revision', 'grade', 'finalized_at'];

    protected function casts(): array
    {
        return ['finalized_at' => 'datetime', 'grade' => 'decimal:1'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SubmissionVersion::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(SubmissionReview::class);
    }
}
