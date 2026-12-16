<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.announcements', [
            'announcements' => $request->session()->get('admin_demo.announcements', []),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'message' => ['required', 'string', 'max:1000'],
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*' => ['in:Students,Professors,TAs,Admins'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['in:In-app,Email'],
            'delivery' => ['required', 'in:now,schedule'],
            'schedule_time' => ['nullable', 'required_if:delivery,schedule', 'date', 'after:now'],
            'recipient_count' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $scheduled = $validated['delivery'] === 'schedule';
        $record = [
            'id' => (string) str()->uuid(),
            'title' => $validated['title'],
            'message' => $validated['message'],
            'audiences' => $validated['audiences'],
            'channels' => $validated['channels'],
            'recipient_count' => $validated['recipient_count'],
            'sent_time' => $scheduled ? $validated['schedule_time'] : now()->toIso8601String(),
            'status' => $scheduled ? 'Scheduled' : 'Recorded',
            'email_delivery' => in_array('Email', $validated['channels'], true)
                ? 'Phase 1 simulation — SMTP delivery is not connected'
                : null,
        ];

        $records = $request->session()->get('admin_demo.announcements', []);
        array_unshift($records, $record);
        $request->session()->put('admin_demo.announcements', array_slice($records, 0, 100));

        return response()->json([
            'announcement' => $record,
            'message' => in_array('Email', $validated['channels'], true)
                ? 'Announcement saved. University email is simulated in Phase 1 and was not delivered.'
                : 'Announcement saved to the Phase 1 in-app prototype.',
        ], 201);
    }
}
