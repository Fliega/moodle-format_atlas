<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace format_atlas\local\magic;

use format_atlas\local\text;
use stored_file;

/**
 * Takes the text out of an uploaded syllabus, on this server and without any other service.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class file_reader {
    /** @var int Largest file in bytes. */
    public const MAX_BYTES = 10485760;

    /** @var int Largest unpacked document in bytes. */
    private const MAX_XML = 20971520;

    /** @var int Seconds that reading a PDF may take. */
    private const SECONDS = 20;

    /**
     * Kinds of files that can be read here. PDF needs Ghostscript.
     *
     * @return string[] Extensions.
     */
    public static function types(): array {
        $types = ['.txt', '.md'];
        if (class_exists(\ZipArchive::class)) {
            $types[] = '.docx';
        }
        if (self::ghostscript() !== '') {
            $types[] = '.pdf';
        }
        return $types;
    }

    /**
     * Path of Ghostscript, or an empty text.
     *
     * @return string
     */
    private static function ghostscript(): string {
        global $CFG;
        $path = (string) ($CFG->pathtogs ?? '');
        return $path !== '' && is_executable($path) ? $path : '';
    }

    /**
     * Text of a file.
     *
     * @param stored_file $file File.
     * @return string Plain text, empty when there is none.
     */
    public static function read(stored_file $file): string {
        if ($file->get_filesize() > self::MAX_BYTES) {
            return '';
        }
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!in_array('.' . $extension, self::types(), true)) {
            return '';
        }
        $content = match ($extension) {
            'docx' => self::docx($file),
            'pdf' => self::pdf($file),
            default => $file->get_content(),
        };
        return \core_text::substr(fix_utf8($content), 0, outline_parser::MAX_LENGTH);
    }

    /**
     * Text of a Word document. Headings and lists keep their level, which the outline needs.
     *
     * @param stored_file $file File.
     * @return string
     */
    private static function docx(stored_file $file): string {
        $path = $file->copy_content_to_temp();
        $zip = new \ZipArchive();
        if (!$path || $zip->open($path) !== true) {
            return '';
        }
        $stat = $zip->statName('word/document.xml');
        $xml = $stat && $stat['size'] <= self::MAX_XML ? (string) $zip->getFromName('word/document.xml', self::MAX_XML) : '';
        $zip->close();
        @unlink($path);
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false) {
            return '';
        }
        $lines = [];
        foreach (explode('</w:p>', $xml) as $paragraph) {
            $line = preg_replace('~<w:(?:tab|br)\b[^>]*/>~', ' ', $paragraph) ?? '';
            preg_match_all('~<w:t(?:\s[^>]*)?>([^<]*)</w:t>~', $line, $matches);
            $line = trim(html_entity_decode(implode('', $matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if ($line === '') {
                continue;
            }
            if (preg_match('~<w:pStyle w:val="(?:Heading|berschrift|Titre|Ttulo)[12]"~i', $paragraph)) {
                $line = '# ' . $line;
            } else if (str_contains($paragraph, '<w:numPr>')) {
                $line = '- ' . $line;
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /**
     * Text of a PDF.
     *
     * @param stored_file $file File.
     * @return string
     */
    private static function pdf(stored_file $file): string {
        $folder = make_request_directory();
        $file->copy_content_to("{$folder}/in.pdf");
        $command = [
            self::ghostscript(), '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dLastPage=60', '-sDEVICE=txtwrite',
            "-sOutputFile={$folder}/out.txt", "{$folder}/in.pdf",
        ];
        $process = proc_open($command, [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, $folder);
        if (!is_resource($process)) {
            return '';
        }
        $end = time() + self::SECONDS;
        while (proc_get_status($process)['running']) {
            if (time() > $end) {
                proc_terminate($process, 9);
                break;
            }
            usleep(50000);
        }
        proc_close($process);
        $content = is_readable("{$folder}/out.txt") ? (string) file_get_contents(
            "{$folder}/out.txt",
            false,
            null,
            0,
            self::MAX_BYTES
        ) : '';
        $lines = array_map(fn(string $line): string => rtrim($line), preg_split('/\R/', fix_utf8($content)) ?: []);
        // Page numbers such as "7", "- 7 -", "7 / 12" or "Page 7 of 12" are no part of an outline.
        $lines = array_filter($lines, fn(string $line): bool => !preg_match(
            '~^\s*(?:\p{L}+\.?\s+)?\d+\s*(?:/|of|von|de|sur|di)\s*\d+\s*$|^\s*[-–]?\s*\d+\s*[-–]?\s*$~iu',
            $line
        ));
        // Every page starts with the same margin, which says nothing about the structure.
        $margins = array_map(fn(string $line): int => strlen($line) - strlen(ltrim($line)), array_filter($lines, 'strlen'));
        $margin = $margins ? min($margins) : 0;
        return implode("\n", array_map(fn(string $line): string => substr($line, $margin), $lines));
    }
}
