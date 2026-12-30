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

use cm_info;
use course_modinfo;

/**
 * Progress of one person in a course, read with a fixed number of queries.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner {
    /** @var self[] Instances of this request. */
    private static array $instances = [];

    /** @var array Map of the course. */
    public readonly array $map;

    /** @var course_modinfo Course as the person sees it. */
    public readonly course_modinfo $modinfo;

    /** @var array Completion state and time by course module id. */
    protected array $completion = [];

    /** @var array|null Grades in percent by course module id, null before they are read. */
    protected ?array $grades = null;

    /** @var array Progress by section id. */
    private array $progress = [];

    /**
     * Reads the completion of a person.
     *
     * @param int $courseid Course.
     * @param int $userid Person.
     */
    protected function __construct(
        /** @var int Course id. */
        public readonly int $courseid,
        /** @var int Person. */
        public readonly int $userid
    ) {
        $this->modinfo = get_fast_modinfo($courseid, $userid);
        $this->map = course_map::get($courseid);
        $this->load_completion();
    }

    /**
     * Progress of a person.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return self
     */
    public static function for_user(int $courseid, int $userid): self {
        $key = "$courseid-$userid";
        if (!isset(self::$instances[$key])) {
            if (count(self::$instances) > 20) {
                self::$instances = [];
            }
            self::$instances[$key] = new self($courseid, $userid);
        }
        return self::$instances[$key];
    }

    /**
     * Forgets what was read in this request.
     */
    public static function reset(): void {
        self::$instances = [];
    }

    /**
     * Reads the completion states.
     */
    protected function load_completion(): void {
        global $DB;
        $sql = "SELECT c.coursemoduleid, c.completionstate, c.timemodified
                  FROM {course_modules_completion} c
                  JOIN {course_modules} cm ON cm.id = c.coursemoduleid
                 WHERE cm.course = :courseid AND c.userid = :userid";
        foreach ($DB->get_records_sql($sql, ['courseid' => $this->courseid, 'userid' => $this->userid]) as $record) {
            $this->completion[(int) $record->coursemoduleid] = [(int) $record->completionstate, (int) $record->timemodified];
        }
    }

    /**
     * Whether an activity is done.
     *
     * @param int $cmid Course module id.
     * @return bool
     */
    public function is_done(int $cmid): bool {
        return in_array($this->completion[$cmid][0] ?? 0, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
    }

    /**
     * When an activity was done, 0 when it is not.
     *
     * @param int $cmid Course module id.
     * @return int
     */
    public function done_time(int $cmid): int {
        return $this->is_done($cmid) ? $this->completion[$cmid][1] : 0;
    }

    /**
     * Activities of a section that the person can see.
     *
     * @param int $sectionid Section id.
     * @return cm_info[] By course module id.
     */
    public function cms(int $sectionid): array {
        $cms = [];
        foreach ($this->map['sections'][$sectionid]['cmids'] ?? [] as $cmid) {
            $cm = $this->modinfo->cms[$cmid] ?? null;
            if ($cm && !$cm->deletioninprogress && $cm->is_visible_on_course_page()) {
                $cms[$cmid] = $cm;
            }
        }
        return $cms;
    }

    /**
     * How many tracked activities of a section are done. Activities the person cannot see at all do not count.
     *
     * @param int $sectionid Section id.
     * @return array done, total, percent, minutesleft.
     */
    public function section_progress(int $sectionid): array {
        if (isset($this->progress[$sectionid])) {
            return $this->progress[$sectionid];
        }
        $done = $total = $left = 0;
        $exempt = $this->is_exempt($sectionid);
        foreach (array_keys($this->cms($sectionid)) as $cmid) {
            $cm = $this->map['cms'][$cmid];
            $isdone = $this->is_done($cmid) || ($exempt && !$cm['mandatory']);
            if ($cm['tracked']) {
                $total++;
                $done += (int) $isdone;
            }
            $left += $isdone ? 0 : $cm['minutes'];
        }
        return $this->progress[$sectionid] = [
            'done' => $done,
            'total' => $total,
            'percent' => $total ? (int) floor(100 * $done / $total) : 0,
            'minutesleft' => $left,
        ];
    }

    /**
     * Progress in the whole course.
     *
     * @return array done, total and percent.
     */
    public function course_progress(): array {
        $done = $total = 0;
        foreach (array_keys($this->map['sections']) as $sectionid) {
            $progress = $this->section_progress($sectionid);
            $done += $progress['done'];
            $total += $progress['total'];
        }
        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) floor(100 * $done / $total) : 0];
    }

    /**
     * Grades that the person may see, in percent of the highest grade.
     *
     * @return float[] By course module id.
     */
    public function grades(): array {
        global $CFG, $DB;
        if ($this->grades !== null) {
            return $this->grades;
        }
        require_once($CFG->libdir . '/gradelib.php');
        $this->grades = [];
        $items = \grade_item::fetch_all(['courseid' => $this->courseid, 'itemtype' => 'mod']) ?: [];
        $sql = "SELECT g.*
                  FROM {grade_grades} g
                  JOIN {grade_items} i ON i.id = g.itemid
                 WHERE i.courseid = :courseid AND i.itemtype = 'mod' AND g.userid = :userid";
        $byitem = [];
        foreach ($DB->get_records_sql($sql, ['courseid' => $this->courseid, 'userid' => $this->userid]) as $record) {
            $byitem[$record->itemid] = new \grade_grade($record, false);
        }
        $instances = $this->modinfo->get_instances();
        foreach ($items as $item) {
            $cm = $instances[$item->itemmodule][$item->iteminstance] ?? null;
            $grade = $byitem[$item->id] ?? null;
            if (!$cm || !$grade || $grade->finalgrade === null || (int) $item->itemnumber !== 0) {
                continue;
            }
            $grade->grade_item = $item;
            $range = (float) $item->grademax - (float) $item->grademin;
            if ($range > 0 && !$grade->is_hidden()) {
                $percent = 100 * ((float) $grade->finalgrade - (float) $item->grademin) / $range;
                $this->grades[(int) $cm->id] = max(0, min(100, $percent));
            }
        }
        return $this->grades;
    }

    /**
     * Grade of an activity in percent, null when there is none or it is hidden.
     *
     * @param int $cmid Course module id.
     * @return float|null
     */
    public function grade_percent(int $cmid): ?float {
        return $this->grades()[$cmid] ?? null;
    }

    /**
     * Whether the person tested out of a section.
     *
     * @param int $sectionid Section id.
     * @return bool
     */
    public function is_exempt(int $sectionid): bool {
        $section = $this->map['sections'][$sectionid] ?? null;
        if (!$section || !$section['testoutcmid'] || $section['testoutmin'] <= 0) {
            return false;
        }
        return ($this->grade_percent($section['testoutcmid']) ?? -1) >= $section['testoutmin'];
    }

    /**
     * Probability that the person has mastered a section, null without any graded work.
     *
     * @param int $sectionid Section id.
     * @return float|null From 0 to 1.
     */
    public function mastery(int $sectionid): ?float {
        return engine\mastery::vector($this->courseid, $this->userid)[$sectionid] ?? null;
    }

    /**
     * State of a section: locked, mastered, active or open.
     *
     * @param int $sectionid Section id.
     * @return string
     */
    public function section_state(int $sectionid): string {
        $section = $this->modinfo->get_section_info_by_id($sectionid);
        if (!$section || !$section->uservisible) {
            return 'locked';
        }
        $progress = $this->section_progress($sectionid);
        $mastery = $this->mastery($sectionid);
        $complete = $progress['total'] > 0 && $progress['done'] === $progress['total'];
        if ($this->is_exempt($sectionid) || ($complete && $mastery !== null && $mastery >= engine\bkt_mastery::MASTERED)) {
            return 'mastered';
        }
        if ($complete && $mastery === null) {
            return 'done';
        }
        if (!$progress['total'] && $mastery !== null && $mastery >= engine\bkt_mastery::MASTERED) {
            return 'mastered';
        }
        return $progress['done'] > 0 || $mastery !== null ? 'active' : 'open';
    }

    /**
     * Word for the state of a section.
     *
     * @param int $sectionid Section id.
     * @return string
     */
    public function state_label(int $sectionid): string {
        $state = $this->section_state($sectionid);
        $progress = $this->section_progress($sectionid);
        if ($this->is_exempt($sectionid)) {
            $state = 'exempt';
        } else if ($state === 'active' && $progress['total'] > 0 && $progress['done'] === $progress['total']) {
            $state = 'practise';
        }
        return get_string('state_' . $state, 'format_atlas');
    }

    /**
     * The next activity to do.
     *
     * @param int $after Look behind this activity first.
     * @return cm_info|null
     */
    public function next_activity(int $after = 0): ?cm_info {
        $first = null;
        $passed = !$after;
        foreach (array_keys($this->map['sections']) as $sectionid) {
            $exempt = $this->is_exempt($sectionid);
            foreach ($this->cms($sectionid) as $cmid => $cm) {
                $info = $this->map['cms'][$cmid];
                $open = $info['tracked'] && !$this->is_done($cmid) && $cm->uservisible && (!$exempt || $info['mandatory']);
                if ($open && $cm->url && $cmid !== $after) {
                    if ($passed) {
                        return $cm;
                    }
                    $first ??= $cm;
                }
                $passed = $passed || $cmid === $after;
            }
        }
        return $first;
    }

    /**
     * Date by which an activity is due for the person, 0 without one.
     *
     * @param cm_info $cm Course module.
     * @return int
     */
    public function due(cm_info $cm): int {
        $dates = [];
        foreach (\core\activity_dates::get_dates_for_module($cm, $this->userid) as $date) {
            $dates[$date['dataid'] ?? ''] = (int) $date['timestamp'];
        }
        foreach (['duedate', 'timeclose', 'timedue', 'deadline'] as $key) {
            if (!empty($dates[$key])) {
                return $dates[$key];
            }
        }
        return (int) $cm->completionexpected;
    }
}
