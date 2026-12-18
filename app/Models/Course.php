<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['professor_id', 'code', 'name', 'semester', 'starts_on', 'ends_on', 'schedule', 'tone', 'default_capacity', 'project_allowance', 'is_active'])]
class Course extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    /** "CS 490 · Software Engineering", as the wizard and the pages show it. */
    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    /** @return BelongsTo<User, $this> */
    public function professor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professor_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function taAssignments(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_user')
            ->withPivot('role')
            ->wherePivot('role', 'ta')
            ->withTimestamps();
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    public function scopeForProfessor(Builder $query, User $professor): void
    {
        $query->where(fn ($q) => $q->where('professor_id', $professor->id)
            ->orWhereHas('members', fn ($q) => $q->where('users.id', $professor->id)->where('course_user.role', 'professor')));
    }

    public function eligibleProfessors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_professor', 'course_id', 'professor_id')->withTimestamps();
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(CourseOffering::class);
    }

    /** Semester dates come from offerings for catalog courses. Older courses retain their own dates. */
    public function semesterPeriods(): Collection
    {
        $semesters = $this->offerings->map->semester->filter();

        if ($semesters->isNotEmpty()) {
            return $semesters->map(fn (Semester $semester) => [
                'name' => $semester->name, 'start' => $semester->starts_on, 'end' => $semester->ends_on,
            ])->values();
        }

        return collect($this->semester && $this->starts_on && $this->ends_on
            ? [['name' => $this->semester, 'start' => $this->starts_on, 'end' => $this->ends_on]] : []);
    }
}
