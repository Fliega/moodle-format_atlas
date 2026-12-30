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
use format_atlas\local\features;
use format_atlas\local\qa;

/**
 * Asks a question about a section.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ask_question extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'title' => new external_value(PARAM_RAW, 'Question'),
            'body' => new external_value(PARAM_RAW, 'Details', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Asks a question about a section.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param string $title Question.
     * @param string $body Details.
     * @return int
     */
    public static function execute(int $courseid, int $sectionid, string $title, string $body = ''): int {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'title' => $title, 'body' => $body,
        ]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showqa');
        $section = self::section((int) $course->id, $params['sectionid']);
        return qa::ask($course, $section, (int) $USER->id, $params['title'], $params['body']);
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_INT, 'Id of the question');
    }
}
