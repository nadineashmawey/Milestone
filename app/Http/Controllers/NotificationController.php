<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $announcements = $request->user()?->announcementDeliveries()
            ->where('channel', 'in_app')
            ->where('status', 'sent')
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
                'unread' => true,
            ])->values() ?? collect();

        return view('shared.notifications', ['announcementNotifications' => $announcements]);
    }
}
