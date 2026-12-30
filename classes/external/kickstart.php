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
use core_external\external_single_structure;
use core_external\external_value;
use format_atlas\local\magic\auto_beautifier;
use format_atlas\local\magic\outline_parser;
use format_atlas\local\text;

/**
 * Sets a course up from an outline, or fills in what an existing course lacks. Can show the result beforehand.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class kickstart extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'archetype' => new external_value(PARAM_ALPHANUM, 'Kind of institution, empty to keep it', VALUE_DEFAULT, ''),
            'theme' => new external_value(PARAM_ALPHA, 'Theme of the covers, empty to keep it', VALUE_DEFAULT, ''),
            'outline' => new external_value(PARAM_RAW, 'Outline, empty to use the existing course', VALUE_DEFAULT, ''),
            'preview' => new external_value(PARAM_BOOL, 'Only show what would happen', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Shows or does the work.
     *
     * @param int $courseid Course id.
     * @param string $archetype Kind of institution.
     * @param string $theme Theme.
     * @param string $outline Outline.
     * @param bool $preview Only show.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $archetype = '',
        string $theme = '',
        string $outline = '',
        bool $preview = false
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'archetype' => $archetype, 'theme' => $theme, 'outline' => $outline, 'preview' => $preview,
        ]);
        [$course, $context] = self::course($params['courseid'], 'format/atlas:usepowertools');
        require_capability('moodle/course:update', $context);
        if (\core_text::strlen($params['outline']) > outline_parser::MAX_LENGTH) {
            throw new \invalid_parameter_exception('The outline is too long');
        }
        $sections = outline_parser::parse($params['outline']);
        $hasoutline = trim($params['outline']) !== '';
        if ($hasoutline) {
            require_capability('moodle/course:manageactivities', $context);
        }
        if ($params['preview']) {
            return ['html' => self::preview($sections), 'sections' => count($sections)];
        }
        if ($hasoutline && !$sections) {
            throw new \moodle_exception('error_outline', 'format_atlas');
        }
        if ($params['archetype'] !== '' && $params['theme'] !== '') {
            auto_beautifier::set_style((int) $course->id, $params['archetype'], $params['theme']);
        }
        if ($hasoutline) {
            $counts = auto_beautifier::create_from_outline($course, $sections);
            $html = \html_writer::tag('p', get_string('kickstart_created', 'format_atlas', (object) $counts), ['class' => 'mb-0']);
            return ['html' => $html, 'sections' => $counts['sections']];
        }
        $report = auto_beautifier::beautify_course((int) $course->id);
        $report['trackurl'] = (new \moodle_url('/course/bulkcompletion.php', ['id' => $course->id]))->out(false);
        $html = self::output()->render_from_template('format_atlas/local/beautify_report', $report);
        return ['html' => $html, 'sections' => $report['sections']];
    }

    /**
     * What an outline would create.
     *
     * @param array $sections Sections.
     * @return string HTML.
     */
    private static function preview(array $sections): string {
        $data = ['sections' => [], 'hassections' => (bool) $sections];
        foreach ($sections as $i => $section) {
            $minutes = array_sum(array_column($section['activities'], 'minutes')) ?: (int) $section['minutes'];
            $data['sections'][] = [
                'num' => $i + 1,
                'name' => $section['name'],
                'minutes' => $minutes ? text::minutes($minutes) : '',
                'activities' => array_map(fn(array $activity): array => [
                    'name' => $activity['name'], 'type' => get_string('modulename', 'mod_' . $activity['modname']),
                ], $section['activities']),
            ];
        }
        return self::output()->render_from_template('format_atlas/local/outline_preview', $data);
    }

    /**
     * Result.
     *
     * @return external_description
     */
    public static function execute_returns(): external_description {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'Report as HTML'),
            'sections' => new external_value(PARAM_INT, 'Number of sections'),
        ]);
    }
}
