<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['course_id', 'semester_id', 'capacity', 'enrollment_count', 'project_allowance', 'status'])]
class CourseOffering extends Model
{
    use HasFactory;

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function professors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_offering_professor', 'course_offering_id', 'professor_id')->withTimestamps();
    }

    public function teachingAssistants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_offering_ta', 'course_offering_id', 'ta_id')
            ->withPivot(['assigned_by', 'revoked_at'])->withTimestamps();
    }
}
