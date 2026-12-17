<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['issue_id', 'author_id', 'body'])]
class TaIssueComment extends Model
{
    public function issue(): BelongsTo { return $this->belongsTo(TaIssue::class, 'issue_id'); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'author_id'); }
}
