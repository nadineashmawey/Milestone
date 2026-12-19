<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use App\Services\TaWork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Everything the navbar needs (<x-navbar />). The one place that decides the current role:
 * the signed-in user's role, or, with nobody signed in, the demo role kept in the session.
 */
final class Navigation
{
    public const ROLES = ['student', 'professor', 'ta', 'admin'];

    public static function role(): string
    {
        $user = auth()->user();

        return $user ? self::normalise((string) $user->role) : app(ZinaDemoData::class)->context()['role'];
    }

    /**
     * Turns stored role names ("Student", "TA", "Teaching assistant") into navbar keys.
     */
    public static function normalise(string $role): string
    {
        return match (strtolower(trim($role))) {
            'ta', 'teaching assistant' => 'ta',
            'professor' => 'professor',
            'admin', 'administrator' => 'admin',
            default => 'student',
        };
    }

    public static function roleLabel(string $role): string
    {
        return config('navigation.role_labels.'.$role, 'Student');
    }

    /** Course links use the same course scope as the professor course page. */
    public static function courseOptions(string $role): array
    {
        $user = auth()->user();
        if (! $user || ! in_array($role, ['professor', 'admin'], true)) {
            return [];
        }

        $courses = $role === 'professor' ? Course::forProfessor($user) : Course::query();

        return $courses->orderBy('code')->get()->map(fn (Course $course) => [
            'label' => $course->label(),
            'url' => $role === 'professor'
                ? route('professor.courses.index', ['course' => Str::slug($course->code, '')])
                : route('admin.courses', ['course' => $course->code]),
        ])->all();
    }

    /**
     * The role's items with their resolved link, availability, active state and badge.
     *
     * @return list<array{label: string, icon: string, href: string|null, available: bool, active: bool, badge: array{count: int, label: string}|null}>
     */
    public static function items(string $role): array
    {
        $items = config('navigation.roles.'.$role, []);
        if ($role === 'student' && ($user = auth()->user()) && ! $user->hasMilestones()) {
            $items = array_values(array_filter($items, fn (array $item) => $item['route'] !== 'student.milestones.index'));
        }

        return array_map(function (array $item) {
            $available = Route::has($item['route']);
            $badge = isset($item['badge']) ? self::badge($item['badge']) : null;

            return [
                'label' => $item['label'],
                'icon' => $item['icon'],
                'href' => $available ? self::itemHref($item) : null,
                'available' => $available,
                'active' => $available && request()->routeIs($item['active'] ?? $item['route']),
                'badge' => $badge,
            ];
        }, $items);
    }

    /** The projects the signed-in person may open, shared by navbar switching and global search. */
    public static function projectsFor(User $user, ?string $role = null): Builder
    {
        $role ??= self::normalise((string) $user->role);

        return match ($role) {
            'admin' => Project::query(),
            'professor' => Project::query()->ownedBy($user),
            'ta' => Project::query()->whereHas('teachingAssistants', fn (Builder $ta) => $ta
                ->where('users.id', $user->id)->whereNull('project_ta_permissions.revoked_at')),
            default => Project::query()->visibleToStudent($user),
        };
    }

    /** @return list<array{label: string, url: string}> */
    public static function projectOptions(string $role): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $query = self::projectsFor($user, $role)->with('course:id,code')->orderBy('title');
        if (! in_array($role, ['professor', 'admin'], true)) {
            $query->limit(50);
        }

        return $query->get()
            ->map(fn (Project $project) => [
                'label' => ($project->course?->code ? $project->course->code.' · ' : '').$project->title.($project->isDraft() ? ' (Draft)' : ''),
                'url' => $role === 'professor' && request()->routeIs('professor.teams.*') && $project->type === 'academic'
                    ? route('professor.teams.index', ['project' => $project->id])
                    : self::projectUrl($project, $role),
            ])->all();
    }

    public static function projectUrl(Project $project, string $role): string
    {
        return match ($role) {
            'admin' => route('admin.projects', ['search' => $project->title]),
            'professor' => route('professor.projects.show', $project),
            'ta' => route('work.board', $project),
            default => route('student.projects.show', $project),
        };
    }

    /** @param array{route: string, params?: array<string, mixed>} $item */
    private static function itemHref(array $item): string
    {
        $params = $item['params'] ?? [];
        if (($params['project'] ?? null) === 'current') {
            $params['project'] = self::project($item['route']);
        }

        return in_array(null, $params, true) ? route('student.projects.index') : route($item['route'], $params);
    }

    /**
     * The project the student's Milestones and Team links open: the one on screen, else their newest active one with a
     * team. Milestones needs an academic project. A visitor gets the sample project.
     */
    private static function project(string $route): int|string|null
    {
        if (! $user = auth()->user()) {
            return 'software-engineering-capstone';
        }
        $projects = once(fn () => Project::visibleToStudent($user)->where('status', 'active')
            ->withCount(['teams as mine' => fn ($team) => $team->whereHas('members', fn ($member) => $member->where('users.id', $user->id))])
            ->orderByDesc('mine')->orderBy('type')->orderBy('id')->get(['id', 'type', 'title']));
        if (str_starts_with($route, 'student.milestones.')) {
            $projects = $projects->where('type', 'academic');
        }
        $open = request()->route('project');
        $open = $open instanceof Project ? $open->id : $open;

        return ($projects->firstWhere('id', $open) ?? $projects->first())?->id;
    }

    /**
     * A badge's count, from the signed-in person's own projects. Nobody signed in, or nothing waiting, shows no badge.
     *
     * @return array{count: int, label: string}|null
     */
    private static function badge(string $key): ?array
    {
        $user = auth()->user();
        $role = $user ? self::normalise((string) $user->role) : null;
        $count = match (true) {
            $key === 'submissions' && $role === 'professor' => Submission::whereIn('status', Submission::WAITING)
                ->whereHas('team.project', fn ($project) => $project->ownedBy($user)->where('status', 'active'))->count(),
            $key === 'reviews' && $role === 'ta' => app(TaWork::class)->queue($user, ['status' => 'Submitted'])->count(),
            default => 0,
        };

        return $count ? ['count' => $count, 'label' => config('navigation.badges.'.$key)] : null;
    }

    /**
     * Who is shown in the avatar menu: the signed-in user, or the demo person for the role.
     *
     * @return array{name: string, detail: string, initials: string, avatar: int, signed_in: bool}
     */
    public static function person(string $role): array
    {
        $demo = app(ZinaDemoData::class);
        $user = auth()->user();

        if ($user) {
            return ['name' => $user->name, 'detail' => $user->email, 'initials' => $demo->initials($user->name), 'avatar' => 0, 'signed_in' => true];
        }

        $person = match ($role) {
            'professor' => $demo->person('lee'),
            'ta' => $demo->person('sara'),
            'admin' => $demo->person('admin'),
            default => $demo->viewer(),
        };

        return ['name' => $person['name'], 'detail' => 'Demo · '.self::roleLabel($role), 'initials' => $demo->initials($person['name']), 'avatar' => $person['avatar'], 'signed_in' => false];
    }

    /**
     * The dev-only role switcher: local environment, nobody signed in.
     */
    public static function canSwitchRole(): bool
    {
        return app()->environment('local') && ! auth()->check() && Route::has('prototype.context');
    }

    /**
     * A link that may point at a teammate's page. Resolves to "#" until that route is registered.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function href(string $route, array $parameters = []): string
    {
        return Route::has($route) ? route($route, $parameters) : '#';
    }

    /**
     * Account links for the guest navbar and Home's calls to action.
     *
     * @return array{login: string, register: string, dashboard: string, logout: string|null}
     */
    public static function accountLinks(): array
    {
        // Until Jana's Sign in and Sign up routes exist, the links use Laravel's standard paths.
        return [
            'login' => Route::has('login') ? route('login') : url('/login'),
            'register' => Route::has('register') ? route('register') : url('/register'),
            'dashboard' => DashboardRoute::url(auth()->user()),
            'logout' => Route::has('logout') ? route('logout') : null,
        ];
    }
}
