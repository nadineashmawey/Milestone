<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the team leader uploaded but hasn't confirmed yet: one per team and milestone (FR-60). */
#[Fillable(['team_id', 'milestone_id', 'submitter_id', 'links'])]
class SubmissionDraft extends Model
{
    protected function casts(): array
    {
        return ['links' => 'array'];
    }

    /**
     * File details without their contents, which are only read when the draft is submitted.
     *
     * @return HasMany<SubmissionDraftFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SubmissionDraftFile::class)->select(['id', 'submission_draft_id', 'label', 'name', 'mime', 'size'])->orderBy('id');
    }
}
