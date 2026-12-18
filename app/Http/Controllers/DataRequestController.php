<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DataRequest;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** NFR-43: people ask for a correction on their Profile, and the Admin approves or rejects it on Users and roles. */
class DataRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('correction', [
            'field' => ['bail', 'required', 'string', Rule::in(array_keys(DataRequest::FIELDS))],
            'requested_value' => ['bail', 'required', 'string', 'max:190', ...$this->rules(is_string($request->input('field')) ? $request->input('field') : '', $user)],
            'message' => ['nullable', 'string', 'max:500'],
        ], [
            'field.*' => 'Choose which detail is wrong.',
            'requested_value.required' => 'Enter what it should say.',
            'requested_value.max' => 'Use 190 characters or fewer.',
            'message.max' => 'Keep the note to 500 characters or fewer.',
            'requested_value.unique' => 'That value can’t be used. Check it, or ask for help from the Help page.']);

        if (DataRequest::where('user_id', $user->id)->where('field', $data['field'])->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['field' => 'You already have an open request for this detail.'])->errorBag('correction');
        }
        $correction = DataRequest::create($data + ['user_id' => $user->id, 'current_value' => $user->{$data['field']}]);
        AuditLog::record($user, 'account.correction_requested', $correction, ['field' => $data['field']]);

        return redirect()->to(route('profile.edit').'#pf-data-title')->with('success', 'Your request was sent to the Admin.');
    }

    public function index(): JsonResponse
    {
        return response()->json(DataRequest::with('user:id,name,email,role,deleted_at')->latest()->limit(200)->get()->map(fn (DataRequest $item) => [
            'id' => $item->id, 'name' => $item->user?->name, 'email' => $item->user?->email, 'role' => $item->user?->role,
            'field' => DataRequest::FIELDS[$item->field] ?? $item->field, 'current' => $item->current_value ?? 'Empty',
            'requested' => $item->requested_value, 'message' => $item->message, 'status' => $item->status,
            'submitted' => $item->created_at->display('M j, Y'),
        ]));
    }

    public function decide(Request $request, DataRequest $correction): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        abort_unless($correction->status === 'open', 422, 'This request was already answered.');
        $user = $correction->user;

        DB::transaction(function () use ($request, $correction, $data, $user): void {
            if ($data['decision'] === 'approved') {
                validator(['value' => $correction->requested_value], ['value' => $this->rules($correction->field, $user)],
                    ['value.*' => 'This value can no longer be used: it is not valid or another account has it.'])->validate();
                $changes = [$correction->field => $correction->requested_value];
                if ($correction->field === 'name') {
                    [$changes['first_name'], $changes['last_name']] = array_pad(explode(' ', trim($correction->requested_value), 2), 2, '');
                }
                $user->update($changes);
            }
            $correction->update(['status' => $data['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            AuditLog::record($request->user(), 'account.correction_'.$data['decision'], $user, [
                'field' => $correction->field, 'before' => $correction->current_value, 'after' => $data['decision'] === 'approved' ? $correction->requested_value : $correction->current_value,
            ]);
        });
        $user->notify(new AcademicUpdate(
            'Your request to correct your '.strtolower(DataRequest::FIELDS[$correction->field]).' was '.$data['decision'].'.', route('profile.edit'), 'announcements'));

        return response()->json(['status' => $correction->status]);
    }

    /** @return list<mixed> */
    private function rules(string $field, User $user): array
    {
        return match ($field) {
            'email' => ['email', 'max:190', Rule::unique('users', 'email')->ignore($user->id), function ($attribute, $value, $fail): void {
                if (! \App\Models\ApprovedEmailDomain::where('domain', strtolower((string) str($value)->afterLast('@')))->where('is_active', true)->exists()) {
                    $fail('Use an approved university email address.');
                }
            }],
            'student_id' => ['string', 'max:30', Rule::unique('users', 'student_id')->ignore($user->id)],
            default => ['string', 'min:2', 'max:120'],
        };
    }
}
