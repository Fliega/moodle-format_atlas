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
use format_atlas\local\engine\self_healer;
use format_atlas\local\qa;

/**
 * Improves a section that many learners find too dense: splits it or pins the best answer.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class heal_section extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'action' => new external_value(PARAM_ALPHAEXT, 'split or pin'),
        ]);
    }

    /**
     * Improves a section that many learners find too dense: splits it or pins the best answer.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param string $action split or pin.
     * @return bool
     */
    public static function execute(int $courseid, int $sectionid, string $action): bool {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'action' => $action,
        ]);
        global $USER;
        [$course, $context] = self::course($params['courseid'], 'format/atlas:viewanalytics');
        $section = self::section((int) $course->id, $params['sectionid']);
        if ($params['action'] === 'split') {
            foreach (['format/atlas:usepowertools', 'moodle/course:update', 'moodle/course:manageactivities'] as $capability) {
                require_capability($capability, $context);
            }
            self_healer::split($course, (int) $section->id);
            return true;
        }
        require_capability('format/atlas:resolveqa', $context);
        $threadid = qa::best_resolved($course, (int) $section->id, (int) $USER->id);
        if ($params['action'] !== 'pin' || !$threadid) {
            throw new \moodle_exception('error_noquestion', 'format_atlas');
        }
        qa::pin(qa::get($course, $threadid, (int) $USER->id));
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
