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
use format_atlas\local\pacing;

/**
 * Workload of the sections, read again after every change while editing.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_pacing extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['courseid' => new external_value(PARAM_INT, 'Course id')]);
    }

    /**
     * Returns the workload.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function execute(int $courseid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        [$course] = self::course($params['courseid'], 'moodle/course:update');
        $data = pacing::export(\core_courseformat\base::instance($course));
        $sections = array_map(
            fn(array $section): array => array_intersect_key($section, array_flip(['id', 'minutes', 'pace', 'pacelabel'])),
            $data['sections']
        );
        return ['html' => self::output()->render_from_template('format_atlas/local/pacing', $data), 'sections' => $sections];
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'Bar as HTML'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Section id'),
                'minutes' => new external_value(PARAM_TEXT, 'Workload as text'),
                'pace' => new external_value(PARAM_ALPHA, 'balanced, heavy or overloaded'),
                'pacelabel' => new external_value(PARAM_TEXT, 'The same as text'),
            ])),
        ]);
    }
}
