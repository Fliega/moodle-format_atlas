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
use format_atlas\local\pulse;

/**
 * Stores what is still unclear before a live session.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_muddiest extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'note' => new external_value(PARAM_RAW, 'What is unclear, empty to take it back'),
        ]);
    }

    /**
     * Stores what is still unclear before a live session.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param string $note What is unclear, empty to take it back.
     * @return bool
     */
    public static function execute(int $courseid, int $sectionid, string $note): bool {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'note' => $note,
        ]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showpulse');
        $section = self::section((int) $course->id, $params['sectionid']);
        pulse::set_muddiest((int) $course->id, (int) $section->id, (int) $USER->id, $params['note']);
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
