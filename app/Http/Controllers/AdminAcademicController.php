<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\ProjectTaPermission;
use App\Models\Semester;
use App\Models\User;
use App\Services\CourseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminAcademicController extends Controller
{
    private const LIST = 'admin.academic';

    public function index(): JsonResponse
    {
        // NFR-07: kept for a minute and cleared by every change made here.
        return response()->json(Cache::remember(self::LIST, 60, fn () => [
            'semesters' => Semester::with(['offerings.course' => fn ($query) => $query->withCount('projects'), 'offerings.professors', 'offerings.teachingAssistants'])->latest('starts_on')->get()->toArray(),
            'courses' => Course::with('eligibleProfessors')->orderBy('code')->get()->toArray(),
        ]));
    }

    public function storeSemester(Request $request): JsonResponse
    {
        $data = $request->validate($this->semesterRules());
        $semester = DB::transaction(function () use ($request, $data): Semester {
            $this->enforceSingleActive($data['status']);
            $semester = Semester::create($data);
            AuditLog::record($request->user(), 'semester.created', $semester, $data);

            return $semester;
        });
        Cache::forget(self::LIST);

        return response()->json($semester, 201);
    }

    public function updateSemester(Request $request, Semester $semester): JsonResponse
    {
        $data = $request->validate($this->semesterRules($semester));
        DB::transaction(function () use ($request, $semester, $data): void {
            $this->enforceSingleActive($data['status'], $semester);
            $before = $semester->toArray();
            $semester->update($data);
            AuditLog::record($request->user(), 'semester.updated', $semester, ['before' => $before, 'after' => $semester->fresh()->toArray()]);
        });
        Cache::forget(self::LIST);

        return response()->json($semester->fresh());
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z]{2,4}\s\d{3}$/', 'unique:courses,code'],
            'name' => ['required', 'string', 'max:120'],
            'default_capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'project_allowance' => ['required', 'integer', 'between:0,3'],
            'professor_ids' => ['required', 'array', 'min:1', 'max:3'],
            'professor_ids.*' => ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['professor']))],
        ]);
        $course = DB::transaction(function () use ($request, $data): Course {
            $professorIds = array_values(array_unique($data['professor_ids']));
            abort_if(count($professorIds) > 3, 422, 'A course can have no more than three eligible professors.');
            $course = Course::create([
                'code' => $data['code'], 'name' => $data['name'], 'default_capacity' => $data['default_capacity'],
                'project_allowance' => $data['project_allowance'], 'is_active' => true,
            ]);
            $course->eligibleProfessors()->sync($professorIds);
            app(CourseAccess::class)->setProfessors($course, $professorIds);
            AuditLog::record($request->user(), 'course.created', $course, ['professor_ids' => $professorIds]);

            return $course;
        });
        Cache::forget(self::LIST);

        return response()->json($course->load('eligibleProfessors'), 201);
    }

    public function updateCourse(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'default_capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'project_allowance' => ['required', 'integer', 'between:0,3'],
            'professor_ids' => ['required', 'array', 'min:1', 'max:3'],
            'professor_ids.*' => ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['professor']))],
            'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $course, $data): void {
            $professors = array_values(array_unique($data['professor_ids']));
            abort_if(count($professors) > 3, 422, 'A course can have no more than three eligible professors.');
            $course->update(collect($data)->except('professor_ids')->all());
            $course->eligibleProfessors()->sync($professors);
            app(CourseAccess::class)->setProfessors($course, $professors);
            AuditLog::record($request->user(), 'course.updated', $course, ['professor_ids' => $professors]);
        });
        Cache::forget(self::LIST);

        return response()->json($course->fresh()->load('eligibleProfessors'));
    }

    public function assignCourse(Request $request, Semester $semester): JsonResponse
    {
        $data = $request->validate([
            'course_id' => ['required', 'exists:courses,id'],
            'professor_ids' => ['nullable', 'array', 'max:3'],
            'professor_ids.*' => ['integer', 'exists:users,id'],
            'ta_ids' => ['nullable', 'array'],
            'ta_ids.*' => ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['ta']))],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $offering = DB::transaction(function () use ($request, $semester, $data): CourseOffering {
            $course = Course::with('eligibleProfessors')->findOrFail($data['course_id']);
            $offering = CourseOffering::create([
                'course_id' => $course->id, 'semester_id' => $semester->id,
                'capacity' => $data['capacity'] ?? $course->default_capacity,
                'project_allowance' => $course->project_allowance,
            ]);
            $professors = $data['professor_ids'] ?? $course->eligibleProfessors->modelKeys();
            abort_if(count($professors) < 1 || count($professors) > 3, 422, 'Choose between one and three professors.');
            abort_if(array_diff($professors, $course->eligibleProfessors->modelKeys()) !== [], 422, 'Every assigned professor must be eligible for this course.');
            $offering->professors()->sync($professors);
            $taSync = collect($data['ta_ids'] ?? [])->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id]])->all();
            $offering->teachingAssistants()->sync($taSync);
            app(CourseAccess::class)->add($course, array_keys($taSync), 'ta');
            AuditLog::record($request->user(), 'course.assigned', $offering, ['semester' => $semester->name]);

            return $offering;
        });
        Cache::forget(self::LIST);

        return response()->json($offering->load(['course', 'semester', 'professors', 'teachingAssistants']), 201);
    }

    public function removeTa(Request $request, CourseOffering $offering, User $ta): JsonResponse
    {
        abort_unless($offering->teachingAssistants()->where('users.id', $ta->id)->exists(), 404);
        DB::transaction(function () use ($request, $offering, $ta): void {
            $offering->teachingAssistants()->updateExistingPivot($ta->id, ['revoked_at' => now()]);
            app(CourseAccess::class)->removeTa($offering->course, $ta);
            $projectIds = $offering->course->projects()->pluck('id');
            ProjectTaPermission::whereIn('project_id', $projectIds)->where('ta_id', $ta->id)->update(['revoked_at' => now()]);
            AuditLog::record($request->user(), 'course.ta_removed', $offering, [
                'ta_id' => $ta->id, 'reason' => 'Course removal revoked related project access',
            ]);
        });
        Cache::forget(self::LIST);

        return response()->json(['revoked' => true]);
    }

    private function semesterRules(?Semester $semester = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('semesters')->ignore($semester)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'status' => ['required', Rule::in(['upcoming', 'active', 'completed', 'archived'])],
        ];
    }

    private function enforceSingleActive(string $status, ?Semester $except = null): void
    {
        if ($status !== 'active') {
            return;
        }
        $query = Semester::where('status', 'active')->lockForUpdate();
        if ($except) {
            $query->whereKeyNot($except->id);
        }
        abort_if($query->exists(), 422, 'Only one semester can be active at a time.');
    }
}
