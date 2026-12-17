<?php

namespace App\Notifications;

use App\Models\Submission;
use App\Models\SubmissionReview;
use App\Support\Navigation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaReviewPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        private readonly Submission $submission,
        private readonly SubmissionReview $review,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->line($data['message'])
            ->action('Open project', $data['url']);
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        $team = $this->submission->team;
        $milestone = $this->submission->milestone;

        return [
            'title' => 'Submission review updated',
            'message' => $this->review->action === 'needs_resubmission'
                ? "{$team->name} needs to resubmit {$milestone->name}."
                : "A TA posted feedback on {$team->name}'s {$milestone->name} submission.",
            'url' => Navigation::normalise((string) $notifiable->role) === 'professor'
                ? route('professor.submissions.index')
                : route('student.projects.show', $team->project_id),
            'submission_id' => $this->submission->id,
            'review_id' => $this->review->id,
        ];
    }
}
