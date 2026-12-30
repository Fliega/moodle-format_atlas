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
 * Reading aids that a person switches on once for all courses, on every device.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class comfort {
    /** @var string Name of the preference. */
    public const PREFERENCE = 'format_atlas_comfort';

    /** @var string[] Known aids. */
    public const OPTIONS = ['dyslexia', 'tunnel', 'ruler', 'stillness', 'contrast'];

    /**
     * Keeps known aids only.
     *
     * @param mixed $value Comma separated list.
     * @return string
     */
    public static function clean($value): string {
        $wanted = is_string($value) ? explode(',', $value) : [];
        return implode(',', array_values(array_intersect(self::OPTIONS, $wanted)));
    }

    /**
     * Aids of the person who is signed in.
     *
     * @return string[]
     */
    public static function active(): array {
        $value = self::clean(get_user_preferences(self::PREFERENCE, ''));
        return $value === '' ? [] : explode(',', $value);
    }

    /**
     * Data for the menu and the classes of the page.
     *
     * @return array
     */
    public static function export(): array {
        $active = self::active();
        return [
            'classes' => implode(' ', array_map(fn(string $aid): string => 'udl-' . $aid, $active)),
            'options' => array_map(fn(string $aid): array => [
                'key' => $aid,
                'label' => get_string('comfort_' . $aid, 'format_atlas'),
                'hint' => get_string('comfort_' . $aid . '_hint', 'format_atlas'),
                'active' => in_array($aid, $active, true),
            ], self::OPTIONS),
        ];
    }
}
