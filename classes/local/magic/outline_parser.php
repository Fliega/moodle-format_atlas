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

use format_atlas\local\section_meta;
use format_atlas\local\text;

/**
 * Reads a course outline written as plain text: sections, durations and activities.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class outline_parser {
    /** @var int Sections read at most. */
    public const MAX_SECTIONS = 60;

    /** @var int Activities per section at most. */
    public const MAX_ACTIVITIES = 20;

    /** @var int Longest outline in characters. */
    public const MAX_LENGTH = 60000;

    /** @var string Words that start a section in common languages. */
    private const HEADINGS = 'week|module|unit|lesson|chapter|part|section|topic|session|day|quest'
        . '|woche|modul|einheit|lektion|kapitel|teil|thema|tag|semaine|unité|chapitre|partie|séance'
        . '|semana|módulo|unidad|tema|settimana';

    /** @var string[] Kinds of activities with the words that name them. The first match counts. */
    private const KINDS = [
        'quiz' => 'quiz|test|exam|midterm|final exam|prüfung|klausur|examen|contrôle',
        'forum' => 'discuss|discussion|forum|debate|diskussion|débat|debate',
        'assign' => 'assignment|essay|report|homework|hand in|submission|project|worksheet'
            . '|aufgabe|bericht|hausaufgabe|devoir|tarea|entrega',
        'url' => 'https?:\/\/',
    ];

    /** @var string[] Uses of a section with the words that name them. */
    private const ROLES = [
        'lab' => 'lab|laboratory|labor|praktikum|laboratoire|laboratorio',
        'seminar' => 'seminar|colloquium|séminaire',
        'assessment' => 'exam|midterm|assessment|prüfung|klausur|examen',
        'project' => 'project|capstone|projekt|projet|proyecto',
        'policy' => 'policy|compliance|regulation|gdpr|iso|sop|richtlinie',
        'practice' => 'exercise|practice|tutorial|workshop|übung|exercices|práctica',
    ];

    /**
     * Reads an outline.
     *
     * @param string $outline Text.
     * @return array Sections with name, minutes, role, outcomes and activities (modname, name, minutes and url).
     */
    public static function parse(string $outline): array {
        $lines = self::lines(\core_text::substr(fix_utf8($outline), 0, self::MAX_LENGTH));
        $sections = [];
        foreach ($lines as $line) {
            if ($line['heading']) {
                if (count($sections) >= self::MAX_SECTIONS) {
                    break;
                }
                $sections[] = self::section($line['text']);
                continue;
            }
            $last = count($sections) - 1;
            if ($last < 0) {
                continue;
            }
            if (
                preg_match(
                    '/^(?:learning )?(?:outcomes?|objectives?|goals?|lernziele?|objectifs?)\s*:\s*(.+)$/iu',
                    $line['text'],
                    $match
                )
            ) {
                $sections[$last]['outcomes'] = trim($sections[$last]['outcomes'] . "\n" . $match[1]);
            } else if (count($sections[$last]['activities']) < self::MAX_ACTIVITIES) {
                $activity = self::activity($line['text']);
                if ($activity['name'] !== '') {
                    $sections[$last]['activities'][] = $activity;
                }
            }
        }
        return array_values(array_filter($sections, fn(array $section): bool => $section['name'] !== ''));
    }

    /**
     * Splits the text into lines and finds out which of them start a section.
     *
     * @param string $outline Text.
     * @return array Lines with text and heading.
     */
    private static function lines(string $outline): array {
        $lines = [];
        foreach (preg_split('/\R/u', $outline) ?: [] as $raw) {
            $raw = str_replace("\t", '    ', $raw);
            $content = trim($raw);
            if ($content === '' || preg_match('/^[-=_*#]+$/', $content)) {
                continue;
            }
            $hash = (bool) preg_match('/^#{1,6}\s/', $content);
            $bullet = !$hash && preg_match('/^(?:[-*+•–▪◦‣]|[a-z]\))\s+/u', $content);
            $word = preg_match('/^(?:[-*+•–#]+\s*)?(?:' . self::HEADINGS . ')\s*\d+/iu', $content);
            $number = preg_match('/^\d{1,2}[.):]\s+/', $content);
            $clean = trim(preg_replace('/^(?:#{1,6}|[-*+•–▪◦‣]|[a-z]\))\s+/u', '', $content) ?? '', " \t*_");
            $lines[] = [
                'text' => $clean,
                'indent' => strlen($raw) - strlen(ltrim($raw)),
                'strong' => $word || $hash,
                'number' => (bool) $number,
                'bullet' => (bool) $bullet,
                'heading' => false,
            ];
        }
        return self::mark_headings($lines);
    }

    /**
     * Marks the lines that start a section, by the clearest sign the text uses.
     *
     * @param array $lines Lines.
     * @return array
     */
    private static function mark_headings(array $lines): array {
        if (!$lines) {
            return [];
        }
        $least = min(array_column($lines, 'indent'));
        if (in_array(true, array_column($lines, 'strong'), true)) {
            $is = fn(array $line): bool => $line['strong'];
        } else if (in_array(true, array_column($lines, 'number'), true)) {
            $is = fn(array $line): bool => $line['number'] && $line['indent'] === $least;
        } else if (in_array(false, array_column($lines, 'bullet'), true)) {
            $is = fn(array $line): bool => !$line['bullet'] && $line['indent'] === $least;
        } else {
            $is = fn(array $line): bool => $line['indent'] === $least;
        }
        return array_map(fn(array $line): array => ['heading' => $is($line)] + $line, $lines);
    }

    /**
     * Reads the first line of a section.
     *
     * @param string $line Line.
     * @return array
     */
    private static function section(string $line): array {
        [$name, $minutes] = self::duration($line);
        $name = preg_replace('/^\d{1,2}[.):]\s+/', '', $name) ?? $name;
        $pattern = '/^(?:' . self::HEADINGS . ')\s*\d+\s*(?:[:.)–—-]+\s*)?(.+)$/iu';
        if (preg_match($pattern, $name, $match)) {
            $name = $match[1];
        }
        return [
            // A dash without a duration behind it is no part of the name.
            'name' => preg_replace('/\s+[-–—:]+$/u', '', text::plain($name, 200)) ?? '',
            'minutes' => $minutes,
            'role' => self::role($name),
            'outcomes' => '',
            'activities' => [],
        ];
    }

    /**
     * What a section is for, judged by its name.
     *
     * @param string $name Name.
     * @return string One of the roles, or an empty text.
     */
    public static function role(string $name): string {
        foreach (self::ROLES as $role => $words) {
            if (preg_match('/(?<!\p{L})(?:' . $words . ')(?!\p{L})/iu', $name)) {
                return in_array($role, section_meta::ROLES, true) ? $role : '';
            }
        }
        return '';
    }

    /**
     * Reads the line of an activity.
     *
     * @param string $line Line.
     * @return array
     */
    private static function activity(string $line): array {
        [$name, $minutes] = self::duration($line);
        $modname = 'page';
        foreach (self::KINDS as $kind => $words) {
            if (preg_match('/(?<!\p{L})(?:' . $words . ')/iu', $name)) {
                $modname = $kind;
                break;
            }
        }
        $url = '';
        if (preg_match('~https?://\S+~i', $name, $match)) {
            $url = text::url(rtrim($match[0], ').,;'));
            $modname = $url === '' ? 'page' : 'url';
            $name = trim(str_replace($match[0], '', $name), " \t:-–()");
            $name = $name === '' ? (string) parse_url($url, PHP_URL_HOST) : $name;
        }
        return ['modname' => $modname, 'name' => text::plain($name, 200), 'minutes' => $minutes, 'url' => $url];
    }

    /**
     * Takes a duration such as "45m", "1.5 h", "1h 30" or "(20 min)" from the end of a line.
     *
     * @param string $line Line.
     * @return array Rest of the line and minutes, null without a duration.
     */
    public static function duration(string $line): array {
        $hours = '(?:h|hrs?|hours?|std|stunden?|heures?|horas?)';
        $minutes = '(?:m|mins?|minutes?|minuten|minutos)';
        $lead = '(?:\s*[-–—:,|]\s*|\s+|\s*[(\[]\s*)';
        $end = '\s*[)\]]?\s*$';
        if (
            preg_match(
                "/^(.*?){$lead}(\\d{1,2}(?:[.,]\\d+)?)\\s*{$hours}(?:\\s*(\\d{1,2})\\s*{$minutes}?)?{$end}/iu",
                $line,
                $match
            )
        ) {
            $value = (float) str_replace(',', '.', $match[2]) * 60 + (int) ($match[3] ?? 0);
        } else if (preg_match("/^(.*?){$lead}(\\d{1,4})\\s*{$minutes}{$end}/iu", $line, $match)) {
            $value = (float) $match[2];
        } else {
            return [$line, null];
        }
        return [rtrim($match[1], " \t-–—:,|(["), (int) round($value)];
    }

    /**
     * Writes sections as an outline that this class reads again.
     *
     * @param array $sections Sections.
     * @return string
     */
    public static function write(array $sections): string {
        $lines = [];
        foreach ($sections as $section) {
            $lines[] = '# ' . $section['name'] . (empty($section['minutes']) ? '' : " - {$section['minutes']} min");
            foreach (array_filter(explode("\n", (string) ($section['outcomes'] ?? ''))) as $outcome) {
                $lines[] = 'Outcomes: ' . $outcome;
            }
            foreach ($section['activities'] ?? [] as $activity) {
                $link = empty($activity['url']) ? '' : ' ' . $activity['url'];
                $lines[] = '- ' . $activity['name'] . $link . (empty($activity['minutes']) ? '' : " - {$activity['minutes']} min");
            }
            $lines[] = '';
        }
        return trim(implode("\n", $lines));
    }
}
