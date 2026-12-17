<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionReview extends Model
{
    protected $fillable = ['submission_id', 'submission_version_id', 'reviewer_id', 'action', 'feedback', 'scores', 'adjustments', 'grade'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['scores' => 'array', 'adjustments' => 'array', 'grade' => 'decimal:1'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }
}
