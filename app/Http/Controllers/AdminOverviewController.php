<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CsvImportRow;
use App\Models\DataRequest;
use App\Models\ProblemReport;
use App\Models\Project;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminOverviewController extends Controller
{
    /** The Admin dashboard, all from the database. */
    public function show(): View
    {
        $semester = Semester::where('status', 'active')->withCount('offerings')->orderByDesc('starts_on')->first();
        $users = Cache::remember('admin.figures.accounts', 60, fn () => User::query()->toBase()->whereNull('deleted_at')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all()); // NFR-07
        $queue = collect([
            ['label' => 'data correction', 'count' => DataRequest::where('status', 'open')->count(), 'hint' => 'Details people asked you to correct', 'href' => route('admin.users', ['tab' => 'requests'])],
            ['label' => 'roster conflict', 'count' => CsvImportRow::where('result', 'conflict')->whereNull('resolved_at')->count(), 'hint' => 'Imported rows that clash with an account', 'href' => route('admin.users', ['tab' => 'requests'])],
            ['label' => 'problem report', 'count' => ProblemReport::where('status', 'open')->count(), 'hint' => 'Sent from the Help page', 'href' => route('admin.system').'#reports'],
            ['label' => 'retention deadline', 'count' => Project::whereBetween('retention_until', [now(), now()->addDays(60)])->count(), 'hint' => 'Completed projects that can be reviewed within 60 days', 'href' => route('admin.projects', ['retention' => 'expiring'])],
        ])->where('count', '>', 0)->values();

        return view('admin.dashboard', [
            'semester' => $semester,
            'week' => $semester ? max(0, min($this->weeks($semester), (int) floor($semester->starts_on->diffInWeeks(now(), false)) + 1)) : 0,
            'weeks' => $semester ? $this->weeks($semester) : 0,
            'students' => $semester ? DB::table('course_user')->where('role', 'student')->whereIn('course_id', $semester->offerings()->pluck('course_id'))->distinct()->count('user_id') : 0,
            'accounts' => (int) ($users['active'] ?? 0), 'deactivated' => (int) ($users['deactivated'] ?? 0),
            'courses' => Course::count(), 'projects' => Project::where('status', 'active')->count(),
            'queue' => $queue,
            'activity' => AuditLog::with('actor:id,name')->latest('created_at')->latest('id')->limit(6)->get(),
        ]);
    }

    private function weeks(Semester $semester): int
    {
        return max(1, (int) ceil($semester->starts_on->diffInDays($semester->ends_on) / 7));
    }

    public function audit(): JsonResponse
    {
        return response()->json(AuditLog::with('actor:id,name')->latest('created_at')->limit(500)->get()->map(fn (AuditLog $log) => [
            'timestamp' => $log->created_at?->format('Y-m-d H:i'),
            'display' => $log->created_at?->diffForHumans(),
            'actor' => $log->actor?->name ?? 'System',
            'action' => $log->action,
            'target' => class_basename((string) $log->subject_type).($log->subject_id ? ' #'.$log->subject_id : ''),
            'result' => 'Success',
            'category' => str_contains($log->action, 'course') || str_contains($log->action, 'semester') ? 'course' : (str_contains($log->action, 'project') || str_contains($log->action, 'ta.') ? 'project' : (str_contains($log->action, 'role') ? 'role' : 'account')),
            'reason' => $log->details['reason'] ?? 'Authorized administrative action',
            'before' => $log->details['before'] ?? '—',
            'after' => $log->details['after'] ?? '—',
            'details' => json_encode($log->details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]));
    }
}
