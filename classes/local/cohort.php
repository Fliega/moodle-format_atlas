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

use cache;

/**
 * Figures about the class as a whole. None is shown for fewer than five people.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cohort {
    /**
     * Middle progress of the learners whom a person may see.
     *
     * @param \stdClass $course Course.
     * @param int $userid Person who looks.
     * @return int|null Percent, null when there are too few people or nothing to do.
     */
    public static function median(\stdClass $course, int $userid): ?int {
        $scope = people::is_limited($course, $userid) ? people::own_groups((int) $course->id, $userid) : ['all'];
        $key = 'median' . $course->id . '_' . md5(implode('-', $scope ?: ['none']));
        $cache = cache::make('format_atlas', 'cohort');
        $stored = $cache->get($key);
        if (!is_array($stored)) {
            $stored = ['value' => self::calculate($course, people::learners($course, $userid))];
            $cache->set($key, $stored);
        }
        return $stored['value'];
    }

    /**
     * Works the middle progress out.
     *
     * @param \stdClass $course Course.
     * @param int[] $learners Learners.
     * @return int|null
     */
    private static function calculate(\stdClass $course, array $learners): ?int {
        if (count($learners) < people::MINIMUM) {
            return null;
        }
        $cms = self::tracked((int) $course->id);
        if (!$cms) {
            return null;
        }
        $done = self::done_counts($cms, (int) $course->id);
        $values = array_map(fn(int $id): int => $done[$id] ?? 0, $learners);
        sort($values);
        $middle = intdiv(count($values), 2);
        $median = count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
        return (int) floor(100 * $median / count($cms));
    }

    /**
     * Tracked activities of the sections that are visible to learners in general.
     *
     * @param int $courseid Course id.
     * @return int[] Course module ids.
     */
    public static function tracked(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid, -1);
        $map = course_map::get($courseid);
        $cmids = [];
        foreach ($map['sections'] as $section) {
            foreach ($section['cmids'] as $cmid) {
                if ($map['cms'][$cmid]['tracked'] && $modinfo->get_cm($cmid)->visible) {
                    $cmids[] = $cmid;
                }
            }
        }
        return $cmids;
    }

    /**
     * How many of the given activities each person has done.
     *
     * @param int[] $cmids Course module ids.
     * @param int $courseid Course id.
     * @return int[] By user id.
     */
    public static function done_counts(array $cmids, int $courseid): array {
        global $DB;
        if (!$cmids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        $sql = "SELECT c.userid, COUNT(c.id) AS done
                  FROM {course_modules_completion} c
                 WHERE c.coursemoduleid {$insql} AND c.completionstate IN (:complete, :pass)
              GROUP BY c.userid";
        $params += ['complete' => COMPLETION_COMPLETE, 'pass' => COMPLETION_COMPLETE_PASS];
        return array_map('intval', $DB->get_records_sql_menu($sql, $params));
    }
}
