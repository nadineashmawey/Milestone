<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['project_id', 'name', 'leader_assigned_by'])]
class Team extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Current members, the leader first.
     *
     * @return HasMany<TeamMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(TeamMember::class)->where('status', 'active')->orderByDesc('is_leader')->orderBy('joined_at')->orderBy('id');
    }

    /** @return HasOne<TeamMember, $this> */
    public function leader(): HasOne
    {
        return $this->hasOne(TeamMember::class)->where('status', 'active')->where('is_leader', true);
    }

    /** @return BelongsTo<User, $this> */
    public function leaderAssignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_assigned_by');
    }

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
