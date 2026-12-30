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
use format_atlas\local\governance\signoff;

/**
 * Confirms that the learner has read and understood a section.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class confirm_section extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
        ]);
    }

    /**
     * Confirms that the learner has read and understood a section.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return array
     */
    public static function execute(int $courseid, int $sectionid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'sectionid' => $sectionid]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        $section = self::section((int) $course->id, $params['sectionid']);
        signoff::confirm((int) $course->id, (int) $section->id, (int) $USER->id);
        $data = signoff::export((int) $course->id, (int) $section->id, (int) $USER->id);
        return ['html' => self::output()->render_from_template('format_atlas/local/signoff', $data)];
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return self::html_result();
    }
}
