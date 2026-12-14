<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-67: a team grade with rubric scores. Students only see it once it's released. */
#[Fillable(['submission_id', 'score', 'out_of', 'rubric', 'released_by', 'released_at', 'finalized'])]
class Grade extends Model
{
    protected function casts(): array
    {
        return ['score' => 'decimal:1', 'rubric' => 'array', 'released_at' => 'datetime', 'finalized' => 'boolean'];
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
