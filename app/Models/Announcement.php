<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['created_by', 'title', 'message', 'audiences', 'channels', 'status', 'scheduled_for', 'sent_at', 'failure_reason', 'attempts'])]
class Announcement extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['audiences' => 'array', 'channels' => 'array', 'scheduled_for' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(AnnouncementDelivery::class);
    }
}
