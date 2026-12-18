<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student who agreed to have their commits counted, under the username they typed or confirmed on GitHub. */
class GithubContributor extends Model
{
    protected $fillable = ['github_repository_id', 'user_id', 'username', 'confirmed_at', 'commits', 'last_commit_at'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'last_commit_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The commits themselves; the "commits" column is how many there are.
     *
     * @return HasMany<GithubCommit, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(GithubCommit::class);
    }

    public function countLabel(): string
    {
        return $this->commits === null ? 'waiting for GitHub' : $this->commits.' '.str('commit')->plural($this->commits);
    }
}
