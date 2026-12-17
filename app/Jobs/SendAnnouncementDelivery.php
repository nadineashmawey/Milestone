<?php

namespace App\Jobs;

use App\Mail\AnnouncementMail;
use App\Models\AnnouncementDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendAnnouncementDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = AnnouncementDelivery::with(['announcement', 'recipient'])->findOrFail($this->deliveryId);
        if ($delivery->status === 'sent') {
            return;
        }

        if ($delivery->channel === 'in_app') {
            $delivery->update(['status' => 'sent', 'delivered_at' => now(), 'last_error' => null]);

            return;
        }
        $delivery->increment('attempts');
        try {
            Mail::to($delivery->recipient->email)->send(new AnnouncementMail($delivery->announcement));
            $delivery->update(['status' => 'sent', 'delivered_at' => now(), 'last_error' => null]);
            if (! $delivery->announcement->deliveries()->where('status', '!=', 'sent')->exists()) {
                $delivery->announcement->update(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null]);
            }
        } catch (Throwable $exception) {
            $delivery->update(['status' => 'failed', 'last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
            $delivery->announcement->update(['status' => 'failed', 'failure_reason' => 'One or more deliveries failed.']);
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        AnnouncementDelivery::whereKey($this->deliveryId)->update([
            'status' => 'failed', 'last_error' => mb_substr($exception?->getMessage() ?? 'Delivery failed.', 0, 2000),
        ]);
    }
}
