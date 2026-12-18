<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use XMLReader;
use ZipArchive;

/** Reads the plain text of an uploaded document (FR-108). The messages are written for the professor to read. */
final class TextExtractor
{
    public const TYPES = ['pdf', 'docx', 'txt', 'md'];

    /** A small .docx can unpack to something huge; this is far more text than any course document holds. */
    private const MAX_XML = 30 * 1024 * 1024;

    private const MAX_CHARACTERS = 1_500_000;

    public function read(string $content, string $fileName): string
    {
        $text = match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'pdf' => $this->onDisk($content, $this->pdf(...)),
            'docx' => $this->onDisk($content, $this->docx(...)),
            'txt', 'md' => mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252'),
            default => throw new RuntimeException('This type of file can’t be read.'),
        };
        $text = trim(preg_replace(['/\r\n?/', '/[^\P{C}\n\f\t]+/u', '/[ \t]+/', '/\n{3,}/'], ["\n", '', ' ', "\n\n"], Str::replaceStart("\xEF\xBB\xBF", '', $text)) ?? '');
        if (mb_strlen($text) < 20) {
            throw new RuntimeException('No text was found. A scanned document needs its text recognised first.');
        }

        return mb_substr($text, 0, self::MAX_CHARACTERS);
    }

    private function onDisk(string $content, callable $read): string
    {
        File::ensureDirectoryExists(storage_path('app/private/assistant'));
        $path = storage_path('app/private/assistant/'.Str::uuid());
        File::put($path, $content);
        try {
            return $read($path);
        } finally {
            File::delete($path);
        }
    }

    /** Pages are separated by a form feed, which becomes the page number in references. */
    private function pdf(string $path): string
    {
        try {
            $result = Process::timeout(60)->run([config('assistant.pdftotext'), '-enc', 'UTF-8', $path, '-']);
        } catch (Throwable) {
            $result = null;
        }
        if (! $result?->successful()) {
            throw new RuntimeException('This PDF couldn’t be read. Try a Word or text version, or ask the Admin to check PDF support.');
        }

        return $result->output();
    }

    private function docx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This Word file is damaged or isn’t a .docx.');
        }
        $info = $zip->statName('word/document.xml');
        $xml = $info && $info['size'] <= self::MAX_XML ? $zip->getFromName('word/document.xml') : false;
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('This Word file couldn’t be read.');
        }
        $reader = new XMLReader;
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $text = '';
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                $text .= match ($reader->name) {
                    'w:t' => $reader->readString(), 'w:tab' => ' ', 'w:br' => "\n", default => '',
                };
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->name === 'w:p') {
                $text .= "\n\n";
            }
        }
        $reader->close();

        return $text;
    }
}
