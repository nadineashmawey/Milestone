<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDemoStateController extends Controller
{
    public function show(Request $request, string $resource): JsonResponse
    {
        return response()->json([
            'snapshot' => $request->session()->get("admin_demo.state.{$resource}"),
            'audit' => $request->session()->get('admin_demo.audit', []),
        ]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $snapshotRules = match ($resource) {
            'users' => [
                'snapshot' => ['required', 'array', 'max:200'],
                'snapshot.*.initials' => ['required', 'string', 'max:4'],
                'snapshot.*.name' => ['required', 'string', 'max:120'],
                'snapshot.*.email' => ['required', 'email', 'ends_with:@miuegypt.edu.eg', 'max:160'],
                'snapshot.*.role' => ['required', 'in:Student,Professor,TA,Admin'],
                'snapshot.*.status' => ['required', 'in:Active,Pending role,Deactivated,Soft deleted'],
                'snapshot.*.active' => ['required', 'string', 'max:40'],
                'snapshot.*.protected' => ['required', 'boolean'],
            ],
            'projects' => [
                'snapshot' => ['required', 'array', 'max:200'],
                'snapshot.*.name' => ['required', 'string', 'max:160'],
                'snapshot.*.meta' => ['required', 'string', 'max:160'],
                'snapshot.*.mode' => ['required', 'in:Academic,Independent'],
                'snapshot.*.owner' => ['required', 'string', 'max:120'],
                'snapshot.*.state' => ['required', 'in:Draft,Active,Transfer needed,Completed,Archived,Read only,Soft deleted'],
            ],
            'courses' => [
                'snapshot' => ['required', 'array'],
                'snapshot.semestersHtml' => ['required', 'string', 'max:100000'],
                'snapshot.coursesHtml' => ['required', 'string', 'max:100000'],
                'snapshot.catalogHtml' => ['required', 'string', 'max:100000'],
                'snapshot.courseCount' => ['required', 'integer', 'min:0', 'max:500'],
                'snapshot.studentCount' => ['required', 'integer', 'min:0', 'max:100000'],
            ],
            default => abort(404),
        };
        $validated = $request->validate([
            ...$snapshotRules,
            'audit.action' => ['required', 'string', 'max:120'],
            'audit.target' => ['required', 'string', 'max:160'],
            'audit.result' => ['nullable', 'string', 'max:80'],
            'audit.reason' => ['nullable', 'string', 'max:240'],
            'audit.before' => ['nullable', 'string', 'max:240'],
            'audit.after' => ['nullable', 'string', 'max:240'],
            'audit.details' => ['nullable', 'string', 'max:500'],
        ]);

        $request->session()->put("admin_demo.state.{$resource}", $validated['snapshot']);
        $audit = $request->session()->get('admin_demo.audit', []);
        array_unshift($audit, [
            'time' => now()->format('M j, Y g:i A'),
            'actor' => 'University Admin',
            'action' => $validated['audit']['action'],
            'target' => $validated['audit']['target'],
            'result' => $validated['audit']['result'] ?? 'Success',
            'reason' => $validated['audit']['reason'] ?? 'Phase 1 demonstration action',
            'before' => $validated['audit']['before'] ?? null,
            'after' => $validated['audit']['after'] ?? null,
            'details' => $validated['audit']['details'] ?? null,
        ]);
        $request->session()->put('admin_demo.audit', array_slice($audit, 0, 100));

        return response()->json(['saved' => true]);
    }
}
