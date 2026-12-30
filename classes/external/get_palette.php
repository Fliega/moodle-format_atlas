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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use format_atlas\local\learner;
use format_atlas\local\palette;

/**
 * Returns everything that the command search of a course can find.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_palette extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['courseid' => new external_value(PARAM_INT, 'Course id')]);
    }

    /**
     * Collects the entries.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function execute(int $courseid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        [$course, $context] = self::course($params['courseid']);
        $learner = learner::for_user((int) $course->id, (int) $USER->id);
        return palette::entries(\core_courseformat\base::instance($course), $learner, $context);
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'label' => new external_value(PARAM_RAW, 'Text of the entry, not escaped'),
            'group' => new external_value(PARAM_RAW, 'Kind of entry'),
            'hint' => new external_value(PARAM_RAW, 'More text, not escaped'),
            'url' => new external_value(PARAM_RAW, 'Address, empty for an action'),
            'action' => new external_value(PARAM_ALPHANUMEXT, 'Action of the page, empty for an address'),
            'value' => new external_value(PARAM_RAW, 'Value of the action'),
        ]));
    }
}
