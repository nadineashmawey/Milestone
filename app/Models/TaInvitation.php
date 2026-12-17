<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'ta_id', 'invited_by', 'permission', 'status', 'responded_at'])]
class TaInvitation extends Model
{
    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function teachingAssistant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ta_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
