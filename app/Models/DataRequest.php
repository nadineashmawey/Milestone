<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A correction someone asked the Admin to make to their stored data (NFR-43). */
#[Fillable(['user_id', 'field', 'current_value', 'requested_value', 'message', 'status', 'decided_by', 'decided_at'])]
class DataRequest extends Model
{
    public const FIELDS = ['name' => 'Full name', 'email' => 'University email', 'student_id' => 'Student ID'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
