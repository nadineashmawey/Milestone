<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student who agreed to have their commits counted, under the username they gave. */
class GithubContributor extends Model
{
    protected $fillable = ['github_repository_id', 'user_id', 'username', 'commits', 'last_commit_at'];

    protected function casts(): array
    {
        return ['last_commit_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
