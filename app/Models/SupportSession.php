<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A short, logged, read-only look at one project by the Admin (FR-91). */
#[Fillable(['project_id', 'admin_id', 'reason', 'details', 'expires_at', 'ended_at'])]
class SupportSession extends Model
{
    public const REASONS = ['Resolve account issue', 'Investigate reported content', 'Recover retained record', 'Other approved support'];

    public const MINUTES = 30;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return ! $this->ended_at && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
