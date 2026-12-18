<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ProblemReport;
use App\Services\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** NFR-47: system health, recent errors and the problems people report, for the Admin only. */
class AdminSystemController extends Controller
{
    public function show(SystemHealth $health): View
    {
        return view('admin.system', [
            'checks' => $health->checks(),
            'recentErrors' => $health->errors(),
            'reports' => ProblemReport::orderByRaw("case status when 'open' then 0 when 'in_progress' then 1 else 2 end")->latest()->paginate(15)->fragment('reports'),
            'statuses' => ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'],
        ]);
    }

    public function update(Request $request, ProblemReport $report): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(ProblemReport::STATUSES)]]);
        if ($data['status'] !== $report->status) {
            AuditLog::record($request->user(), 'problem_report.updated', $report, ['before' => $report->status, 'after' => $data['status']]);
            $report->update($data);
        }

        return redirect()->to(route('admin.system').'#reports')->with('status', $report->reference.' updated.');
    }
}
