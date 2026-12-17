<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'reporter_id', 'title', 'description', 'priority', 'status'])]
class TaIssue extends Model
{
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reporter_id'); }
    public function comments(): HasMany { return $this->hasMany(TaIssueComment::class, 'issue_id')->orderBy('created_at'); }
}
