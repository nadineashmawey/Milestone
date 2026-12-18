<?php

namespace App\Support;

/**
 * A small PDF writer for one table: landscape A4, wrapped cells, the heading repeated and the pages numbered.
 * It uses the fonts every PDF reader has, which cover Western European letters only. Anything else, such as Arabic,
 * prints as "?", so the Reports page points to the CSV for those names.
 */
final class PdfTable
{
    private const WIDTH = 842;

    private const HEIGHT = 595;

    private const MARGIN = 36;

    private const SIZE = 8.5;

    private const LINE = 11;

    /** Helvetica's letter widths for characters 32 to 126, in thousandths of the font size. */
    private const WIDTHS = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
        667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333,
        556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<mixed>>  $rows
     */
    public static function make(string $title, string $subtitle, array $headings, iterable $rows): string
    {
        $headings = array_map(self::encode(...), $headings);
        $table = [];
        foreach ($rows as $row) {
            $table[] = array_map(fn ($cell) => self::encode((string) $cell), array_values($row));
        }
        $columns = self::columns($headings, $table);
        $pages = [];
        $page = '';
        $y = 0.0;
        $start = function () use (&$page, &$y, $title, $subtitle, $headings, $columns) {
            $y = self::HEIGHT - self::MARGIN - 14;
            $page = self::text(self::MARGIN, $y, self::encode($title), 'F2', 15);
            $page .= self::text(self::MARGIN, $y -= 15, self::encode($subtitle), 'F1', 9);
            $y -= 12;
            $page .= self::row($headings, $columns, $y, 'F2');
        };
        $start();
        foreach ($table as $row) {
            if ($y - self::height($row, $columns) < self::MARGIN + 14) {
                $pages[] = $page;
                $start();
            }
            $page .= self::row($row, $columns, $y, 'F1');
        }
        if ($table === []) {
            $page .= self::text(self::MARGIN, $y - 18, 'Nothing to report for these filters.', 'F1', 10);
        }
        $pages[] = $page;

        return self::document($title, $pages);
    }

    /** @return list<float> the width of each column, wide enough for its content where the page allows it */
    private static function columns(array $headings, array $table): array
    {
        $want = [];
        foreach ($headings as $index => $heading) {
            $longest = self::width($heading);
            foreach ($table as $row) {
                $longest = max($longest, self::width($row[$index] ?? ''));
            }
            $want[] = min($longest, 190) + 10;
        }
        $scale = (self::WIDTH - 2 * self::MARGIN) / array_sum($want);

        return array_map(fn ($width) => $width * $scale, $want);
    }

    private static function height(array $row, array $columns): float
    {
        return max(array_map(fn ($cell, $width) => count(self::wrap($cell, $width - 8)), $row, $columns)) * self::LINE + 8;
    }

    private static function row(array $row, array $columns, float &$y, string $font): string
    {
        $height = self::height($row, $columns);
        $x = self::MARGIN;
        $out = '';
        foreach ($row as $index => $cell) {
            foreach (self::wrap($cell, $columns[$index] - 8) as $line => $text) {
                $out .= self::text($x + 2, $y - 4 - self::LINE * ($line + 1) + 2, $text, $font, self::SIZE);
            }
            $x += $columns[$index];
        }
        $y -= $height;

        return $out.sprintf("0.8 G 0.5 w %.2F %.2F m %.2F %.2F l S\n", self::MARGIN, $y, self::WIDTH - self::MARGIN, $y);
    }

    /** @return list<string> */
    private static function wrap(string $text, float $width): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/', trim($text)) ?: [''] as $word) {
            $last = array_key_last($lines);
            $joined = $lines[$last] === '' ? $word : $lines[$last].' '.$word;
            if (self::width($joined) <= $width) {
                $lines[$last] = $joined;

                continue;
            }
            if ($lines[$last] !== '') {
                $lines[] = '';
            }
            // A single word wider than the column is cut into pieces.
            foreach (str_split($word) as $letter) {
                if (self::width(end($lines).$letter) > $width && end($lines) !== '') {
                    $lines[] = '';
                }
                $lines[array_key_last($lines)] .= $letter;
            }
        }

        return $lines;
    }

    private static function width(string $text): float
    {
        $total = 0;
        foreach (count_chars($text, 1) as $code => $count) {
            $total += (self::WIDTHS[$code - 32] ?? 600) * $count;
        }

        return $total * self::SIZE / 1000 * 1.04; // the bold heading is a little wider
    }

    private static function encode(string $text): string
    {
        $previous = mb_substitute_character();
        mb_substitute_character(63);
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        mb_substitute_character($previous);

        return preg_replace('/[\x00-\x1F\x7F]+/', ' ', $encoded);
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private static function text(float $x, float $y, string $text, string $font, float $size): string
    {
        return $text === '' ? '' : sprintf("BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, $x, $y, self::escape($text));
    }

    /** @param list<string> $pages */
    private static function document(string $title, array $pages): string
    {
        $kids = [];
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Title ('.self::escape(self::encode($title)).') /Producer (Milestone) >>',
        ];
        foreach ($pages as $index => $content) {
            $content .= self::text(self::WIDTH - self::MARGIN - 60, self::MARGIN - 12, 'Page '.($index + 1).' of '.count($pages), 'F1', 8);
            $page = 6 + $index * 2;
            $kids[] = $page.' 0 R';
            $objects[$page] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::WIDTH, self::HEIGHT, $page + 1);
            $packed = gzcompress($content);
            $objects[$page + 1] = '<< /Length '.strlen($packed)." /Filter /FlateDecode >>\nstream\n".$packed."\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = '';
        foreach ($objects as $number => $body) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }
        $start = strlen($pdf);
        $count = count($objects) + 1;

        return $pdf."xref\n0 {$count}\n0000000000 65535 f \n{$offsets}trailer\n<< /Size {$count} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }
}
