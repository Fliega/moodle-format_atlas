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

use format_atlas\local\graph;
use format_atlas\local\learner;
use format_atlas\local\section_meta;

/**
 * Test data for the format.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class format_atlas_generator extends component_generator_base {
    /**
     * Creates a course of this format with completion. Every section has two pages that are finished by hand.
     *
     * @param int $sections Number of sections.
     * @param array $options Values of the course.
     * @return stdClass
     */
    public function create_atlas_course(int $sections = 3, array $options = []): stdClass {
        $course = $this->datagenerator->create_course($options + [
            'fullname' => 'Science A & B', 'format' => 'atlas', 'numsections' => $sections, 'enablecompletion' => 1,
            'startdate' => time() - 7 * DAYSECS,
        ], ['createsections' => true]);
        foreach (range(1, $sections) as $number) {
            foreach (['Reading', 'Practice'] as $name) {
                $this->datagenerator->create_module('page', [
                    'course' => $course->id, 'section' => $number, 'name' => "$name $number",
                    'completion' => COMPLETION_TRACKING_MANUAL,
                    'content' => str_repeat('word ', 400),
                ]);
            }
        }
        return $course;
    }

    /**
     * Id of a section.
     *
     * @param stdClass $course Course.
     * @param int $number Number.
     * @return int
     */
    public function section(stdClass $course, int $number): int {
        return (int) get_fast_modinfo($course)->get_section_info($number)->id;
    }

    /**
     * Marks all activities of a section as done.
     *
     * @param stdClass $course Course.
     * @param int $number Number of the section.
     * @param stdClass $user Person.
     */
    public function finish_section(stdClass $course, int $number, stdClass $user): void {
        $completion = new completion_info($course);
        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->sections[$number] ?? [] as $cmid) {
            $completion->update_state($modinfo->get_cm($cmid), COMPLETION_COMPLETE, $user->id, true);
        }
        self::forget();
    }

    /**
     * Forgets what was worked out in this request, as a new page view would.
     */
    public static function forget(): void {
        graph::reset();
        learner::reset();
        \format_atlas\local\governance\locks::reset();
        \format_atlas\local\governance\signoff::reset();
        \format_atlas\local\live::reset();
        get_fast_modinfo(0, 0, true);
    }

    /**
     * Creates a rule between two sections.
     *
     * @param array $data course (id), source and target (numbers), type, min.
     * @return int
     */
    public function create_rule(array $data): int {
        $course = get_course($data['course']);
        return graph::save(
            (int) $course->id,
            $this->section($course, (int) $data['source']),
            $this->section($course, (int) $data['target']),
            $data['type'] ?? graph::COMPLETION,
            ['min' => $data['min'] ?? 85, 'cmid' => $data['cmid'] ?? 0, 'cohortid' => $data['cohortid'] ?? 0]
        );
    }

    /**
     * Stores the details of a section.
     *
     * @param array $data course (id), section (number) and columns of the table.
     */
    public function create_section_detail(array $data): void {
        $course = get_course($data['course']);
        section_meta::save((int) $course->id, $this->section($course, (int) $data['section']), $data);
    }

    /**
     * Asks a question.
     *
     * @param array $data course (id), section (number), userid, title and body.
     * @return int
     */
    public function create_question(array $data): int {
        $course = get_course($data['course']);
        $section = get_fast_modinfo($course)->get_section_info((int) $data['section']);
        return \format_atlas\local\qa::ask($course, $section, (int) $data['userid'], $data['title'], $data['body'] ?? '');
    }
}
