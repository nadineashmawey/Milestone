<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Writes an iCalendar (.ics) file, RFC 5545.
 */
final class CalendarFile
{
    /**
     * @param  list<array{uid: string, title: string, description: string, at: CarbonImmutable, url: string}>  $events
     */
    public static function build(array $events): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'milestone';
        $stamp = CarbonImmutable::now('UTC')->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Milestone//Deadlines//EN', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:Milestone deadlines'];

        foreach ($events as $event) {
            $at = $event['at']->utc()->format('Ymd\THis\Z');
            // The same UID on every download, so importing again updates the event instead of copying it.
            array_push($lines, 'BEGIN:VEVENT', 'UID:'.$event['uid'].'@'.$host, 'DTSTAMP:'.$stamp, 'DTSTART:'.$at, 'DTEND:'.$at,
                'SUMMARY:'.self::text($event['title']), 'DESCRIPTION:'.self::text($event['description']), 'URL:'.$event['url'],
                'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::text($event['title']), 'TRIGGER:-P1D', 'END:VALARM', 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /** Lines are at most 75 bytes; longer ones continue after a line break and a space. */
    private static function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$parts, $line]);
    }
}
