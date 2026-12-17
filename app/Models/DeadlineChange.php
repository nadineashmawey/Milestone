<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeadlineChange extends Model
{
    protected $fillable = ['team_deadline_id', 'actor_id', 'original_due_at', 'previous_due_at', 'new_due_at', 'reason', 'email_reference'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['original_due_at' => 'datetime', 'previous_due_at' => 'datetime', 'new_due_at' => 'datetime'];
    }

    public function deadline(): BelongsTo
    {
        return $this->belongsTo(TeamDeadline::class, 'team_deadline_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
