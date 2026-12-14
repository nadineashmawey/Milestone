<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_id', 'professor_id', 'owner_id', 'type', 'title', 'description', 'goals', 'total_grade', 'team_min', 'team_max',
    'formation_deadline', 'leftover_mode', 'status', 'settings', 'submission_key', 'join_code', 'published_at',
])]
class Project extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'];

    protected $attributes = ['type' => 'academic', 'status' => 'draft', 'leftover_mode' => 'auto'];

    protected function casts(): array
    {
        return [
            'goals' => 'array',
            'settings' => 'array',
            'formation_deadline' => 'date',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function professor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professor_id');
    }

    /** @return HasMany<Milestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position');
    }

    /** @return HasMany<RubricCriterion, $this> */
    public function criteria(): HasMany
    {
        return $this->hasMany(RubricCriterion::class)->orderBy('position');
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<TeamRequest, $this> */
    public function teamRequests(): HasMany
    {
        return $this->hasMany(TeamRequest::class);
    }

    /** @return HasMany<ProjectInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(ProjectInvitation::class);
    }

    /** @return HasMany<JoinRequest, $this> */
    public function joinRequests(): HasMany
    {
        return $this->hasMany(JoinRequest::class);
    }

    public function isIndependent(): bool
    {
        return $this->type === 'independent';
    }

    /**
     * Projects a student belongs to (FR-08): those whose team they're on, independent projects they created, and
     * published academic projects of courses whose roster they're on, so they can form a team (FR-28, FR-35).
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleToStudent(Builder $query, User $student): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereHas('teams.members', fn (Builder $member) => $member->where('user_id', $student->id))
            ->orWhere(fn (Builder $own) => $own->where('type', 'independent')->where('owner_id', $student->id))
            ->orWhere(fn (Builder $course) => $course->where('type', 'academic')->where('status', 'active')
                ->whereIn('course_id', CourseEnrollment::where('user_id', $student->id)->select('course_id'))));
    }

    /**
     * The student who created an independent project. Academic projects have a professor instead.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @param Builder<Project> $query */
    public function scopeOwnedBy(Builder $query, User $professor): void
    {
        $query->where('professor_id', $professor->id);
    }

    /**
     * A student's own independent projects.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeIndependentFor(Builder $query, User $student): void
    {
        $query->where('type', 'independent')->where('owner_id', $student->id);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** The first milestone due after $now, if any. Needs milestones loaded. */
    public function nextMilestone(CarbonInterface $now): ?Milestone
    {
        return $this->milestones->filter(fn (Milestone $milestone) => $milestone->due_at?->greaterThan($now))->sortBy('due_at')->first();
    }

    /**
     * Share of the milestone weight whose deadline has passed. A schedule measure until submissions are stored.
     */
    public function progress(CarbonInterface $now): int
    {
        $total = $this->milestones->sum('weight');

        return $total ? (int) round($this->milestones->filter(fn (Milestone $milestone) => $milestone->due_at?->lessThanOrEqualTo($now))->sum('weight') / $total * 100) : 0;
    }
}
