<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['professor_id', 'code', 'name', 'semester', 'starts_on', 'ends_on', 'schedule', 'tone'])]
class Course extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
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
}
