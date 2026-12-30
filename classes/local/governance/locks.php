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

namespace format_atlas\local\governance;

/**
 * Sections that a master course controls cannot be changed in the courses that receive them.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class locks {
    /** @var array Section ids by course, for this request. */
    private static array $locked = [];

    /** @var bool Whether the synchronisation itself is writing. */
    private static bool $syncing = false;

    /**
     * Sections of a course that came from a master course.
     *
     * @param int $courseid Course id.
     * @return int[]
     */
    public static function sections(int $courseid): array {
        global $DB;
        if (!isset(self::$locked[$courseid])) {
            $sql = "SELECT m.targetid
                      FROM {format_atlas_blueprint_map} m
                      JOIN {format_atlas_blueprint_links} l ON l.id = m.linkid
                     WHERE l.childcourseid = :courseid AND m.itemtype = 'section'";
            self::$locked[$courseid] = array_map('intval', $DB->get_fieldset_sql($sql, ['courseid' => $courseid]));
        }
        return self::$locked[$courseid];
    }

    /**
     * Forgets what was read in this request.
     */
    public static function reset(): void {
        self::$locked = [];
    }

    /**
     * Whether a section may be changed in its course.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return bool
     */
    public static function can_change_section(int $courseid, int $sectionid): bool {
        return self::$syncing || !in_array($sectionid, self::sections($courseid), true);
    }

    /**
     * Stops when a section belongs to a master course.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     */
    public static function require_section_change(int $courseid, int $sectionid): void {
        if (!self::can_change_section($courseid, $sectionid)) {
            throw new \moodle_exception('error_locked', 'format_atlas');
        }
    }

    /**
     * Runs the synchronisation, which may change locked sections.
     *
     * @param callable $work Work to do.
     * @return mixed Result of the work.
     */
    public static function while_syncing(callable $work) {
        $before = self::$syncing;
        self::$syncing = true;
        try {
            return $work();
        } finally {
            self::$syncing = $before;
            self::reset();
        }
    }
}
