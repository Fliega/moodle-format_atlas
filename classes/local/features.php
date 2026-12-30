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
 * Which parts of the format are switched on, for the site and for a course.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class features {
    /** @var int[] Switches of the site with their defaults. */
    public const SITE = [
        'enablesocial' => 1,
        'enablehabits' => 1,
        'enablepulse' => 1,
        'enableai' => 1,
        'enableaudit' => 1,
    ];

    /** @var string[] Switches of a course. */
    public const COURSE = ['showqa', 'showpods', 'showpresence', 'showhabits', 'showteams', 'showpulse', 'auditlog'];

    /** @var string[] The site switch that a course switch depends on. */
    private const DEPENDS = [
        'showqa' => 'enablesocial',
        'showpods' => 'enablesocial',
        'showpresence' => 'enablesocial',
        'showhabits' => 'enablehabits',
        'showteams' => 'enablehabits',
        'showpulse' => 'enablepulse',
        'auditlog' => 'enableaudit',
    ];

    /** @var string[] Course switches that are off until a teacher wants them. */
    private const OPTIN = ['showpresence', 'showteams', 'auditlog'];

    /**
     * Default of a course switch.
     *
     * @param string $name Switch.
     * @return int
     */
    public static function default(string $name): int {
        return (int) !in_array($name, self::OPTIN, true);
    }

    /**
     * Whether a site switch is on.
     *
     * @param string $name Switch.
     * @return bool
     */
    public static function site(string $name): bool {
        $value = get_config('format_atlas', $name);
        return (bool) ($value === false ? self::SITE[$name] : $value);
    }

    /**
     * Whether a part is on in a course.
     *
     * @param int|\stdClass $course Course or its id.
     * @param string $name Switch of the course.
     * @return bool
     */
    public static function on($course, string $name): bool {
        if (!self::site(self::DEPENDS[$name])) {
            return false;
        }
        $options = \core_courseformat\base::instance($course)->get_format_options();
        return !empty($options[$name]);
    }

    /**
     * Stops when a part is off in a course.
     *
     * @param int|\stdClass $course Course or its id.
     * @param string $name Switch of the course.
     */
    public static function require($course, string $name): void {
        if (!self::on($course, $name)) {
            throw new \moodle_exception('error_featureoff', 'format_atlas');
        }
    }
}
