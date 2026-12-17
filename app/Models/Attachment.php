<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    protected $fillable = ['submission_version_id', 'project_id', 'uploader_id', 'label', 'name', 'mime', 'size', 'sha256', 'content'];

    public const UPDATED_AT = null;

    protected $hidden = ['content'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }
}
