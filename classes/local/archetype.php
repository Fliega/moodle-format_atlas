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
 * The three kinds of institutions and the defaults that follow from them.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class archetype {
    /** @var string Universities. */
    public const UNIVERSITY = 'university';

    /** @var string Schools. */
    public const K12 = 'k12';

    /** @var string Companies. */
    public const ENTERPRISE = 'enterprise';

    /** @var array Defaults by archetype. */
    private const DEFAULTS = [
        self::UNIVERSITY => ['lens' => 'bento', 'credits' => 'ects', 'featured' => ['bento', 'syllabus']],
        self::K12 => ['lens' => 'focus', 'credits' => 'glh', 'featured' => ['focus', 'skilltree']],
        self::ENTERPRISE => ['lens' => 'bento', 'credits' => 'cpd', 'featured' => ['bento', 'timeline']],
    ];

    /**
     * A known archetype, whatever was stored or restored.
     *
     * @param string $value Stored value.
     * @return string
     */
    public static function clean(string $value): string {
        return isset(self::DEFAULTS[$value]) ? $value : self::UNIVERSITY;
    }

    /**
     * Archetypes with their names.
     *
     * @return string[]
     */
    public static function menu(): array {
        $menu = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $menu[$key] = get_string('archetype_' . $key, 'format_atlas');
        }
        return $menu;
    }

    /**
     * A default of an archetype.
     *
     * @param string $archetype Archetype.
     * @param string $key One of lens, credits and featured.
     * @return string|array
     */
    public static function default(string $archetype, string $key) {
        return self::DEFAULTS[self::clean($archetype)][$key];
    }
}
