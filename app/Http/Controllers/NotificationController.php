<?php

namespace App\Http\Controllers;

use App\Services\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationFeed $feed): View
    {
        $user = $request->user();

        return view('shared.notifications', [
            'announcementNotifications' => $user ? $feed->announcements($user) : collect(),
            'storedNotifications' => $user ? $feed->stored($user) : collect(),
        ]);
    }

    /** FR-103: the bell asks for this every minute, so new notifications show up without a reload. */
    public function feed(Request $request, NotificationFeed $feed): JsonResponse
    {
        return response()->json(['unread' => $feed->unread($request->user()), 'items' => $feed->items($request->user(), 3)])
            ->header('Cache-Control', 'private, no-store');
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
