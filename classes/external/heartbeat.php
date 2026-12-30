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
use format_atlas\local\habits;
use format_atlas\local\state;

/**
 * Adds study time while somebody studies.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class heartbeat extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section that is being studied'),
        ]);
    }

    /**
     * Adds study time while somebody studies.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section that is being studied.
     * @return int
     */
    public static function execute(int $courseid, int $sectionid): int {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'sectionid' => $sectionid]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        $section = self::section((int) $course->id, $params['sectionid']);
        return (int) habits::beat($course, (int) $USER->id, (int) $section->id)->verified_seat_secs;
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_INT, 'Study time in seconds');
    }
}
