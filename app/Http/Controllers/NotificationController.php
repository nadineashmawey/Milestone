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

        return view('shared.notifications', ['announcementNotifications' => $announcements]);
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

        return response()->json(['updated' => true]);
    }
}
