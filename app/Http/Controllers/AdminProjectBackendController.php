<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectOwnershipTransfer;
use App\Models\ProjectTaPermission;
use App\Models\TaInvitation;
use App\Models\User;
use App\Services\CourseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminProjectBackendController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Project::withTrashed()->with(['course', 'professor', 'owner', 'teachingAssistants'])->latest()->paginate(25));
    }

    public function transfer(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'professor_id' => ['required', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['professor']))],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        abort_if((int) $data['professor_id'] === $project->professor_id, 422, 'Choose a different professor.');
        DB::transaction(function () use ($request, $project, $data): void {
            ProjectOwnershipTransfer::create([
                'project_id' => $project->id, 'from_professor_id' => $project->professor_id,
                'to_professor_id' => $data['professor_id'], 'transferred_by' => $request->user()->id, 'reason' => $data['reason'],
            ]);
            $project->update(['professor_id' => $data['professor_id']]);
            AuditLog::record($request->user(), 'project.transferred', $project, $data);
        });

        return response()->json($project->fresh('professor'));
    }

    public function complete(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['confirmed' => ['accepted']]);
        abort_unless(in_array($project->status, ['active'], true), 422, 'Only an active project can be completed.');
        $project->update(['status' => 'completed', 'completed_at' => now(), 'retention_until' => now()->addYear()]);
        AuditLog::record($request->user(), 'project.completed', $project, $data);

        return response()->json($project);
    }

    public function archive(Request $request, Project $project): JsonResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        abort_if($project->status === 'draft', 422, 'Draft projects should be deleted instead of archived.');
        $project->update(['status' => 'archived', 'archived_at' => now()]);
        AuditLog::record($request->user(), 'project.archived', $project);

        return response()->json($project);
    }

    public function restore(Request $request, int $project): JsonResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        $record = Project::withTrashed()->findOrFail($project);
        if ($record->trashed()) {
            $record->restore();
        }
        $record->update(['status' => $record->completed_at ? 'completed' : 'active', 'archived_at' => null]);
        AuditLog::record($request->user(), 'project.restored', $record);

        return response()->json($record);
    }

    public function destroy(Request $request, int $project): JsonResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        $record = Project::withTrashed()->findOrFail($project);
        abort_unless($record->canBePermanentlyDeleted(), 422, 'Only a never-started draft without academic records can be deleted.');
        if ($record->trashed()) {
            AuditLog::record($request->user(), 'project.permanently_deleted', null, ['project_id' => $record->id, 'title' => $record->title]);
            $record->forceDelete();
        } else {
            $record->delete();
            AuditLog::record($request->user(), 'project.soft_deleted', $record);
        }

        return response()->json(null, 204);
    }

    public function assignTa(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'ta_id' => ['required', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['ta']))],
            'permission' => ['required', Rule::in(['comment_only', 'full_review'])],
        ]);
        // PROF-5: at most two TAs a project.
        abort_if(ProjectTaPermission::where('project_id', $project->id)->whereNull('revoked_at')->where('ta_id', '!=', $data['ta_id'])->count() >= 2,
            422, 'This project already has two TAs. Remove one first.');
        $permission = ProjectTaPermission::updateOrCreate(
            ['project_id' => $project->id, 'ta_id' => $data['ta_id']],
            ['permission' => $data['permission'], 'assigned_by' => $request->user()->id, 'revoked_at' => null],
        );
        app(CourseAccess::class)->grantProjectTa($project, (int) $data['ta_id'], $data['permission']);
        AuditLog::record($request->user(), 'project.ta_permission_updated', $project, $data);

        return response()->json($permission, 201);
    }

    public function inviteTa(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'ta_id' => ['required', Rule::exists('users', 'id')->where(fn ($query) => $query->whereRaw('LOWER(role) = ?', ['ta']))],
            'permission' => ['required', Rule::in(['comment_only', 'full_review'])],
        ]);
        $invitation = TaInvitation::updateOrCreate(
            ['project_id' => $project->id, 'ta_id' => $data['ta_id']],
            ['invited_by' => $request->user()->id, 'permission' => $data['permission'], 'status' => 'pending', 'responded_at' => null],
        );
        AuditLog::record($request->user(), 'project.ta_invited', $project, $data);

        return response()->json($invitation, 201);
    }

    public function revokeTa(Request $request, Project $project, User $ta): JsonResponse
    {
        $permission = ProjectTaPermission::where('project_id', $project->id)->where('ta_id', $ta->id)->firstOrFail();
        $permission->update(['revoked_at' => now()]);
        app(CourseAccess::class)->revokeProjectTa($project, $ta->id);
        TaInvitation::where('project_id', $project->id)->where('ta_id', $ta->id)
            ->update(['status' => 'revoked', 'responded_at' => now()]);
        AuditLog::record($request->user(), 'project.ta_access_revoked', $project, ['ta_id' => $ta->id]);

        return response()->json($permission);
    }
}
