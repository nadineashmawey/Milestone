<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One commit by a student who opted in (FR-101). */
class GithubCommit extends Model
{
    public $timestamps = false;

    protected $fillable = ['github_contributor_id', 'sha', 'message', 'committed_at'];

    protected function casts(): array
    {
        return ['committed_at' => 'datetime'];
    }

    /** @return BelongsTo<GithubContributor, $this> */
    public function contributor(): BelongsTo
    {
        return $this->belongsTo(GithubContributor::class, 'github_contributor_id');
    }
}
