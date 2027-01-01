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

use format_atlas\local\cohort;
use format_atlas\local\course_map;
use format_atlas\local\people;
use format_atlas\local\pulse;
use stdClass;

/**
 * Who has stopped and where: figures for the teachers of a course, from a handful of queries for any number of learners.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class insights {
    /** @var int Days without progress after which somebody counts as stopped. */
    public const STALLED_DAYS = 4;

    /** @var int Score from which a learner is shown as at risk. */
    public const RISK = 60;

    /**
     * Figures of all learners that a teacher may see.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher.
     * @param int $groupid Only this group, 0 for all.
     * @return array learners by id and sections by id.
     */
    public static function get(stdClass $course, int $viewerid, int $groupid = 0): array {
        $courseid = (int) $course->id;
        $ids = people::learners($course, $viewerid, $groupid);
        $cms = cohort::tracked($courseid);
        $map = course_map::get($courseid);
        $sections = [];
        foreach ($cms as $cmid) {
            $sections[$map['cms'][$cmid]['sectionid']][] = $cmid;
        }
        $overdue = self::past_due($courseid, $cms);
        $facts = self::facts($courseid, $cms, $overdue);
        $visits = self::visits($courseid);
        // Whoever must not see grades gets neither the average nor a risk that is made of it.
        $seesgrades = has_capability('moodle/grade:viewall', \context_course::instance($courseid), $viewerid);
        $grades = $seesgrades ? self::grades($courseid) : [];
        $learners = [];
        foreach ($ids as $id) {
            $done = $facts[$id]['done'] ?? [];
            $learners[$id] = [
                'id' => $id,
                'percent' => $cms ? (int) floor(100 * count($done) / count($cms)) : 0,
                'overdue' => count($overdue) - count(array_intersect_key($done, array_flip($overdue))),
                'lastdone' => $facts[$id]['last'] ?? 0,
                'lastvisit' => $visits[$id] ?? 0,
                'grade' => $grades[$id] ?? null,
                'section' => self::current($sections, $done),
            ];
            $learners[$id]['stalled'] = self::is_stalled($learners[$id]);
            $learners[$id]['risk'] = self::risk($learners[$id], count($overdue));
        }
        return ['learners' => $learners, 'sections' => self::sections($course, $viewerid, $learners, array_keys($map['sections']))];
    }

    /**
     * Tracked activities whose date is over. Personal extensions are not looked at.
     *
     * @param int $courseid Course id.
     * @param int[] $cms Course module ids.
     * @return int[]
     */
    private static function past_due(int $courseid, array $cms): array {
        $modinfo = get_fast_modinfo($courseid, -1);
        $past = [];
        foreach ($cms as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $custom = is_array($cm->customdata) ? $cm->customdata : [];
            $due = (int) ($custom['duedate'] ?? 0) ?: ((int) ($custom['timeclose'] ?? 0) ?: (int) $cm->completionexpected);
            if ($due && $due < time()) {
                $past[] = $cmid;
            }
        }
        return $past;
    }

    /**
     * What everybody has done.
     *
     * @param int $courseid Course id.
     * @param int[] $cms Tracked activities.
     * @return array done and last by person.
     */
    private static function facts(int $courseid, array $cms): array {
        global $DB;
        if (!$cms) {
            return [];
        }
        $sql = "SELECT c.id, c.userid, c.coursemoduleid, c.timemodified
                  FROM {course_modules_completion} c
                  JOIN {course_modules} cm ON cm.id = c.coursemoduleid
                 WHERE cm.course = :courseid AND c.completionstate IN (:complete, :pass)";
        $params = ['courseid' => $courseid, 'complete' => COMPLETION_COMPLETE, 'pass' => COMPLETION_COMPLETE_PASS];
        $wanted = array_flip($cms);
        $facts = [];
        $rows = $DB->get_recordset_sql($sql, $params);
        foreach ($rows as $row) {
            if (isset($wanted[$row->coursemoduleid])) {
                $facts[$row->userid]['done'][(int) $row->coursemoduleid] = true;
                $facts[$row->userid]['last'] = max($facts[$row->userid]['last'] ?? 0, (int) $row->timemodified);
            }
        }
        $rows->close();
        return $facts;
    }

    /**
     * Last visits to the course.
     *
     * @param int $courseid Course id.
     * @return int[] Times by person.
     */
    private static function visits(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_records_menu('user_lastaccess', ['courseid' => $courseid], '', 'userid, timeaccess'));
    }

    /**
     * Average result of the graded activities in percent.
     *
     * @param int $courseid Course id.
     * @return float[] By person.
     */
    private static function grades(int $courseid): array {
        global $DB;
        $sql = "SELECT g.userid, AVG((g.finalgrade - i.grademin) / (i.grademax - i.grademin)) AS share
                  FROM {grade_grades} g
                  JOIN {grade_items} i ON i.id = g.itemid
                 WHERE i.courseid = :courseid AND i.itemtype = 'mod' AND i.gradetype = :value AND i.grademax > i.grademin
                       AND g.finalgrade IS NOT NULL
              GROUP BY g.userid";
        return array_map(
            fn($share): float => 100 * (float) $share,
            $DB->get_records_sql_menu($sql, ['courseid' => $courseid, 'value' => 1])
        );
    }

    /**
     * First section with something left to do.
     *
     * @param array $sections Activities by section.
     * @param array $done Finished activities as keys.
     * @return int 0 when everything is done.
     */
    private static function current(array $sections, array $done): int {
        foreach ($sections as $sectionid => $cmids) {
            foreach ($cmids as $cmid) {
                if (!isset($done[$cmid])) {
                    return $sectionid;
                }
            }
        }
        return 0;
    }

    /**
     * Whether somebody has begun and then stopped.
     *
     * @param array $learner Figures.
     * @return bool
     */
    private static function is_stalled(array $learner): bool {
        return $learner['section'] && $learner['lastdone'] && $learner['lastdone'] < time() - self::STALLED_DAYS * DAYSECS;
    }

    /**
     * Risk from 0 to 100: 40 points for absence, 35 for overdue work and 25 for low results.
     *
     * @param array $learner Figures.
     * @param int $pastdue Number of activities whose date is over.
     * @return int
     */
    public static function risk(array $learner, int $pastdue): int {
        $last = max($learner['lastvisit'], $learner['lastdone']);
        $days = $last ? (time() - $last) / DAYSECS : 14;
        $risk = 40 * min(1, max(0, $days - 3) / 11);
        $risk += $pastdue ? 35 * $learner['overdue'] / $pastdue : 0;
        $risk += $learner['grade'] === null ? 0 : 25 * min(1, max(0, 70 - $learner['grade']) / 40);
        return $learner['section'] ? (int) round($risk) : 0;
    }

    /**
     * Figures by section.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher.
     * @param array $learners Figures by learner.
     * @param int[] $sectionids Sections.
     * @return array here, stalled (ids of people) and signals by section.
     */
    private static function sections(stdClass $course, int $viewerid, array $learners, array $sectionids): array {
        $signals = pulse::totals($course, $viewerid);
        $result = [];
        foreach ($sectionids as $id) {
            $result[$id] = ['here' => 0, 'stalled' => [], 'signals' => $signals[$id] ?? null];
        }
        foreach ($learners as $id => $learner) {
            if (isset($result[$learner['section']])) {
                $result[$learner['section']]['here']++;
                if ($learner['stalled']) {
                    $result[$learner['section']]['stalled'][] = $id;
                }
            }
        }
        return $result;
    }

    /**
     * Section where most learners have stopped, remembered for ten minutes.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher.
     * @return array|null sectionid and count.
     */
    public static function bottleneck(stdClass $course, int $viewerid): ?array {
        $scope = people::is_limited($course, $viewerid) ? implode('-', people::own_groups((int) $course->id, $viewerid)) : 'all';
        $cache = \cache::make('format_atlas', 'cohort');
        $key = 'stop' . $course->id . '_' . md5($scope);
        $stored = $cache->get($key);
        if (!is_array($stored)) {
            $stored = ['sectionid' => 0, 'count' => 0];
            foreach (self::get($course, $viewerid)['sections'] as $id => $section) {
                if (count($section['stalled']) > $stored['count']) {
                    $stored = ['sectionid' => $id, 'count' => count($section['stalled'])];
                }
            }
            $cache->set($key, $stored);
        }
        return $stored['count'] ? $stored : null;
    }
}
