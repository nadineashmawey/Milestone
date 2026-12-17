<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Navigation;
use App\Support\ZinaDemoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request, ZinaDemoData $demo): View
    {
        $user = $this->recipient($request);
        $notifications = $user?->notifications()->latest()->limit(50)->get()->map(fn (DatabaseNotification $notification) => $this->present($notification))->values() ?? collect();

        return view('shared.notifications', [
            'notifications' => $notifications,
            'emailPreferences' => collect(ZinaDemoData::NOTIFICATION_CATEGORIES)->map(fn ($category, $key) => [
                'label' => $category[0], 'hint' => $category[1],
                'email' => (bool) ($demo->profile()['values']['notifications'][$key]['email'] ?? false),
            ]),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $record = $this->findNotification($request, $notification);
        $record->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = $this->recipient($request);
        abort_unless($user, 401);
        $user->unreadNotifications->each->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function dismiss(Request $request, string $notification): JsonResponse
    {
        $this->findNotification($request, $notification)->delete();

        return response()->json(['ok' => true]);
    }

    private function findNotification(Request $request, string $id): DatabaseNotification
    {
        $user = $this->recipient($request);
        abort_unless($user, 401);

        return $user->notifications()->whereKey($id)->firstOrFail();
    }

    private function recipient(Request $request): ?User
    {
        if ($request->user()) {
            return $request->user();
        }
        if (! app()->environment('local')) {
            return null;
        }

        $role = Navigation::role();
        $account = collect(config('demo.accounts'))->first(fn (array $item) => Navigation::normalise($item['role']) === $role);

        return $account ? User::query()->where('email', $account['email'])->first() : null;
    }

    /** @return array<string, mixed> */
    private function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;
        $category = (string) ($data['category'] ?? 'Project update');
        $icon = (string) ($data['icon'] ?? (str_contains(strtolower($category), 'review') ? 'comment' : 'bell'));

        return [
            'id' => $notification->id,
            'icon' => $icon,
            'tone' => (string) ($data['tone'] ?? 'blue'),
            'category' => $category,
            'title' => (string) ($data['title'] ?? 'Project update'),
            'description' => (string) ($data['message'] ?? $data['description'] ?? ''),
            'url' => (string) ($data['url'] ?? route('notifications')),
            'time' => $notification->created_at?->diffForHumans() ?? '',
            'unread' => $notification->read_at === null,
            'email' => true,
        ];
    }
}
