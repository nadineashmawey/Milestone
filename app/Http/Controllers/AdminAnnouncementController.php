<?php

namespace App\Http\Controllers;

use App\Jobs\SendAnnouncementDelivery;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.announcements', [
            'announcements' => $request->user()
                ? Announcement::withCount([
                    'deliveries as sent_count' => fn ($query) => $query->where('status', 'sent'),
                    'deliveries as failed_count' => fn ($query) => $query->where('status', 'failed'),
                ])->latest()->limit(100)->get()
                : collect(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:5000'],
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*' => ['in:Students,Professors,TAs,Admins'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['in:In-app,Email'],
            'delivery' => ['required', 'in:now,schedule'],
            'schedule_time' => ['nullable', 'required_if:delivery,schedule', 'date', 'after:now'],
            'recipient_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $scheduled = $validated['delivery'] === 'schedule';
        $roles = collect($validated['audiences'])->map(fn ($audience) => match ($audience) {
            'Students' => 'Student', 'Professors' => 'Professor', 'TAs' => 'TA', 'Admins' => 'Admin',
        })->all();
        $recipients = User::whereIn('role', $roles)->where('status', 'active')->get();
        abort_if($recipients->isEmpty(), 422, 'No active recipients match the selected audiences.');

        $announcement = DB::transaction(function () use ($request, $validated, $scheduled, $recipients): Announcement {
            $announcement = Announcement::create([
                'created_by' => $request->user()->id, 'title' => $validated['title'], 'message' => $validated['message'],
                'audiences' => $validated['audiences'], 'channels' => $validated['channels'],
                'status' => $scheduled ? 'scheduled' : 'sending',
                'scheduled_for' => $scheduled ? $validated['schedule_time'] : null,
            ]);
            foreach ($recipients as $recipient) {
                foreach ($validated['channels'] as $channel) {
                    $email = $channel === 'Email';
                    $pending = $email || $scheduled;
                    $announcement->deliveries()->create([
                        'recipient_id' => $recipient->id, 'channel' => $email ? 'email' : 'in_app',
                        'status' => $pending ? 'pending' : 'sent', 'delivered_at' => $pending ? null : now(),
                    ]);
                }
            }
            AuditLog::record($request->user(), 'announcement.created', $announcement, ['recipient_count' => $recipients->count()]);

            return $announcement;
        });

        $delay = $scheduled ? $announcement->scheduled_for : null;
        $announcement->deliveries()->where('status', 'pending')->each(function ($delivery) use ($delay): void {
            $job = SendAnnouncementDelivery::dispatch($delivery->id);
            if ($delay) {
                $job->delay($delay);
            }
        });
        if (! in_array('Email', $validated['channels'], true)) {
            $announcement->update(['status' => 'sent', 'sent_at' => now()]);
        }

        return response()->json([
            'announcement' => [
                'id' => $announcement->id, 'title' => $announcement->title, 'message' => $announcement->message,
                'audiences' => $announcement->audiences, 'channels' => $announcement->channels,
                'recipient_count' => $recipients->count(),
                'sent_time' => ($announcement->scheduled_for ?? now())->toIso8601String(),
                'status' => ucfirst($announcement->status),
                'email_delivery' => in_array('Email', $validated['channels'], true) ? 'Queued for university email delivery' : null,
            ],
            'message' => in_array('Email', $validated['channels'], true)
                ? 'Announcement saved and queued for university email delivery.'
                : 'Announcement delivered in the application.',
        ], 201);
    }

    public function retry(Request $request, Announcement $announcement): JsonResponse
    {
        $failed = $announcement->deliveries()->where('channel', 'email')->where('status', 'failed')->get();
        abort_if($failed->isEmpty(), 422, 'This announcement has no failed email deliveries.');
        $failed->each(function ($delivery): void {
            $delivery->update(['status' => 'pending', 'last_error' => null]);
            SendAnnouncementDelivery::dispatch($delivery->id);
        });
        $announcement->update(['status' => 'sending', 'failure_reason' => null]);
        AuditLog::record($request->user(), 'announcement.retry_requested', $announcement, ['delivery_count' => $failed->count()]);

        return response()->json(['retried' => $failed->count()]);
    }
}
