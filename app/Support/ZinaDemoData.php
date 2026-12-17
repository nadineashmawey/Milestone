<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * Shared helpers for Zina's pages and the navbar: the clock every page measures dates from, the dev-only page
 * states, countdown labels, initials, and the sample people the navbar shows when nobody is signed in.
 *
 * The pages' data lives in the database now; see App\Services (StudentDashboard, MilestoneSubmissions,
 * TeamService, ProfessorDashboard, ProfileService). The session only keeps the dev role switcher's choice.
 */
final class ZinaDemoData
{
    public const SESSION_KEY = 'zina_demo';

    /** Page states a grader can preview with ?state=… (local and testing environments only). */
    public const STATES = ['populated', 'empty', 'loading', 'error'];

    public const ROLES = ['student', 'professor', 'ta', 'admin'];

    public function __construct(private Session $session)
    {
    }

    /**
     * The clock every countdown and "due in" label is measured from, so the pages agree. With demo accounts on it's
     * fixed at config('demo.clock'), when the seeded deadlines are still ahead; otherwise it's the real time.
     */
    public function now(): CarbonImmutable
    {
        $clock = config('demo.enabled') ? config('demo.clock') : null;

        return $clock ? CarbonImmutable::parse($clock) : CarbonImmutable::now();
    }

    public function statesEnabled(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    /**
     * The page state to render: "populated" unless a dev-only ?state= override is present.
     */
    public function state(Request $request): string
    {
        $state = $request->query('state');

        return $this->statesEnabled() && in_array($state, self::STATES, true) ? $state : 'populated';
    }

    /**
     * The dev-only role switcher's choice, used when nobody is signed in.
     *
     * @return array{role: string}
     */
    public function context(): array
    {
        return [
            'role' => $this->get('context.role', 'student'),
        ];
    }

    /**
     * @param  array{viewer?: string, phase?: string, role?: string}  $changes
     */
    public function updateContext(array $changes): void
    {
        foreach ($changes as $key => $value) {
            $this->put('context.'.$key, $value);
        }
    }

    /**
     * The student the navbar shows: the signed-in account, or with nobody signed in the sample student, who is
     * the demo student account (config/demo.php). Never queries the database, so the navbar works anywhere.
     *
     * @return array<string, mixed>
     */
    public function viewer(): array
    {
        $user = auth()->user();

        return $user ? app(\App\Services\StudentProjects::class)->person($user) : $this->person('aya');
    }

    /**
     * The signed-in user when it's a real account. Null for visitors and the demo accounts
     * (config/demo.php), which keep seeing the sample people so the team can test every state.
     */
    public function ownAccount(): ?\App\Models\User
    {
        $user = auth()->user();
        $demoEmails = array_map('strtolower', array_column(config('demo.accounts', []), 'email'));

        return $user && ! in_array(strtolower($user->email), $demoEmails, true) ? $user : null;
    }

    /** Independent accounts (non-MIU email) only take part in independent projects. */
    public function isIndependent(): bool
    {
        return auth()->user()?->project_type === 'independent';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function people(): array
    {
        return [
            'aya' => ['id' => 'aya', 'name' => 'Aya Hassan', 'first' => 'Aya', 'last' => 'Hassan', 'email' => 'aya.hassan@university.edu', 'role' => 'student', 'avatar' => 0],
            'malek' => ['id' => 'malek', 'name' => 'Malek Mansour', 'first' => 'Malek', 'last' => 'Mansour', 'email' => 'malek.mansour@university.edu', 'role' => 'student', 'avatar' => 1],
            'nour' => ['id' => 'nour', 'name' => 'Nour Saleh', 'first' => 'Nour', 'last' => 'Saleh', 'email' => 'nour.saleh@university.edu', 'role' => 'student', 'avatar' => 2],
            'omar' => ['id' => 'omar', 'name' => 'Omar Khaled', 'first' => 'Omar', 'last' => 'Khaled', 'email' => 'omar.khaled@university.edu', 'role' => 'student', 'avatar' => 3],
            'salma' => ['id' => 'salma', 'name' => 'Salma Nabil', 'first' => 'Salma', 'last' => 'Nabil', 'email' => 'salma.nabil@university.edu', 'role' => 'student', 'avatar' => 4],
            'lee' => ['id' => 'lee', 'name' => 'Professor Lee', 'first' => 'Daniel', 'last' => 'Lee', 'email' => 'lee@university.edu', 'role' => 'professor', 'avatar' => 0],
            'sara' => ['id' => 'sara', 'name' => 'Sara Ahmed', 'first' => 'Sara', 'last' => 'Ahmed', 'email' => 'sara.ahmed@university.edu', 'role' => 'ta', 'avatar' => 2],
            'admin' => ['id' => 'admin', 'name' => 'University Admin', 'first' => 'University', 'last' => 'Admin', 'email' => 'admin@university.edu', 'role' => 'admin', 'avatar' => 3],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function person(string $id): array
    {
        return $this->people()[$id] ?? $this->people()['aya'];
    }

    /**
     * A short countdown from the demo clock, for chips like "5 days left".
     *
     * @return array{label: string, tone: string, overdue: bool, days: int}
     */
    public function countdown(CarbonImmutable $due): array
    {
        $now = $this->now();

        if ($due->lessThan($now)) {
            $days = (int) $due->startOfDay()->diffInDays($now->startOfDay());

            return ['label' => $days <= 1 ? 'Overdue' : "Overdue by {$days} days", 'tone' => 'danger', 'overdue' => true, 'days' => -$days];
        }

        $hours = (int) $now->diffInHours($due);
        $days = intdiv($hours, 24);

        $label = match (true) {
            $hours < 24 => $hours <= 1 ? 'Due within the hour' : "{$hours} hours left",
            $days === 1 => '1 day left',
            default => "{$days} days left",
        };

        return ['label' => $label, 'tone' => $days <= 2 ? 'danger' : ($days <= 7 ? 'warning' : 'info'), 'overdue' => false, 'days' => $days];
    }

    public function date(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value);
    }

    public function greeting(): string
    {
        $hour = (int) $this->now()->format('G');

        return $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    }

    /**
     * A link that may point at a teammate's page. Resolves to "#" until that route is registered.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function link(string $route, array $parameters = []): string
    {
        return Navigation::href($route, $parameters);
    }

    /**
     * Initials for avatars, e.g. "Aya Hassan" → "AH", "Professor Lee" → "PL".
     */
    public function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(implode('', array_map(fn ($part) => mb_substr($part, 0, 1), array_slice($parts, 0, 2))));
    }

    private function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get(self::SESSION_KEY.'.'.$key, $default);
    }

    private function put(string $key, mixed $value): void
    {
        $this->session->put(self::SESSION_KEY.'.'.$key, $value);
    }

    /*
    |--------------------------------------------------------------------------
    | Constants the pages and form requests share.
    |--------------------------------------------------------------------------
    */

    /** FR-62 submission statuses, in order. */
    public const SUBMISSION_STATUSES = ['Not started', 'Submitted', 'TA reviewed', 'Needs resubmission', 'Approved', 'Graded'];

    /** FR-76 file types for milestone deliverables. */
    public const DELIVERABLE_EXTENSIONS = \App\Services\MilestoneSubmissions::ALLOWED_EXTENSIONS;

    /** FR-76: 25 MB per file, in kilobytes for Laravel's max rule. */
    public const MAX_UPLOAD_KB = \App\Services\MilestoneSubmissions::MAX_UPLOAD_KB;

    /**
     * Human-readable file size, e.g. 2.1 MB.
     */
    public function fileSize(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }

    /** Notification categories × channels (FR-75). */
    public const NOTIFICATION_CATEGORIES = [
        'tasks' => ['Tasks', 'Assignments, status changes and comments that mention you'],
        'deadlines' => ['Deadlines', 'Reminders 3 days and 1 day before a due date'],
        'announcements' => ['Announcements', 'Messages from professors and administrators'],
        'team_requests' => ['Team requests', 'Requests, invitations and leave decisions'],
        'feedback' => ['Feedback', 'Reviews, resubmission requests and released grades'],
    ];

    public const NOTIFICATION_CHANNELS = ['in_app' => 'In-app', 'email' => 'Email'];

    public const DISPLAY_OPTIONS = [
        'date_format' => ['M j, Y' => 'Oct 18, 2026', 'j M Y' => '18 Oct 2026', 'Y-m-d' => '2026-10-18'],
        'time_format' => ['12h' => '12-hour (5:00 PM)', '24h' => '24-hour (17:00)'],
        'week_start' => ['saturday' => 'Saturday', 'sunday' => 'Sunday', 'monday' => 'Monday'],
        'text_size' => ['100' => '100% (default)', '115' => '115%', '130' => '130%'],
    ];

    /**
     * The acting user's profile as the Profile page shows it. Also read by the Notifications page's Email tab.
     *
     * @return array<string, mixed>
     */
    public function profile(bool $newAccount = false): array
    {
        $user = CurrentUser::get();
        if ($user) {
            return app(\App\Services\ProfileService::class)->build($user, $newAccount);
        }

        return ['values' => \App\Services\ProfileService::defaults()];
    }
}
