<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ClassReports;
use App\Services\DeadlineService;
use App\Support\PdfTable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The professor's Reports page and its downloads (FR-32, FR-100). */
class AcademicReportController extends Controller
{
    private const ON_PAGE = 200;

    public function __construct(private ClassReports $reports)
    {
    }

    public function index(Request $request): View
    {
        $report = (string) $request->query('report', 'progress');
        abort_unless(isset(ClassReports::REPORTS[$report]), 404);
        $filters = $this->filters($request);
        $table = $this->reports->build($request->user(), $report, $filters);
        [$title, $about] = ClassReports::REPORTS[$report];

        return view('professor.reports', $table + compact('report', 'filters', 'title', 'about') + [
            'shown' => $table['rows']->take(self::ON_PAGE),
            'projects' => Project::ownedBy($request->user())->where('type', 'academic')->where('status', '!=', 'draft')->with(['teams', 'milestones'])->orderBy('title')->get(),
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        abort_unless(isset(ClassReports::REPORTS[$report]), 404);
        ['headings' => $headings, 'rows' => $rows] = $this->reports->build($request->user(), $report, $this->filters($request));

        return response()->streamDownload(function () use ($rows, $headings) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // so Excel reads Arabic names correctly
            fputcsv($file, $headings, escape: '');
            foreach ($rows as $row) {
                // A cell that starts like a formula is kept as text, so a spreadsheet never runs it.
                fputcsv($file, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+@\-\t\r]/', $cell) ? "'".$cell : $cell, $row), escape: '');
            }
            fclose($file);
        }, $report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(Request $request, string $report): Response
    {
        abort_unless(isset(ClassReports::REPORTS[$report]), 404);
        $filters = $this->filters($request);
        ['headings' => $headings, 'rows' => $rows] = $this->reports->build($request->user(), $report, $filters);
        $subtitle = $request->user()->name.', '.now()->format('F j, Y').($filters ? ' (filtered)' : '');

        return response(PdfTable::make(ClassReports::REPORTS[$report][0], $subtitle, $headings, $rows), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$report.'.pdf"',
        ]);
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

    /** @return array<string, int> */
    private function filters(Request $request): array
    {
        return array_map(intval(...), array_filter($request->validate([
            'project' => ['nullable', 'integer'], 'team' => ['nullable', 'integer'], 'milestone' => ['nullable', 'integer'],
        ])));
    }
}
