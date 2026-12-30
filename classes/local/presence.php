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

use stdClass;

/**
 * How many people study a section at this moment. Counts only those who have agreed, and shows no names.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presence {
    /** @var int Seconds after which somebody no longer counts. */
    private const WINDOW = 180;

    /**
     * Agrees to be counted, or takes it back.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param bool $agrees Whether the person agrees.
     */
    public static function set(int $courseid, int $userid, bool $agrees): void {
        state::set($courseid, $userid, ['presence_optin' => (int) $agrees, 'presence_sectionid' => 0]);
    }

    /**
     * Others who study a section now.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Person who looks.
     * @return int
     */
    public static function others(stdClass $course, int $sectionid, int $userid): int {
        global $DB;
        $params = [
            'courseid' => $course->id, 'sectionid' => $sectionid, 'userid' => $userid, 'since' => time() - self::WINDOW,
        ];
        $where = 's.courseid = :courseid AND s.presence_sectionid = :sectionid AND s.presence_optin = 1'
            . ' AND s.userid <> :userid AND s.last_beat > :since';
        if (people::is_limited($course, $userid)) {
            [$insql, $more] = $DB->get_in_or_equal(
                people::own_groups((int) $course->id, $userid) ?: [-1],
                SQL_PARAMS_NAMED,
                'here'
            );
            $where .= " AND s.userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid {$insql})";
            $params += $more;
        }
        return $DB->count_records_sql("SELECT COUNT(s.id) FROM {format_atlas_user_state} s WHERE {$where}", $params);
    }

    /**
     * Data for the templates.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Person who looks.
     * @return array|null Null when the course does not use it.
     */
    public static function export(stdClass $course, int $sectionid, int $userid): ?array {
        if (!features::on($course, 'showpresence')) {
            return null;
        }
        $agrees = (bool) state::get((int) $course->id, $userid)->presence_optin;
        // Who wants to see others is counted as well.
        $others = $agrees ? self::others($course, $sectionid, $userid) : 0;
        return ['agrees' => $agrees, 'others' => $others, 'dots' => array_fill(0, min(8, $others), true), 'alone' => !$others];
    }
}
