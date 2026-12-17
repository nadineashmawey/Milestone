<?php

namespace App\Http\Controllers;

use App\Models\ApprovedEmailDomain;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(User::withTrashed()->with('roles')->withCount(['projects', 'eligibleCourses'])->latest()->paginate(100));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'student_id' => ['nullable', 'string', 'max:30', 'unique:users,student_id'],
            'role' => ['required', Rule::in(['Student', 'Professor', 'TA', 'Admin'])],
        ]);
        $this->validateDomain($data['email']);

        $user = DB::transaction(function () use ($request, $data): User {
            [$first, $last] = array_pad(explode(' ', trim($data['name']), 2), 2, '');
            $user = User::create($data + [
                'first_name' => $first,
                'last_name' => $last,
                'password' => Hash::make(Str::password(24)),
                'status' => 'active',
                'project_type' => 'independent',
            ]);
            $role = Role::firstOrCreate(['name' => strtolower($data['role'])], ['label' => $data['role']]);
            $user->roles()->attach($role, ['assigned_by' => $request->user()->id]);
            AuditLog::record($request->user(), 'user.created', $user, ['role' => $data['role']]);

            return $user;
        });

        return response()->json($user->load('roles'), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'student_id' => ['nullable', 'string', 'max:30', Rule::unique('users')->ignore($user)],
            'role' => ['sometimes', 'required', Rule::in(['Student', 'Professor', 'TA', 'Admin'])],
        ]);
        if (isset($data['email'])) {
            $this->validateDomain($data['email']);
        }

        DB::transaction(function () use ($request, $user, $data): void {
            $before = $user->only(['name', 'email', 'student_id', 'role']);
            if (isset($data['name'])) {
                [$data['first_name'], $data['last_name']] = array_pad(explode(' ', trim($data['name']), 2), 2, '');
            }
            $user->update($data);
            if (isset($data['role'])) {
                $role = Role::firstOrCreate(['name' => strtolower($data['role'])], ['label' => $data['role']]);
                $user->roles()->sync([$role->id => ['assigned_by' => $request->user()->id, 'assigned_at' => now()]]);
            }
            AuditLog::record($request->user(), 'user.updated', $user, ['before' => $before, 'after' => $user->fresh()->only(array_keys($before))]);
        });

        return response()->json($user->fresh()->load('roles'));
    }

    public function deactivate(Request $request, User $user): JsonResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot deactivate your own administrator account.');
        $user->update(['status' => 'deactivated', 'deactivated_at' => now()]);
        AuditLog::record($request->user(), 'user.deactivated', $user);

        return response()->json($user);
    }

    public function activate(Request $request, User $user): JsonResponse
    {
        $user->update(['status' => 'active', 'deactivated_at' => null]);
        AuditLog::record($request->user(), 'user.activated', $user);

        return response()->json($user);
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $target = User::withTrashed()->findOrFail($user);
        abort_if($target->is($request->user()), 422, 'You cannot delete your own administrator account.');
        if ($target->trashed()) {
            // ACC-7 and ADM-2: permanent account deletion stays off until DEC-01 is approved. Remove this line to turn it on.
            abort(422, 'Permanent deletion is turned off until the retention policy (DEC-01) is approved. The account stays deleted and its history is kept.');
            abort_if($target->projects()->exists() || $target->eligibleCourses()->exists(), 422, 'Protected academic records prevent permanent deletion.');
            AuditLog::record($request->user(), 'user.permanently_deleted', null, ['user_id' => $target->id, 'email' => $target->email]);
            $target->forceDelete();
        } else {
            $target->delete();
            AuditLog::record($request->user(), 'user.soft_deleted', $target);
        }

        return response()->json(null, 204);
    }

    private function validateDomain(string $email): void
    {
        $domain = strtolower(Str::afterLast($email, '@'));
        $approved = ApprovedEmailDomain::where('domain', $domain)->where('is_active', true)->exists();
        if (! $approved) {
            abort(422, 'The email domain is not approved.');
        }
    }
}
