<?php

namespace App\Http\Controllers;

use App\Models\DeadlineChange;
use App\Models\Project;
use App\Models\RiskEstimate;
use App\Models\Submission;
use App\Services\DeadlineService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AcademicReportController extends Controller
{
    public function export(Request $request, string $report): StreamedResponse
    {
        abort_unless(in_array($report, ['submissions', 'extensions', 'risk']), 404);
        $user = $request->user();
        $rows = match ($report) {
            'submissions' => Submission::whereHas('team.project', fn ($q) => $q->ownedBy($user))->with(['team.project', 'milestone'])->get()
                ->map(fn ($s) => [$s->team->project->title, $s->team->name, $s->milestone->name,
                    app(DeadlineService::class)->effective($s->team, $s->milestone)->toDateTimeString(), $s->status, $s->grade, $s->finalized_at?->toDateTimeString()]),
            'extensions' => DeadlineChange::whereHas('deadline.team.project', fn ($q) => $q->ownedBy($user))->with(['deadline.team.project', 'deadline.milestone', 'actor'])->get()
                ->map(fn ($c) => [$c->deadline->team->project->title, $c->deadline->team->name, $c->deadline->milestone->name,
                    $c->original_due_at->toDateTimeString(), $c->previous_due_at->toDateTimeString(), $c->new_due_at->toDateTimeString(), $c->reason, $c->email_reference, $c->actor->name]),
            'risk' => RiskEstimate::whereHas('team.project', fn ($q) => $q->ownedBy($user))->with(['team.project', 'milestone'])->get()
                ->map(fn ($r) => [$r->team->project->title, $r->team->name, $r->milestone->name, $r->state, $r->level, $r->probability, $r->model_version, $r->updated_at->toDateTimeString()]),
        };
        $headings = match ($report) {
            'submissions' => ['Project', 'Team', 'Milestone', 'Deadline', 'Status', 'Team grade', 'Finalized at'],
            'extensions' => ['Project', 'Team', 'Milestone', 'Original deadline', 'Previous deadline', 'New deadline', 'Reason', 'Email reference', 'Professor'],
            'risk' => ['Project', 'Team', 'Milestone', 'State', 'Risk', 'Probability', 'Model', 'Generated at'],
        };

        return response()->streamDownload(function () use ($rows, $headings) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headings);
            foreach ($rows as $row) {
                fputcsv($file, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+@\-\t\r]/', $cell) ? "'".$cell : $cell, $row));
            }
            fclose($file);
        }, $report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function calendar(Request $request)
    {
        $projects = Project::ownedBy($request->user())->where('type', 'academic')->where('status', 'active')->with(['teams', 'milestones'])->get();
        $deadlines = app(DeadlineService::class);
        $events = [];
        foreach ($projects as $project) {
            foreach ($project->teams as $team) {
                foreach ($project->milestones as $milestone) {
                    $due = $deadlines->effective($team, $milestone);
                    $events[] = ['project' => $project->title, 'team' => $team->name, 'milestone' => $milestone->name,
                        'original_due_at' => $milestone->due_at->toIso8601String(), 'due_at' => $due->toIso8601String(),
                        'extended' => ! $due->equalTo($milestone->due_at)];
                }
            }
        }

        return response()->json($events);
    }
}
