<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CsvImportRow;
use App\Models\Project;
use App\Models\TaInvitation;
use Illuminate\Http\JsonResponse;

class AdminOverviewController extends Controller
{
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'roster_conflicts' => CsvImportRow::where('result', 'conflict')->whereNull('resolved_at')->count(),
            'ta_access_reviews' => TaInvitation::where('status', 'pending')->count(),
            'retention_expiring' => Project::whereNotNull('retention_until')->whereBetween('retention_until', [now(), now()->addDays(60)])->count(),
        ]);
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
