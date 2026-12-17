<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $announcements = $request->user()?->announcementDeliveries()
            ->where('channel', 'in_app')
            ->where('status', 'sent')->whereNull('dismissed_at')
            ->with(['announcement.creator'])
            ->latest('delivered_at')
            ->limit(100)
            ->get()
            ->map(fn ($delivery) => [
                'id' => 'announcement-'.$delivery->id,
                'icon' => 'bell',
                'tone' => 'blue',
                'category' => 'Announcement',
                'title' => $delivery->announcement->title,
                'description' => $delivery->announcement->message,
                'time' => $delivery->delivered_at?->diffForHumans() ?? 'Just now',
                'email' => false,
                'unread' => $delivery->read_at === null,
            ])->values() ?? collect();

        // DLN-6: what the app stored for this person (tasks, deadlines, feedback, team requests, broadcasts).
        $stored = $request->user()?->notifications()->latest()->limit(100)->get()->map(function ($note) {
            $message = (string) ($note->data['message'] ?? 'Update');
            [$category, $icon, $tone] = match (true) {
                ($note->data['category'] ?? null) === 'announcements' => ['Announcement', 'bell', 'blue'],
                ($note->data['category'] ?? null) === 'deadlines' => ['Deadline', 'calendar', 'yellow'],
                ($note->data['category'] ?? null) === 'feedback' => ['Feedback', 'comment', 'green'],
                ($note->data['category'] ?? null) === 'team_requests' => ['Team', 'users', 'violet'],
                str_contains($message, 'Broadcast') => ['Announcement', 'bell', 'blue'],
                str_contains($message, 'overdue') || str_contains($message, 'due') => ['Deadline', 'calendar', 'yellow'],
                str_contains($message, 'feedback') || str_contains($message, 'review') || str_contains($message, 'grade') || str_contains($message, 'changes') => ['Feedback', 'comment', 'green'],
                str_contains($message, 'team') || str_contains($message, 'Team') || str_contains($message, 'invited') => ['Team', 'users', 'violet'],
                str_contains($message, 'blocker') || str_contains($message, 'issue') => ['Blocker', 'shield', 'coral'],
                default => ['Task', 'folder', 'violet'],
            };

            return [
                'id' => 'stored-'.$note->id, 'icon' => $icon, 'tone' => $tone, 'category' => $category,
                'title' => \Illuminate\Support\Str::limit($message, 90), 'description' => $message,
                'time' => $note->created_at?->diffForHumans() ?? 'Just now', 'email' => false,
                'unread' => $note->read_at === null, 'url' => $note->data['url'] ?? null,
            ];
        })->values() ?? collect();

        return view('shared.notifications', ['announcementNotifications' => $announcements, 'storedNotifications' => $stored]);
    }

    public function readStored(Request $request, string $id): JsonResponse
    {
        $note = $request->user()->notifications()->findOrFail($id);
        $note->markAsRead();

        return response()->json(['read_at' => $note->read_at]);
    }

    public function dismissStored(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    public function read(Request $request, int $delivery): JsonResponse
    {
        $record = $request->user()->announcementDeliveries()->where('channel', 'in_app')->findOrFail($delivery);
        $record->update(['read_at' => $record->read_at ?? now()]);

        return response()->json(['read_at' => $record->read_at]);
    }

    public function dismiss(Request $request, int $delivery): JsonResponse
    {
        $record = $request->user()->announcementDeliveries()->where('channel', 'in_app')->findOrFail($delivery);
        $record->update(['read_at' => $record->read_at ?? now(), 'dismissed_at' => now()]);

        return response()->json(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->announcementDeliveries()->where('channel', 'in_app')->whereNull('read_at')->update(['read_at' => now()]);
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['updated' => true]);
    }
}
