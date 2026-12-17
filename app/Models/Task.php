<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    public const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];

    /** TSK-5: the four fixed columns. Changes requested, Blocked and Overdue are flags, not columns. */
    public const STATUSES = ['to_do' => 'To do', 'in_progress' => 'In progress', 'in_review' => 'In review', 'done' => 'Done'];

    protected $fillable = [
        'team_id', 'assignee_id', 'title', 'description', 'status', 'priority', 'due_at', 'blocked', 'blocked_reason',
        'created_by', 'official', 'parent_id', 'changes_requested', 'overdue_notified_at', 'completed_at',
    ];

    protected $attributes = ['priority' => 'medium', 'status' => 'to_do'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime', 'blocked' => 'boolean', 'official' => 'boolean', 'changes_requested' => 'boolean',
            'overdue_notified_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TaskStatusChange::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function blockers(): HasMany
    {
        return $this->hasMany(Blocker::class);
    }

    /** TSK-8: past its due date and not done. Shown as a flag; there is never a penalty. */
    public function isOverdue(?\DateTimeInterface $now = null): bool
    {
        return $this->status !== 'done' && $this->due_at !== null && $this->due_at->lessThan($now ?? now());
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
