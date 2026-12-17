<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['announcement_id', 'recipient_id', 'channel', 'status', 'attempts', 'last_error', 'delivered_at', 'read_at', 'dismissed_at'])]
class AnnouncementDelivery extends Model
{
    protected function casts(): array
    {
        return ['delivered_at' => 'datetime', 'read_at' => 'datetime', 'dismissed_at' => 'datetime'];
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
