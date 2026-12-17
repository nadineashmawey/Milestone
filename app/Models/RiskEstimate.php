<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskEstimate extends Model
{
    protected $fillable = ['team_id', 'milestone_id', 'state', 'level', 'probability', 'signals', 'factors', 'model_version'];

    protected function casts(): array
    {
        return ['signals' => 'array', 'factors' => 'array', 'probability' => 'float'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }
}
