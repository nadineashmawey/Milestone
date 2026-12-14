<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_id', 'user_id', 'is_leader', 'status', 'joined_at', 'left_at'])]
class TeamMember extends Model
{
    protected $attributes = ['status' => 'active', 'is_leader' => false];

    protected function casts(): array
    {
        return ['is_leader' => 'boolean', 'joined_at' => 'datetime', 'left_at' => 'datetime'];
    }

    /** @param Builder<TeamMember> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
