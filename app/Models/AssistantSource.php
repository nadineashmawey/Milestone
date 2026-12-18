<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One document the course assistant may read (FR-105): a course material, a project's instructions, or the Help answers. */
class AssistantSource extends Model
{
    public const STATES = ['pending' => 'Waiting to be read', 'ready' => 'Ready', 'failed' => 'Couldn’t be read'];

    protected $fillable = [
        'kind', 'course_id', 'project_id', 'title', 'file_name', 'mime', 'size', 'content', 'text', 'revision',
        'uploaded_by', 'approved_by', 'approved_at', 'state', 'failure', 'indexed_revision', 'indexed_at',
    ];

    protected $hidden = ['content', 'text'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'indexed_at' => 'datetime'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Documents this student is allowed to see right now: Help answers, the materials of their courses, and the
     * instructions of their own published projects. This is the only permission check, used before the search, after it,
     * and again before an answer is shown (FR-104, FR-113).
     *
     * @param  Builder<AssistantSource>  $query
     */
    public function scopeVisibleTo(Builder $query, User $student): void
    {
        if (strtolower((string) $student->role) !== 'student' || ($student->status ?? 'active') !== 'active') {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->whereNotNull('approved_at')->where(fn (Builder $query) => $query
            ->where('kind', 'faq')
            ->orWhere(fn (Builder $query) => $query->where('kind', 'material')
                ->whereIn('course_id', DB::table('course_user')->where('user_id', $student->id)->where('role', 'student')->select('course_id')))
            ->orWhere(fn (Builder $query) => $query->where('kind', 'instructions')
                ->whereIn('project_id', Project::visibleToStudent($student)->where('type', 'academic')->where('status', '!=', 'draft')->select('projects.id'))));
    }

    /** Read, indexed and unchanged since. @param Builder<AssistantSource> $query */
    public function scopeSearchable(Builder $query): void
    {
        $query->where('state', 'ready')->whereColumn('indexed_revision', 'revision');
    }

    /** Where a reference to this document leads. */
    public function href(): string
    {
        return match ($this->kind) {
            'material' => route('materials.show', $this->id),
            'instructions' => route('student.projects.show', $this->project_id),
            default => route('help'),
        };
    }
}
