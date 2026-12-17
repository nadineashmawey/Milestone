<?php

namespace App\Support;

/**
 * The accessibility choices from the Profile page, as attributes on <html>. accessibility.css does the rest.
 */
final class Accessibility
{
    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        $preferences = auth()->user()?->preferences ?? [];

        return array_filter([
            'data-text-size' => in_array($preferences['text_size'] ?? null, ['115', '130'], true) ? $preferences['text_size'] : null,
            'data-contrast' => ($preferences['high_contrast'] ?? false) ? 'high' : null,
            'data-motion' => ($preferences['reduce_motion'] ?? false) ? 'reduced' : null,
        ]);
    }
}
