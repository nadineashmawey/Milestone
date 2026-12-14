<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A submitted version, or the leader's draft while submitted_at is null (FR-60). */
#[Fillable(['submission_id', 'number', 'submitter_id', 'links', 'submitted_at', 'is_late'])]
class SubmissionVersion extends Model
{
    protected function casts(): array
    {
        return ['links' => 'array', 'submitted_at' => 'datetime', 'is_late' => 'boolean'];
    }

    public function isDraft(): bool
    {
        return $this->submitted_at === null;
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

    /**
     * File details without their contents, which are only read when someone downloads a file.
     *
     * @return HasMany<SubmissionFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SubmissionFile::class)->select(['id', 'submission_version_id', 'deliverable', 'label', 'original_name', 'mime_type', 'size'])->orderBy('id');
    }
}
