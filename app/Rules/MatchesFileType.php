<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * FR-76: the file has to be what its name says. An empty file, a program renamed to .pdf and an Office file with macros
 * are refused. It looks at how the file starts, because the name and the type a browser sends can both be changed.
 */
class MatchesFileType implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return; // the "file" rule reports this
        }
        if ($value->getSize() === 0) {
            $fail('This file is empty. Choose the finished file.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $start = (string) file_get_contents($value->getRealPath(), length: 1024);
        $zip = str_starts_with($start, "PK\x03\x04") || str_starts_with($start, "PK\x05\x06");
        $matches = match ($extension) {
            'pdf' => str_contains($start, '%PDF-'),
            'docx', 'xlsx', 'pptx', 'zip' => $zip,
            'png' => str_starts_with($start, "\x89PNG"),
            'jpg', 'jpeg' => str_starts_with($start, "\xFF\xD8\xFF"),
            // Text has no zero bytes, except the UTF-16 text Excel and Notepad can save.
            'txt', 'csv' => ! str_contains($start, "\0") || str_starts_with($start, "\xFF\xFE") || str_starts_with($start, "\xFE\xFF"),
            default => true,
        };
        if (! $matches) {
            $fail('This isn’t a real '.strtoupper($extension).' file, or it’s damaged. Export it again and choose the new file.');

            return;
        }
        if (in_array($extension, ['docx', 'xlsx', 'pptx'], true) && str_contains((string) file_get_contents($value->getRealPath()), 'vbaProject.bin')) {
            $fail('This file has macros. Save it without macros and choose the new file.');
        }
    }
}
