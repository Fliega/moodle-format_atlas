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
 * Credit systems and how many hours of work stand for one credit.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class credits {
    /** @var array Hours of work per credit. */
    public const HOURS = ['ects' => 25.0, 'carnegie' => 45.0, 'cats' => 10.0, 'glh' => 1.0, 'cpd' => 1.0, 'ceu' => 10.0];

    /**
     * Credit systems with their names. The first entry follows the archetype.
     *
     * @return string[]
     */
    public static function menu(): array {
        $menu = ['' => get_string('creditframework_auto', 'format_atlas')];
        foreach (array_keys(self::HOURS) as $key) {
            $menu[$key] = get_string('credit_' . $key, 'format_atlas');
        }
        return $menu;
    }

    /**
     * Credit system of a course.
     *
     * @param array $options Format options of the course.
     * @return string
     */
    public static function framework(array $options): string {
        $framework = (string) ($options['creditframework'] ?? '');
        return isset(self::HOURS[$framework]) ? $framework : archetype::default($options['archetype'] ?? '', 'credits');
    }

    /**
     * Credits for an amount of work.
     *
     * @param int $minutes Minutes of work.
     * @param string $framework Credit system.
     * @return float
     */
    public static function from_minutes(int $minutes, string $framework): float {
        return round($minutes / 60 / (self::HOURS[$framework] ?? 25.0), 2);
    }

    /**
     * Text such as "1.5 ECTS".
     *
     * @param float $value Credits.
     * @param string $framework Credit system.
     * @return string
     */
    public static function format(float $value, string $framework): string {
        return format_float($value, 2, true, true) . ' ' . get_string('creditshort_' . $framework, 'format_atlas');
    }
}
