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
use format_atlas\local\ai\copilot;
use format_atlas\local\catchup;
use format_atlas\local\learner;

/**
 * Writes a summary of what the learner missed, with the AI provider of the site.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class write_catchup extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ]);
    }

    /**
     * Writes a summary of what the learner missed, with the AI provider of the site.
     *
     * @param int $courseid Course id.
     * @return string
     */
    public static function execute(int $courseid): string {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        global $USER;
        [$course, $context] = self::as_learner($params['courseid']);
        $learner = learner::for_user((int) $course->id, (int) $USER->id);
        $data = catchup::export(\core_courseformat\base::instance($course), $learner);
        if (!$data || !copilot::is_ready($context, (int) $USER->id)) {
            throw new \moodle_exception('error_ai', 'format_atlas');
        }
        $next = $learner->next_activity();
        $facts = catchup::facts($data, $next ? $next->get_formatted_name(['escape' => false]) : '');
        \core\session\manager::write_close();
        $answer = copilot::catch_up($context, (int) $USER->id, $facts);
        if ($answer === '') {
            throw new \moodle_exception('error_ai', 'format_atlas');
        }
        return $answer;
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_RAW, 'Plain text');
    }
}
