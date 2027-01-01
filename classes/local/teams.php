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
 * Progress of the course groups side by side, without names of people.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teams {
    /**
     * Groups with their average progress, the highest first.
     *
     * @param stdClass $course Course.
     * @param int $userid Person who looks.
     * @return array name, percent and mine.
     */
    public static function export(stdClass $course, int $userid): array {
        if (!features::on($course, 'showteams')) {
            return [];
        }
        $own = people::own_groups((int) $course->id, $userid);
        $limited = people::is_limited($course, $userid);
        $result = [];
        foreach (self::figures((int) $course->id) as $groupid => $team) {
            if (!$limited || in_array($groupid, $own, true)) {
                $result[] = [
                    'name' => format_string($team['name'], true, [
                        'context' => \context_course::instance($course->id), 'escape' => false,
                    ]),
                    'percent' => $team['percent'],
                    'mine' => in_array($groupid, $own, true),
                ];
            }
        }
        return $result;
    }

    /**
     * Average progress of all groups that are large enough.
     *
     * @param int $courseid Course id.
     * @return array name and percent by group id.
     */
    private static function figures(int $courseid): array {
        global $DB;
        $cache = \cache::make('format_atlas', 'cohort');
        $stored = $cache->get('teams' . $courseid);
        if (is_array($stored)) {
            return $stored;
        }
        $cms = cohort::tracked($courseid);
        $done = cohort::done_counts($cms, $courseid);
        [$enrolled, $params] = get_enrolled_sql(\context_course::instance($courseid), 'format/atlas:participate', 0, true);
        $sql = "SELECT gm.id, gm.groupid, gm.userid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                  JOIN ({$enrolled}) e ON e.id = gm.userid
                 WHERE g.courseid = :courseid AND g.visibility = :visible AND g.participation = 1";
        $members = [];
        foreach ($DB->get_records_sql($sql, $params + ['courseid' => $courseid, 'visible' => GROUPS_VISIBILITY_ALL]) as $row) {
            $members[(int) $row->groupid][] = $done[$row->userid] ?? 0;
        }
        $groups = groups_get_all_groups($courseid);
        $figures = [];
        foreach ($members as $groupid => $values) {
            if ($cms && count($values) >= people::MINIMUM && isset($groups[$groupid])) {
                $figures[$groupid] = [
                    'name' => $groups[$groupid]->name,
                    'percent' => (int) floor(100 * array_sum($values) / count($values) / count($cms)),
                ];
            }
        }
        uasort($figures, fn(array $a, array $b): int => $b['percent'] <=> $a['percent']);
        $cache->set('teams' . $courseid, $figures);
        return $figures;
    }
}
