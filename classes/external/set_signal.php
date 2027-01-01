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
 * Stores a short signal about a section or an activity.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class set_signal extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id, 0 for the section'),
            'signal' => new external_value(PARAM_ALPHAEXT, 'clear, dense or need_example'),
            'wanted' => new external_value(
                PARAM_BOOL,
                'Whether the signal should be there afterwards, null for the other state than now',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ]);
    }

    /**
     * Stores a short signal about a section or an activity.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $cmid Course module id, 0 for the section.
     * @param string $signal clear, dense or need_example.
     * @param bool|null $wanted Whether the signal should be there afterwards, null for the other state than now.
     * @return string
     */
    public static function execute(int $courseid, int $sectionid, int $cmid, string $signal, ?bool $wanted = null): string {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'cmid' => $cmid, 'signal' => $signal, 'wanted' => $wanted,
        ]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showpulse');
        $section = self::section((int) $course->id, $params['sectionid']);
        if ($params['cmid']) {
            $cm = get_fast_modinfo($course)->cms[$params['cmid']] ?? null;
            $owner = \format_atlas\local\course_map::get((int) $course->id)['cms'][$params['cmid']]['sectionid'] ?? 0;
            if (!$cm || !$cm->uservisible || $owner !== (int) $section->id) {
                throw new \moodle_exception('error_nosection', 'format_atlas');
            }
        }
        return pulse::set(
            (int) $course->id,
            (int) $section->id,
            $params['cmid'],
            (int) $USER->id,
            $params['signal'],
            $params['wanted']
        );
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_ALPHAEXT, 'Signal that is stored now, empty when it was taken back');
    }
}
