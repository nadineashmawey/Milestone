<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DLN-5: a message in a team's project chat, or a professor's broadcast to the whole project (team_id null). */
class ProjectMessage extends Model
{
    protected $fillable = ['project_id', 'team_id', 'user_id', 'body', 'broadcast'];

    protected function casts(): array
    {
        return ['broadcast' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
