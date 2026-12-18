<?php

namespace App\Http\Middleware;

use App\Models\Blocker;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A completed or archived project can be read by everyone on it and changed by no one. Reading is never affected. */
class EnsureProjectIsOpen
{
    public const MESSAGE = 'This project is finished, so it can be read but not changed.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $this->project($request)?->isFinished()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => self::MESSAGE], 423);
            }

            return back()->withErrors(['project' => self::MESSAGE]);
        }

        return $next($request);
    }

    private function project(Request $request): ?Project
    {
        $find = fn (string $name, string $model) => ($value = $request->route($name)) instanceof $model ? $value
            : (is_scalar($value) && ctype_digit((string) $value) ? $model::find((int) $value) : null);

        return $find('project', Project::class)
            ?? $find('team', Team::class)?->project
            ?? $find('task', Task::class)?->team?->project
            ?? $find('blocker', Blocker::class)?->team?->project
            ?? $find('leave', LeaveRequest::class)?->team?->project;
    }
}
