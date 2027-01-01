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

use format_atlas\local\cleanup;
use format_atlas\local\course_map;
use format_atlas\local\pulse;
use format_atlas\local\qa;
use format_atlas\local\text;
use stdClass;

/**
 * Prepares a course for the next term and sums up what the last one has shown.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rollover {
    /**
     * Points to improve, the most important first.
     *
     * @param \format_atlas $format Course format.
     * @param int $viewerid Teacher.
     * @return array sections with name, points and weight; questions with title and votes.
     */
    public static function brief(\format_atlas $format, int $viewerid): array {
        $course = $format->get_course();
        $courseid = (int) $course->id;
        $modinfo = get_fast_modinfo($courseid);
        $insights = insights::get($course, $viewerid);
        $result = [];
        foreach (course_map::get($courseid)['sections'] as $id => $data) {
            $signals = $insights['sections'][$id]['signals'];
            $stalled = count($insights['sections'][$id]['stalled']);
            $points = [];
            $weight = 0;
            if ($signals && $signals['dense']) {
                $percent = (int) round(100 * $signals['dense'] / $signals['total']);
                $points[] = get_string('brief_dense', 'format_atlas', $percent);
                $weight += $percent;
            }
            if ($signals && $signals['need_example']) {
                $percent = (int) round(100 * $signals['need_example'] / $signals['total']);
                $points[] = get_string('brief_example', 'format_atlas', $percent);
                $weight += (int) ($percent / 2);
            }
            if ($stalled) {
                $points[] = get_string('brief_stalled', 'format_atlas', $stalled);
                $weight += (int) (100 * $stalled / max(1, count($insights['learners'])));
            }
            if ($data['pace'] !== 'balanced') {
                $points[] = get_string('brief_pace', 'format_atlas', text::minutes($data['minutes']));
                $weight += $data['pace'] === 'overloaded' ? 30 : 15;
            }
            if ($points) {
                $name = $format->get_plain_section_name($modinfo->get_section_info_by_id($id));
                $result[] = ['name' => $name, 'points' => $points, 'weight' => $weight];
            }
        }
        usort($result, fn(array $a, array $b): int => $b['weight'] <=> $a['weight']);
        $questions = qa::most_wanted($course, $viewerid, 10);
        return [
            'sections' => $result,
            'questions' => array_values(array_map(fn(stdClass $row): array => [
                'title' => $row->title, 'votes' => (int) $row->upvotes, 'answer' => (string) $row->resolution_body,
            ], $questions)),
        ];
    }

    /**
     * The same as a Markdown file.
     *
     * @param \format_atlas $format Course format.
     * @param array $brief Points.
     * @return string
     */
    public static function markdown(\format_atlas $format, array $brief): string {
        $lines = [
            '# ' . get_string('brief', 'format_atlas') . ': ' . format_string(
                $format->get_course()->fullname,
                true,
                ['escape' => false]
            ),
        ];
        array_push($lines, '', userdate(time(), get_string('strftimedate', 'core_langconfig')), '');
        foreach ($brief['sections'] as $i => $section) {
            array_push($lines, '## ' . ($i + 1) . '. ' . $section['name'], '');
            foreach ($section['points'] as $point) {
                $lines[] = '- [ ] ' . $point;
            }
            $lines[] = '';
        }
        if ($brief['questions']) {
            array_push($lines, '## ' . get_string('brief_questions', 'format_atlas'), '');
            foreach ($brief['questions'] as $question) {
                $lines[] = '- ' . $question['title'] . ' (' . $question['votes'] . ')';
                if ($question['answer'] !== '') {
                    $lines[] = '  > ' . str_replace("\n", "\n  > ", $question['answer']);
                }
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Moves all dates to a new start and, if wanted, removes the work of the learners of the last term.
     *
     * @param stdClass $course Course.
     * @param int $start New start date.
     * @param bool $clear Whether to remove attempts, submissions, grades and completion.
     * @param int $userid Person who does it.
     * @return array Rows of the report of Moodle: component, item and error.
     */
    public static function run(stdClass $course, int $start, bool $clear, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        \core_php_time_limit::raise(600);
        $data = (object) [
            'id' => $course->id, 'reset_start_date' => $start, 'reset_start_date_old' => $course->startdate,
            'reset_end_date_old' => $course->enddate,
        ];
        if ($clear) {
            $data->reset_completion = 1;
            // The gradebook does not expect a course without any grade item here.
            $data->reset_gradebook_grades = (int) $DB->record_exists('grade_items', ['courseid' => $course->id]);
            $data->reset_events = 1;
            foreach (array_keys(get_fast_modinfo($course)->get_used_module_names()) as $modname) {
                $file = $CFG->dirroot . "/mod/{$modname}/lib.php";
                $function = $modname . '_reset_course_form_defaults';
                if (file_exists($file)) {
                    require_once($file);
                    foreach (function_exists($function) ? (array) $function($course) : [] as $key => $value) {
                        $data->$key = $value;
                    }
                }
            }
        }
        $report = reset_course_userdata($data);
        $shift = $start - (int) $course->startdate;
        self::shift_own($course, $shift);
        if ($clear) {
            self::clear_own((int) $course->id);
        }
        $details = ['days' => intdiv($shift, DAYSECS), 'cleared' => $clear];
        if ($clear) {
            // Written in any case, because confirmations of learners count only from here on.
            audit_log::write((int) $course->id, $userid, 'rollover', 0, $details);
            signoff::reset();
        } else {
            audit_log::add((int) $course->id, $userid, 'rollover', 0, $details);
        }
        rebuild_course_cache((int) $course->id, true);
        return $report;
    }

    /**
     * Moves the dates that only this format knows.
     *
     * @param stdClass $course Course.
     * @param int $shift Seconds.
     */
    private static function shift_own(stdClass $course, int $shift): void {
        global $DB;
        foreach (['timestart', 'timeend'] as $field) {
            $DB->execute(
                "UPDATE {format_atlas_live_sessions} SET {$field} = {$field} + :shift WHERE courseid = :courseid AND {$field} > 0",
                ['shift' => $shift, 'courseid' => $course->id]
            );
        }
        // Recordings belong to the last term.
        $DB->set_field('format_atlas_live_sessions', 'recordingurl', null, ['courseid' => $course->id]);
        $format = \core_courseformat\base::instance($course->id);
        $deadline = (int) $format->get_format_options()['creditdeadline'];
        if ($deadline) {
            $format->update_course_format_options(['creditdeadline' => $deadline + $shift]);
        }
    }

    /**
     * Removes the states of the learners. Answered questions stay, since they help the next group; names are removed.
     *
     * @param int $courseid Course id.
     */
    private static function clear_own(int $courseid): void {
        global $DB;
        foreach (['user_state', 'fsrs_cards', 'pulse_signals'] as $table) {
            $DB->delete_records('format_atlas_' . $table, ['courseid' => $courseid]);
        }
        cleanup::pods('courseid = :courseid', ['courseid' => $courseid]);
        cleanup::threads('courseid = :courseid AND timeresolved = 0', ['courseid' => $courseid]);
        $DB->set_field('format_atlas_qa_threads', 'userid', 0, ['courseid' => $courseid]);
        $DB->set_field_select(
            'format_atlas_qa_threads',
            'groupid',
            0,
            'courseid = :courseid AND groupid > 0',
            ['courseid' => $courseid]
        );
        \format_atlas\local\state::reset();
        \cache::make('format_atlas', 'cohort')->purge();
    }
}
