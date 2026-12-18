<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A person's in-app notifications (FR-75): what the app stored for them, and the Admin announcements delivered to them.
 * The Notifications page, the bell and the polling endpoint all read this one list.
 */
final class NotificationFeed
{
    /** @return Collection<int, array<string, mixed>> newest first */
    public function items(?User $user, int $limit = 100): Collection
    {
        return $user ? $this->stored($user, $limit)->concat($this->announcements($user, $limit))->sortByDesc('at')->take($limit)->values() : collect();
    }

    public function unread(?User $user): int
    {
        return $user ? $user->unreadNotifications()->count()
            + $user->announcementDeliveries()->where('channel', 'in_app')->where('status', 'sent')->whereNull('dismissed_at')->whereNull('read_at')->count() : 0;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function announcements(User $user, int $limit = 100): Collection
    {
        return $user->announcementDeliveries()->where('channel', 'in_app')->where('status', 'sent')->whereNull('dismissed_at')
            ->with(['announcement.creator'])->latest('delivered_at')->limit($limit)->get()
            ->map(fn ($delivery) => [
                'id' => 'announcement-'.$delivery->id,
                'icon' => 'bell',
                'tone' => 'blue',
                'category' => 'Announcement',
                'title' => $delivery->announcement->title,
                'description' => $delivery->announcement->message,
                ...$this->when($delivery->delivered_at),
                'email' => false,
                'unread' => $delivery->read_at === null,
                'url' => null,
            ])->values()->toBase();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function stored(User $user, int $limit = 100): Collection
    {
        return $user->notifications()->latest()->limit($limit)->get()->map(function ($note) {
            $message = (string) ($note->data['message'] ?? 'Update');
            [$category, $icon, $tone] = $this->kind($note->data['category'] ?? null, $message);

            return [
                'id' => 'stored-'.$note->id, 'icon' => $icon, 'tone' => $tone, 'category' => $category,
                'title' => Str::limit($message, 90), 'description' => $message,
                ...$this->when($note->created_at), 'email' => false,
                'unread' => $note->read_at === null, 'url' => $note->data['url'] ?? null,
            ];
        })->values()->toBase();
    }

    /** @return array{string, string, string} category, icon and tone */
    private function kind(?string $category, string $message): array
    {
        return match (true) {
            $category === 'announcements' => ['Announcement', 'bell', 'blue'],
            $category === 'deadlines' => ['Deadline', 'calendar', 'yellow'],
            $category === 'feedback' => ['Feedback', 'comment', 'green'],
            $category === 'team_requests' => ['Team', 'users', 'violet'],
            str_contains($message, 'Broadcast') => ['Announcement', 'bell', 'blue'],
            str_contains($message, 'overdue') || str_contains($message, 'due') => ['Deadline', 'calendar', 'yellow'],
            str_contains($message, 'feedback') || str_contains($message, 'review') || str_contains($message, 'grade') || str_contains($message, 'changes') => ['Feedback', 'comment', 'green'],
            str_contains($message, 'team') || str_contains($message, 'Team') || str_contains($message, 'invited') => ['Team', 'users', 'violet'],
            str_contains($message, 'blocker') || str_contains($message, 'issue') => ['Blocker', 'shield', 'coral'],
            default => ['Task', 'folder', 'violet'],
        };
    }

    /** @return array{at: int, time: string, day: string} */
    private function when(?CarbonInterface $at): array
    {
        $at ??= now();

        return ['at' => $at->getTimestamp(), 'time' => $at->diffForHumans(), 'day' => match (true) {
            $at->isToday() => 'Today',
            $at->isYesterday() => 'Yesterday',
            default => $at->display('l, F j'),
        }];
    }
}
