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
use format_atlas\local\habits;

/**
 * Counts a finished brain refresh as a study day and gives a shield at the weekend.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class finish_refresh extends base {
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
     * Counts a finished brain refresh as a study day and gives a shield at the weekend.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function execute(int $courseid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        global $DB, $USER;
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showhabits');
        // Only counts when cards were really reviewed in the last minutes.
        $select = 'courseid = :courseid AND userid = :userid AND last_review > :since AND reps > 1';
        $since = ['courseid' => $course->id, 'userid' => $USER->id, 'since' => time() - 15 * MINSECS];
        $shield = false;
        if ($DB->record_exists_select('format_atlas_fsrs_cards', $select, $since)) {
            habits::studied($course, (int) $USER->id);
            $shield = habits::earn_shield($course, (int) $USER->id);
        }
        $data = habits::export($course, (int) $USER->id) + ['newshield' => $shield];
        return ['html' => self::output()->render_from_template('format_atlas/local/refresh_done', $data)];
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
