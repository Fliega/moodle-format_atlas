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

use context_course;
use core_external\external_api;
use core_external\external_description;
use core_external\external_single_structure;
use core_external\external_value;
use format_atlas\local\people;

/**
 * Checks that all web services of the format share.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Checks that somebody may use an Atlas course.
     *
     * @param int $courseid Course id.
     * @param string $capability Capability needed in the course, empty for none.
     * @return array Course and context.
     */
    protected static function course(int $courseid, string $capability = ''): array {
        $context = context_course::instance($courseid);
        self::validate_context($context);
        $course = get_course($courseid);
        if ($course->format !== 'atlas') {
            throw new \moodle_exception('error_notatlas', 'format_atlas');
        }
        if ($capability !== '') {
            require_capability($capability, $context);
        }
        return [$course, $context];
    }

    /**
     * Checks that somebody takes part in an Atlas course as a learner.
     *
     * @param int $courseid Course id.
     * @return array Course and context.
     */
    protected static function as_learner(int $courseid): array {
        [$course, $context] = self::course($courseid, 'format/atlas:participate');
        if (!people::is_learner($courseid)) {
            throw new \moodle_exception('notenrolled', 'enrol');
        }
        return [$course, $context];
    }

    /**
     * Checks that a section belongs to a course and that the person can open it.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return \section_info
     */
    protected static function section(int $courseid, int $sectionid): \section_info {
        $section = get_fast_modinfo($courseid)->get_section_info_by_id($sectionid);
        if (!$section || !$section->uservisible) {
            throw new \moodle_exception('error_nosection', 'format_atlas');
        }
        return $section;
    }

    /**
     * Description of a result with one piece of HTML.
     *
     * @return external_description
     */
    protected static function html_result(): external_description {
        return new external_single_structure(['html' => new external_value(PARAM_RAW, 'HTML')]);
    }

    /**
     * Renderer of the format for the page of the request.
     *
     * @return \renderer_base
     */
    protected static function output(): \renderer_base {
        global $PAGE;
        return $PAGE->get_renderer('format_atlas');
    }
}
