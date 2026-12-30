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
use format_atlas\local\refresh;

/**
 * Stores how well a question was remembered.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review_card extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'id' => new external_value(PARAM_INT, 'Id of the card'),
            'rating' => new external_value(PARAM_INT, 'From 1 for forgotten to 4 for easy'),
        ]);
    }

    /**
     * Stores how well a question was remembered.
     *
     * @param int $courseid Course id.
     * @param int $id Id of the card.
     * @param int $rating From 1 for forgotten to 4 for easy.
     * @return int
     */
    public static function execute(int $courseid, int $id, int $rating): int {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'id' => $id, 'rating' => $rating,
        ]);
        global $USER;
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showhabits');
        if ($params['rating'] < 1 || $params['rating'] > 4) {
            throw new \invalid_parameter_exception('Ratings go from 1 to 4');
        }
        return refresh::review($course, (int) $USER->id, $params['id'], $params['rating']);
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_value(PARAM_INT, 'Days until the question comes back');
    }
}
