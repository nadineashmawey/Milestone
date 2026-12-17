<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['uploaded_by', 'type', 'original_name', 'stored_path', 'status', 'processed_count', 'accepted_count', 'skipped_count', 'rejected_count', 'conflict_count', 'confirmed_at'])]
class CsvImport extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(CsvImportRow::class);
    }
}
