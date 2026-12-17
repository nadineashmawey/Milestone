<?php

namespace App\Notifications;

use App\Models\TaIssue;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaIssueReported extends Notification
{
    use Queueable;

    public function __construct(private readonly TaIssue $issue) {}

    public function via(object $notifiable): array { return ['database']; }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'A TA reported a project issue',
            'message' => $this->issue->title,
            'url' => route('professor.dashboard'),
            'category' => 'Reported issue',
            'icon' => 'shield',
        ];
    }
}
