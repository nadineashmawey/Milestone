<?php

namespace App\Support;

/**
 * Applies the date and time format people pick on their Profile. Pages write the default pattern, as in
 * $due->display('D, M j · g:i A'), and this turns it into the viewer's own.
 */
final class DateDisplay
{
    public static function pattern(string $pattern): string
    {
        $preferences = self::preferences();

        if (($preferences['time_format'] ?? '12h') === '24h') {
            $pattern = str_replace('g:i A', 'H:i', $pattern);
        }

        return match ($preferences['date_format'] ?? 'M j, Y') {
            'j M Y' => str_replace(['M j, Y', 'M j', 'F j'], ['j M Y', 'j M', 'j F'], $pattern),
            'Y-m-d' => str_replace(['M j, Y', 'M j'], 'Y-m-d', $pattern),
            default => $pattern,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function preferences(): array
    {
        if ($user = auth()->user()) {
            return $user->preferences ?? [];
        }

        // The demo account that stands in when nobody is signed in: looked up once per request.
        $attributes = request()->attributes;
        if (! $attributes->has('display_preferences')) {
            $attributes->set('display_preferences', CurrentUser::get()?->preferences ?? []);
        }

        return $attributes->get('display_preferences');
    }
}
