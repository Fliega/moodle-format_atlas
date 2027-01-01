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

namespace format_atlas\local;

/**
 * Small helpers for texts and amounts of time.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text {
    /**
     * Plain text of limited length. Removes tags but keeps signs such as "p<0.05".
     *
     * @param string $value Text.
     * @param int $length Longest length in characters.
     * @return string
     */
    public static function plain(string $value, int $length): string {
        $value = fix_utf8($value);
        do {
            $before = $value;
            $value = preg_replace('~<(?=[a-z/!?])[^<>]*>~i', '', $value) ?? '';
        } while ($value !== $before);
        $value = trim(preg_replace('/[^\S\n]+/u', ' ', $value) ?? '');
        return \core_text::substr($value, 0, $length);
    }

    /**
     * Shortens a plain text. The function of Moodle reads it as HTML and loses what follows a sign such as "<".
     *
     * @param string $value Plain text.
     * @param int $length Longest length in characters.
     * @return string
     */
    public static function shorten(string $value, int $length): string {
        return \core_text::strlen($value) > $length ? rtrim(\core_text::substr($value, 0, $length - 3)) . '...' : $value;
    }

    /**
     * Text such as "45 min" or "2 h 10 min".
     *
     * @param int $minutes Minutes.
     * @return string
     */
    public static function minutes(int $minutes): string {
        if ($minutes < 60) {
            return get_string('minutesshort', 'format_atlas', $minutes);
        }
        $parts = (object) ['h' => intdiv($minutes, 60), 'm' => $minutes % 60];
        return get_string($parts->m ? 'hoursminutesshort' : 'hoursshort', 'format_atlas', $parts);
    }

    /**
     * Percent as text in the language of the person.
     *
     * @param float $value Percent.
     * @return string
     */
    public static function percent(float $value): string {
        return get_string('percentvalue', 'format_atlas', format_float($value, 1, true, true));
    }

    /**
     * A web address that may be shown as a link, or an empty text.
     *
     * @param string $value Address.
     * @return string
     */
    public static function url(string $value): string {
        $value = trim($value);
        return preg_match('~^https?://~i', $value) ? (string) clean_param($value, PARAM_URL) : '';
    }
}
