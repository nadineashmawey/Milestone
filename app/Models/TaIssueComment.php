<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ta_issue_id', 'user_id', 'body'])]
class TaIssueComment extends Model
{
    public function issue(): BelongsTo
    {
        return $this->belongsTo(TaIssue::class, 'ta_issue_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
