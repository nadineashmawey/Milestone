<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-64–65: reviewer feedback on a submission. Students see TA and professor feedback. */
#[Fillable(['submission_id', 'author_id', 'body', 'created_at'])]
class SubmissionFeedback extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'submission_feedback';

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
