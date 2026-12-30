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

namespace format_atlas\external;

use core_external\external_description;
use core_external\external_function_parameters;
use core_external\external_value;
use format_atlas\local\learner;
use format_atlas\local\lenses;
use format_atlas\local\people;
use format_atlas\local\preview;
use format_atlas\local\state;
use format_atlas\output\course_page;

/**
 * Returns a view of a course and remembers it as the one used last.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_lens extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'lens' => new external_value(PARAM_ALPHANUMEXT, 'Key of the view'),
            'cmid' => new external_value(PARAM_INT, 'Activity for the focus view, 0 for the next one', VALUE_DEFAULT, 0),
            'preview' => new external_value(PARAM_ALPHA, 'Kind of invented learner, for teachers', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Renders the view.
     *
     * @param int $courseid Course id.
     * @param string $lens View.
     * @param int $cmid Activity for the focus view.
     * @param string $preview Kind of invented learner.
     * @return array
     */
    public static function execute(int $courseid, string $lens, int $cmid = 0, string $preview = ''): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'lens' => $lens, 'cmid' => $cmid, 'preview' => $preview]
        );
        [$course] = self::course($params['courseid']);
        if (!isset(lenses::all()[$params['lens']])) {
            throw new \invalid_parameter_exception('Unknown view');
        }
        $mode = course_page::preview_mode($params['preview']);
        if ($mode) {
            self::course((int) $course->id, 'format/atlas:viewanalytics');
            $learner = new preview((int) $course->id, (int) $USER->id, $mode);
        } else {
            $learner = learner::for_user((int) $course->id, (int) $USER->id);
            if (people::is_learner((int) $course->id)) {
                state::set((int) $course->id, (int) $USER->id, ['active_lens' => $params['lens']]);
            }
        }
        $format = \core_courseformat\base::instance($course);
        return ['html' => course_page::render_lens($format, $learner, $params['lens'], $params['cmid'], self::output())];
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return self::html_result();
    }
}
