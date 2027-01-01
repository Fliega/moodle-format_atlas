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
use format_atlas\local\features;
use format_atlas\local\refresh;
use format_atlas\local\text;

/**
 * Questions for a brain refresh.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_cards extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionid' => new external_value(PARAM_INT, 'Section id, 0 for the whole course', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns questions that are due.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id, 0 for the whole course.
     * @return array
     */
    public static function execute(int $courseid, int $sectionid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'sectionid' => $sectionid]);
        [$course] = self::as_learner($params['courseid']);
        features::require($course, 'showhabits');
        refresh::collect((int) $course->id, (int) $USER->id);
        $format = \core_courseformat\base::instance($course);
        $modinfo = get_fast_modinfo($course);
        $cards = [];
        foreach (refresh::due((int) $course->id, (int) $USER->id, refresh::ROUND, $params['sectionid']) as $card) {
            $section = $modinfo->get_section_info_by_id((int) $card->sectionid);
            $cards[] = [
                'id' => (int) $card->id,
                'question' => text::shorten($card->questionsummary, 900),
                'answer' => text::shorten($card->rightanswer, 900),
                'section' => $section ? $format->get_plain_section_name($section) : '',
            ];
        }
        return $cards;
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the card'),
            'question' => new external_value(PARAM_RAW, 'Question as plain text'),
            'answer' => new external_value(PARAM_RAW, 'Right answer as plain text'),
            'section' => new external_value(PARAM_RAW, 'Name of the section as plain text'),
        ]));
    }
}
