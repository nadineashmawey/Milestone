<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'ta_id', 'permission', 'assigned_by', 'revoked_at'])]
class ProjectTaPermission extends Model
{
    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function teachingAssistant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ta_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
