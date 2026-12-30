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
use format_atlas\local\live;

/**
 * Starts or stops the timer of a live session.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_timer extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'minutes' => new external_value(PARAM_INT, 'Minutes, 0 to stop'),
            'label' => new external_value(PARAM_RAW, 'What the timer is for'),
        ]);
    }

    /**
     * Starts or stops the timer of a live session.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $minutes Minutes, 0 to stop.
     * @param string $label What the timer is for.
     * @return bool
     */
    public static function execute(int $courseid, int $sectionid, int $minutes, string $label): bool {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'minutes' => $minutes, 'label' => $label,
        ]);
        [$course] = self::course($params['courseid'], 'format/atlas:resolveqa');
        $section = self::section((int) $course->id, $params['sectionid']);
        live::set_timer((int) $course->id, (int) $section->id, $params['minutes'], $params['label']);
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
