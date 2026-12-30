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

use context_course;
use core_external\external_api;
use format_atlas\local\features;
use format_atlas\local\habits;
use format_atlas\local\learner;
use format_atlas\local\people;
use format_atlas\local\refresh;
use format_atlas\local\text;

/**
 * Course view of the Moodle App.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mobile {
    /**
     * The course page.
     *
     * The app reads the template as program code. Names and other texts of people are therefore never written into it: they
     * travel as data and the app shows them as text.
     *
     * @param array $args Arguments from the app.
     * @return array
     */
    public static function mobile_course_view(array $args): array {
        global $CFG, $OUTPUT, $USER;
        $args = (object) $args;
        $course = get_course((int) $args->courseid);
        external_api::validate_context(context_course::instance($course->id));
        $format = \core_courseformat\base::instance($course);
        if ($format->get_format() !== 'atlas') {
            throw new \moodle_exception('error_notatlas', 'format_atlas');
        }
        return [
            'templates' => [['id' => 'main', 'html' => $OUTPUT->render_from_template('format_atlas/mobile/course_view', [])]],
            'javascript' => file_get_contents($CFG->dirroot . '/course/format/atlas/mobile/atlas_mobile.js'),
            'otherdata' => ['view' => json_encode(self::view($format, (int) $USER->id))],
            'files' => [],
        ];
    }

    /**
     * Everything the template shows.
     *
     * @param \format_atlas $format Course format.
     * @param int $userid Person.
     * @return array
     */
    private static function view(\format_atlas $format, int $userid): array {
        $course = $format->get_course();
        $courseid = (int) $course->id;
        $learner = learner::for_user($courseid, $userid);
        $islearner = people::is_learner($courseid);
        $next = $learner->next_activity();
        $view = [
            'courseid' => $courseid,
            'islearner' => $islearner,
            'progress' => $learner->course_progress(),
            'next' => $next && $next->url ? [
                'name' => $next->get_formatted_name(['escape' => false]), 'type' => (string) $next->modfullname,
                'url' => $next->url->out(false),
            ] : null,
            'sections' => (object) self::sections($format, $learner),
            'cards' => [],
            'streak' => '',
        ];
        if ($islearner && features::on($course, 'showhabits')) {
            refresh::collect($courseid, $userid);
            foreach (refresh::due($courseid, $userid) as $card) {
                $view['cards'][] = [
                    'id' => (int) $card->id, 'question' => shorten_text($card->questionsummary, 900),
                    'answer' => shorten_text($card->rightanswer, 900),
                ];
            }
            $habits = habits::export($course, $userid);
            $view['streak'] = empty($habits['hasstreak']) ? '' : get_string('streak', 'format_atlas', $habits['streak']);
        }
        return $view;
    }

    /**
     * State and workload by section id.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner.
     * @return array
     */
    private static function sections(\format_atlas $format, learner $learner): array {
        $result = [];
        foreach ($learner->map['sections'] as $id => $data) {
            $section = $learner->modinfo->get_section_info_by_id($id);
            if (!$section || !$format->is_section_visible($section)) {
                continue;
            }
            $progress = $learner->section_progress($id);
            $state = $learner->section_state($id);
            $result[$id] = [
                'state' => $state,
                'statelabel' => $learner->state_label($id),
                'percent' => $progress['percent'],
                'tracked' => $progress['total'] > 0,
                'minutes' => $data['minutes'] ? text::minutes($data['minutes']) : '',
                'classes' => 'atlas-app-state atlas-app-' . $state,
            ];
        }
        return $result;
    }
}
