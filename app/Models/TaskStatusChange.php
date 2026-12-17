<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** TSK-7: one status change of a task, with who made it and when. Never edited. */
class TaskStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'user_id', 'from', 'to', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
