<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'first_name', 'last_name', 'email', 'student_id', 'program', 'department', 'password', 'role', 'project_type', 'status', 'deactivated_at', 'preferences'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    protected $attributes = ['status' => 'active'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * The username people can invite by: the part of the email before the @ (FR-46).
     */
    public function username(): string
    {
        return Str::lower(Str::before((string) $this->email, '@'));
    }

    /**
     * Academic work that must be kept (FR-07, FR-89). Someone with any of it can be deactivated or soft-deleted,
     * never permanently deleted.
     */
    public function hasAcademicRecords(): bool
    {
        $tables = [
            'projects' => ['professor_id', 'owner_id'], 'team_user' => ['user_id'], 'project_user' => ['user_id'], 'course_user' => ['user_id'],
            'course_professor' => ['professor_id'], 'submission_reviews' => ['reviewer_id'], 'submission_versions' => ['submitter_id'],
            'tasks' => ['assignee_id', 'created_by'], 'task_comments' => ['user_id'], 'ta_reviews' => ['ta_id'], 'project_messages' => ['user_id'],
        ];
        foreach ($tables as $table => $columns) {
            if (DB::table($table)->whereAny($columns, '=', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot(['assigned_by', 'assigned_at']);
    }

    public function eligibleCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_professor', 'professor_id', 'course_id')->withTimestamps();
    }

    public function teachingAssignments(): BelongsToMany
    {
        return $this->belongsToMany(CourseOffering::class, 'course_offering_ta', 'ta_id', 'course_offering_id')
            ->withPivot(['assigned_by', 'revoked_at'])->withTimestamps();
    }

    public function teachingProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_ta_permissions', 'ta_id', 'project_id')
            ->withPivot(['permission', 'assigned_by', 'revoked_at'])->withTimestamps();
    }

    public function uploadedImports(): HasMany
    {
        return $this->hasMany(CsvImport::class, 'uploaded_by');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'professor_id');
    }

    /**
     * An independent account with no course and no academic project has nothing to submit, so it gets no Milestones page.
     * The account type alone isn't enough: people the Admin imports start as "independent" until they're on a course.
     */
    public function hasMilestones(): bool
    {
        return $this->project_type !== 'independent'
            || DB::table('course_user')->where('user_id', $this->id)->exists()
            || Project::visibleToStudent($this)->where('type', 'academic')->exists();
    }

    public function announcementDeliveries(): HasMany
    {
        return $this->hasMany(AnnouncementDelivery::class, 'recipient_id');
    }
}
