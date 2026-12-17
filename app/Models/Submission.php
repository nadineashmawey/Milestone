<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['team_id', 'milestone_id', 'status', 'revision'])]
class Submission extends Model
{
    public const STATUSES = [
        'submitted' => 'Submitted',
        'ta_reviewed' => 'TA reviewed',
        'needs_resubmission' => 'Needs resubmission',
        'approved' => 'Approved',
        'graded' => 'Graded',
    ];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    protected function casts(): array
    {
        return ['grade' => 'decimal:1', 'finalized_at' => 'datetime'];
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return HasMany<SubmissionVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SubmissionVersion::class)->orderByDesc('number');
    }

    /** @return HasOne<SubmissionVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(SubmissionVersion::class)->latestOfMany('number');
    }

    /** @return HasMany<SubmissionReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(SubmissionReview::class)->latest();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }
}