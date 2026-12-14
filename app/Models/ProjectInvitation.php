<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-46–47: an invitation to an independent project, by email or username. Expires after seven days. */
#[Fillable(['project_id', 'invited_by', 'invitee_id', 'identifier', 'status', 'expires_at', 'responded_at'])]
class ProjectInvitation extends Model
{
    public const LIFETIME_DAYS = 7;

    public const STATUSES = ['pending' => 'Pending', 'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired', 'cancelled' => 'Cancelled'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function invitee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitee_id');
    }
}
