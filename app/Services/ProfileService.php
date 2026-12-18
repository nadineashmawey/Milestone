<?php

namespace App\Services;

use App\Models\Course;
use App\Models\DataRequest;
use App\Models\User;
use App\Support\DashboardRoute;
use App\Support\Navigation;
use App\Support\ZinaDemoData;
use Illuminate\Support\Facades\DB;

/**
 * The shared Profile page (FR-10, UR-13): one design for every role. Users edit their name, display options and
 * notification channels; email, student ID and role are read-only.
 */
final class ProfileService
{
    public const ROLE_LABELS = ['student' => 'Student', 'professor' => 'Professor', 'ta' => 'Teaching assistant', 'admin' => 'Admin'];

    public function __construct(private ZinaDemoData $demo)
    {
    }

    /**
     * Defaults before anything is saved: in-app on for everything, email for deadlines and feedback.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'date_format' => 'M j, Y',
            'time_format' => '12h',
            'week_start' => 'saturday',
            'text_size' => '100',
            'high_contrast' => false,
            'reduce_motion' => false,
            'notifications' => collect(ZinaDemoData::NOTIFICATION_CATEGORIES)->map(fn ($label, $key) => [
                'in_app' => true,
                'email' => in_array($key, ['deadlines', 'feedback'], true),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, bool $newAccount = false): array
    {
        $role = Navigation::normalise((string) $user->role);
        $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [];
        $first = $user->first_name ?: ($parts[0] ?? '');
        $last = $user->last_name ?: ($parts[1] ?? '');
        $saved = $newAccount ? [] : ($user->preferences ?? []);
        $values = array_replace_recursive(['first_name' => $first, 'last_name' => $last, ...self::defaults()], array_intersect_key($saved, self::defaults()));
        $independent = $user->project_type === 'independent';

        return [
            'role' => $role,
            'role_label' => self::ROLE_LABELS[$role],
            'person' => ['id' => (string) $user->id, 'name' => $user->name, 'first' => $first, 'last' => $last, 'email' => $user->email, 'role' => $role, 'avatar' => $user->id % 5],
            'display_name' => trim($values['first_name'].' '.$values['last_name']),
            'values' => $values,
            'saved_at' => $saved['saved_at'] ?? null,
            'locked' => array_values(array_filter([
                ['label' => $independent ? 'Email' : 'University email', 'value' => $user->email],
                $role === 'student' && $user->student_id ? ['label' => 'Student ID', 'value' => $user->student_id] : null,
                ['label' => 'Role', 'value' => self::ROLE_LABELS[$role]],
            ])),
            'details' => $this->details($user, $role, $newAccount),
            'dashboard_href' => DashboardRoute::url($user),
            'tour_href' => DashboardRoute::url($user).'?tour=1',
            'corrections' => DataRequest::where('user_id', $user->id)->latest()->limit(5)->get(),
            'stored' => $this->stored($user, $role),
        ];
    }

    /**
     * What Milestone keeps about the person besides the fields above (NFR-43), so they can check it.
     *
     * @return list<array{label: string, value: string}>
     */
    private function stored(User $user, string $role): array
    {
        $count = fn (string $table, string $column) => DB::table($table)->where($column, $user->id)->count();
        $rows = [['label' => 'Account created', 'value' => $user->created_at?->display('F j, Y') ?? 'Unknown']];
        if ($role === 'student') {
            $rows[] = ['label' => 'Teams', 'value' => (string) $count('team_user', 'user_id')];
            $rows[] = ['label' => 'Tasks assigned to you', 'value' => (string) $count('tasks', 'assignee_id')];
            $rows[] = ['label' => 'Work you submitted', 'value' => (string) $count('submission_versions', 'submitter_id')];
        }
        $rows[] = ['label' => 'Files you uploaded', 'value' => (string) $count('attachments', 'uploader_id')];
        $rows[] = ['label' => 'Comments and messages', 'value' => (string) ($count('task_comments', 'user_id') + $count('project_messages', 'user_id'))];

        return $rows;
    }

    /**
     * Role-appropriate account details, read-only.
     *
     * @return list<array<string, mixed>>
     */
    private function details(User $user, string $role, bool $newAccount): array
    {
        return match ($role) {
            'professor' => [
                ['label' => 'Department', 'value' => $user->department ?: 'Not set yet'],
                ...$this->courseList('Courses', Course::forProfessor($user)->orderBy('code')->get()),
            ],
            'ta' => [
                ...($this->courseList('Assigned courses', $this->courses($user, 'ta')) ?: [['label' => 'Assigned courses', 'value' => 'Your professors assign you to courses']]),
            ],
            'admin' => [
                ['label' => 'Two-factor authentication', 'value' => $user->two_factor_confirmed_at ? 'On' : 'Off', 'tone' => $user->two_factor_confirmed_at ? 'success' : 'warning', 'link' => ['label' => 'Manage in Security', 'href' => route('admin.security')]],
            ],
            default => [
                ['label' => 'Program', 'value' => ! $newAccount && $user->program ? $user->program : 'Not set yet'],
                ...$this->courseList('Courses', $newAccount ? collect() : $this->courses($user, 'student')),
            ],
        };
    }

    /**
     * The courses a person is on, as a student or a TA.
     *
     * @return \Illuminate\Support\Collection<int, Course>
     */
    private function courses(User $user, string $role)
    {
        return Course::whereHas('members', fn ($member) => $member->where('users.id', $user->id)->where('course_user.role', $role))->orderBy('code')->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Course>  $courses
     * @return list<array<string, mixed>>
     */
    private function courseList(string $label, $courses): array
    {
        return $courses->isEmpty() ? [] : [['label' => $label, 'list' => $courses->map->label()->all()]];
    }

    /**
     * Save the permitted fields. Email, student ID and role are never accepted here.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(User $user, array $values): void
    {
        $user->forceFill([
            'first_name' => $values['first_name'],
            'last_name' => $values['last_name'],
            'name' => trim($values['first_name'].' '.$values['last_name']),
            'preferences' => [
                ...($user->preferences ?? []),
                'date_format' => $values['date_format'],
                'time_format' => $values['time_format'],
                'week_start' => $values['week_start'],
                'text_size' => $values['text_size'],
                'high_contrast' => $values['high_contrast'],
                'reduce_motion' => $values['reduce_motion'],
                'notifications' => $values['notifications'],
                'saved_at' => $this->demo->now()->format('g:i A'),
            ],
        ])->save();
    }
}
