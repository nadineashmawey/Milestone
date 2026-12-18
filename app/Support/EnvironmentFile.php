<?php

namespace App\Support;

use RuntimeException;

/** Saves settings in .env, as `php artisan key:generate` does. Values already there are replaced; other lines stay as they are. */
final class EnvironmentFile
{
    /** @param array<string, string> $values */
    public static function save(array $values): void
    {
        $path = app()->environmentFilePath();
        $text = is_file($path) ? file_get_contents($path) : false;
        if ($text === false) {
            throw new RuntimeException('The .env file can’t be read.');
        }
        $end = str_contains($text, "\r\n") ? "\r\n" : "\n";
        foreach ($values as $name => $value) {
            if (! preg_match('/^[A-Za-z0-9._+\/=-]*$/', $value)) {
                throw new RuntimeException($name.' has characters that .env can’t hold.');
            }
            $count = 0;
            $text = preg_replace_callback('/^'.preg_quote($name, '/').'=[^\r\n]*/m', fn () => $name.'="'.$value.'"', $text, 1, $count);
            if (! $count) {
                $text = rtrim($text, "\r\n").$end.$name.'="'.$value.'"'.$end;
            }
        }
        if (file_put_contents($path, $text, LOCK_EX) === false) {
            throw new RuntimeException('The .env file can’t be written.');
        }
    }
}
