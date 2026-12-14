<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-76: an uploaded deliverable, stored as bytes in the database and only ever sent back as a download. */
#[Fillable(['submission_version_id', 'deliverable', 'label', 'original_name', 'mime_type', 'size', 'sha256', 'content'])]
#[Hidden(['content'])]
class SubmissionFile extends Model
{
    /** @return BelongsTo<SubmissionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }
}
