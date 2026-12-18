<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The repository a team connected, and how its last read went (FR-101). */
class GithubRepository extends Model
{
    protected $fillable = ['team_id', 'linked_by', 'name', 'branch', 'installation_id', 'private', 'synced_at', 'failed_at', 'failure'];

    protected function casts(): array
    {
        return ['private' => 'boolean', 'synced_at' => 'datetime', 'failed_at' => 'datetime'];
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

    public function url(): string
    {
        return 'https://github.com/'.$this->name;
    }

    public function branchLabel(): string
    {
        return ($this->private ? 'Private · ' : '').($this->branch ? 'Branch '.$this->branch : 'Main branch');
    }

    public function readLabel(): string
    {
        return $this->synced_at ? 'Updated '.$this->synced_at->diffForHumans() : 'Not read yet';
    }

    public function staleTitle(): string
    {
        return $this->synced_at ? 'These numbers may be old' : 'GitHub couldn’t be read';
    }

    /** The last attempt failed, so the numbers shown are from before it. */
    public function isStale(): bool
    {
        return $this->failed_at !== null;
    }
}
