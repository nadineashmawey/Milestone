<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The public repository a team connected, and how its last read went (FR-101). */
class GithubRepository extends Model
{
    protected $fillable = ['team_id', 'linked_by', 'name', 'synced_at', 'failed_at', 'failure'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime', 'failed_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<GithubContributor, $this> */
    public function contributors(): HasMany
    {
        return $this->hasMany(GithubContributor::class);
    }

    /** The last attempt failed, so the numbers shown are from before it. */
    public function isStale(): bool
    {
        return $this->failed_at !== null;
    }
}
