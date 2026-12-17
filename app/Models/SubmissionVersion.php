<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['submission_id', 'number', 'submitter_id', 'submitted_at', 'links'])]
class SubmissionVersion extends Model
{
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'links' => 'array'];
    }

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_id');
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return HasMany<SubmissionReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(SubmissionReview::class)->latest();
    }
}