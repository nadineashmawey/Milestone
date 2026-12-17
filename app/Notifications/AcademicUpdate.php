<?php

namespace App\Notifications;

use App\Services\ProfileService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AcademicUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @param  string|null  $category  one of the Profile's notification categories; its channels are used when given
     */
    public function __construct(public string $message, public string $url, public ?string $category = null)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function via(object $notifiable): array
    {
        $channels = $this->category
            ? ($notifiable->preferences['notifications'][$this->category] ?? ProfileService::defaults()['notifications'][$this->category] ?? null)
            : null;

        return $channels === null ? ['database', 'mail'] : array_keys(array_filter([
            'database' => $channels['in_app'] ?? false,
            'mail' => $channels['email'] ?? false,
        ]));
    }

    public function toArray(object $notifiable): array
    {
        return ['message' => $this->message, 'url' => $this->url, 'category' => $this->category];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Milestone update')->line($this->message)->action('Open Milestone', $this->url);
    }
}
