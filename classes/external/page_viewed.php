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
use format_atlas\local\reader;

/**
 * Notes that a page was read in the focus view, with the same event and completion as opening it.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_viewed extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Notes the visit.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @return bool Whether the activity is done now.
     */
    public static function execute(int $courseid, int $cmid): bool {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'cmid' => $cmid]);
        [$course] = self::course($params['courseid']);
        $cm = get_fast_modinfo($course)->cms[$params['cmid']] ?? null;
        if (!$cm || !$cm->uservisible) {
            throw new \moodle_exception('error_nosection', 'format_atlas');
        }
        require_capability('mod/page:view', \context_module::instance($cm->id));
        reader::viewed($course, $cm);
        learner::reset();
        return learner::for_user((int) $course->id, (int) $USER->id)->is_done((int) $cm->id);
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_BOOL, 'Whether the activity is done now');
    }
}
