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
use format_atlas\local\cleanup;
use format_atlas\local\qa;

/**
 * Deletes a question. Learners can delete their own ones as long as nobody has answered.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delete_question extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'id' => new external_value(PARAM_INT, 'Id of the question'),
        ]);
    }

    /**
     * Deletes a question. Learners can delete their own ones as long as nobody has answered.
     *
     * @param int $courseid Course id.
     * @param int $id Id of the question.
     * @return bool
     */
    public static function execute(int $courseid, int $id): bool {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'id' => $id]);
        global $USER;
        [$course, $context] = self::course($params['courseid']);
        $thread = qa::get($course, $params['id'], (int) $USER->id);
        $isown = (int) $thread->userid === (int) $USER->id && !$thread->timeresolved;
        if (!$isown) {
            require_capability('format/atlas:resolveqa', $context);
        }
        cleanup::threads('id = :id', ['id' => $thread->id]);
        return true;
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_BOOL, 'Always true');
    }
}
