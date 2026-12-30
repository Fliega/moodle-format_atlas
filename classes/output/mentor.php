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

namespace format_atlas\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use format_atlas\local\course_map;
use format_atlas\local\features;
use format_atlas\local\governance\mentor as access;
use format_atlas\local\habits;
use format_atlas\local\learner;
use format_atlas\local\people;
use moodle_url;

/**
 * Page for parents, advisors and line managers: progress and dates of the people they look after.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mentor implements renderable, templatable {
    /** @var int Courses shown at most. */
    private const COURSES = 20;

    /**
     * Creates the page.
     *
     * @param int $mentorid Person who looks.
     * @param int $userid Learner, 0 for the list. The right to see the learner has been checked.
     */
    public function __construct(
        /** @var int Person who looks. */
        private readonly int $mentorid,
        /** @var int Learner, 0 for the list. */
        private readonly int $userid
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $people = [];
        foreach (access::supervised($this->mentorid) as $user) {
            $people[] = [
                'name' => fullname($user),
                'url' => (new moodle_url('/course/format/atlas/mentor.php', ['userid' => $user->id]))->out(false),
                'active' => (int) $user->id === $this->userid,
            ];
        }
        $data = ['people' => $people, 'haspeople' => (bool) $people];
        if (!$this->userid) {
            return $data;
        }
        $courses = [];
        foreach (enrol_get_users_courses($this->userid, true, 'format, enablecompletion, startdate, enddate') as $course) {
            if ($course->format === 'atlas' && $course->visible && people::is_learner((int) $course->id, $this->userid)) {
                $courses[] = $this->course($course);
            }
        }
        return $data + [
            'learner' => fullname(\core_user::get_user($this->userid, '*', MUST_EXIST)),
            'courses' => array_slice($courses, 0, self::COURSES),
            'hascourses' => (bool) $courses,
        ];
    }

    /**
     * A course of the learner.
     *
     * @param \stdClass $course Course.
     * @return array
     */
    private function course(\stdClass $course): array {
        $courseid = (int) $course->id;
        $format = \core_courseformat\base::instance($course);
        $learner = learner::for_user($courseid, $this->userid);
        $overdue = $soon = $sections = [];
        foreach (array_keys(course_map::get($courseid)['sections']) as $id) {
            $section = $learner->modinfo->get_section_info_by_id($id);
            if (!$section || !$format->is_section_visible($section)) {
                continue;
            }
            $progress = $learner->section_progress($id);
            $state = $learner->section_state($id);
            $sections[] = [
                'name' => $format->get_plain_section_name($section), 'state' => $state,
                'statelabel' => $learner->state_label($id), 'percent' => $progress['percent'],
            ];
            foreach ($learner->cms($id) as $cmid => $cm) {
                $due = $learner->due($cm);
                if (!$due || !$cm->uservisible || $learner->is_done($cmid) || !$learner->map['cms'][$cmid]['tracked']) {
                    continue;
                }
                $entry = [
                    'name' => $cm->get_formatted_name(['escape' => false]), 'time' => $due,
                    'due' => userdate($due, get_string('strftimedateshort', 'core_langconfig')),
                ];
                if ($due < time()) {
                    $overdue[] = $entry;
                } else if ($due < time() + 14 * DAYSECS) {
                    $soon[] = $entry;
                }
            }
        }
        usort($soon, fn(array $a, array $b): int => $a['time'] <=> $b['time']);
        return [
            'name' => format_string($course->fullname, true, ['escape' => false]),
            'progress' => $learner->course_progress(),
            'habits' => features::on($course, 'showhabits') ? habits::export($course, $this->userid) : null,
            'overdue' => $overdue, 'hasoverdue' => (bool) $overdue,
            'soon' => array_slice($soon, 0, 5), 'hassoon' => (bool) $soon,
            'sections' => $sections,
        ];
    }
}
