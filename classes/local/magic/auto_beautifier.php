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

namespace format_atlas\local\magic;

use format_atlas\local\archetype;
use format_atlas\local\course_map;
use format_atlas\local\covers;
use format_atlas\local\governance\locks;
use format_atlas\local\section_meta;
use format_atlas\local\text;
use stdClass;

/**
 * Sets a course up in one go: from an outline, or by filling in what an existing course does not say yet.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class auto_beautifier {
    /**
     * Fills in roles, learning outcomes and covers of an existing course. What a teacher entered stays as it is.
     *
     * @param int $courseid Course id.
     * @return array Counts for the report: sections, roles, outcomes, minutes, untracked, heavy.
     */
    public static function beautify_course(int $courseid): array {
        $format = \core_courseformat\base::instance($courseid);
        $modinfo = get_fast_modinfo($courseid);
        $report = ['sections' => 0, 'roles' => 0, 'outcomes' => 0];
        foreach (course_map::get($courseid)['sections'] as $sectionid => $data) {
            $section = $modinfo->get_section_info_by_id($sectionid);
            $report['sections']++;
            if (!$section || !locks::can_change_section($courseid, $sectionid)) {
                continue;
            }
            $values = [];
            $role = $data['role'] === '' ? self::role($format->get_plain_section_name($section), $data, $modinfo) : '';
            if ($role !== '') {
                $values['archetype_role'] = $role;
                $report['roles']++;
            }
            $outcomes = $data['outcomes'] === '' ? self::outcomes((string) $section->summary) : '';
            if ($outcomes !== '') {
                $values['outcomes'] = $outcomes;
                $report['outcomes']++;
            }
            if (!$data['cover']) {
                $values['cover'] = ['key' => covers::key((string) $format->get_format_options()['covertheme'], $data['num'])];
            }
            if ($values) {
                section_meta::save($courseid, $sectionid, $values);
            }
        }
        $map = course_map::get($courseid);
        $visible = array_filter($map['cms'], fn(array $cm): bool => isset($map['sections'][$cm['sectionid']]));
        return $report + [
            'activities' => count($visible),
            'minutes' => text::minutes((int) $map['minutes']),
            'untracked' => count(array_filter(
                $visible,
                fn(array $cm): bool => !$cm['tracked'] && !in_array($cm['modname'], ['label', 'subsection'], true)
            )),
            'heavy' => count(array_filter($map['sections'], fn(array $one): bool => $one['pace'] !== 'balanced')),
        ];
    }

    /**
     * What a section is for, judged by its name and its activities.
     *
     * @param string $name Name.
     * @param array $data Section of the course map.
     * @param \course_modinfo $modinfo Course.
     * @return string
     */
    private static function role(string $name, array $data, \course_modinfo $modinfo): string {
        $role = outline_parser::role($name);
        if ($role !== '' || !$data['cmids']) {
            return $role;
        }
        $kinds = array_count_values(array_map(fn(int $cmid): string => $modinfo->get_cm($cmid)->modname, $data['cmids']));
        $reading = ($kinds['page'] ?? 0) + ($kinds['resource'] ?? 0) + ($kinds['book'] ?? 0) + ($kinds['url'] ?? 0);
        if (($kinds['forum'] ?? 0) > $reading) {
            return 'seminar';
        }
        return $reading > 0 ? 'lecture' : 'practice';
    }

    /**
     * Learning outcomes written into the description of a section: the list or lines after a heading for them.
     *
     * @param string $summary HTML.
     * @return string One outcome per line.
     */
    public static function outcomes(string $summary): string {
        $plain = preg_replace('~<(?:br|/p|/li|/h[1-6]|/div)\b[^>]*>~i', "\n", $summary) ?? '';
        $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES, 'UTF-8');
        $found = null;
        foreach (preg_split('/\R/u', $plain) ?: [] as $line) {
            $line = trim($line, " \t-*•\u{a0}");
            if (
                preg_match(
                    '/^(?:learning )?(?:outcomes?|objectives?|goals?|lernziele?|objectifs?)\b[^:]*:?\s*(.*)$/iu',
                    $line,
                    $match
                )
            ) {
                $found = array_filter([$match[1]], 'strlen');
            } else if ($found !== null) {
                if ($line === '' && $found) {
                    continue;
                }
                if (count($found) >= 8 || str_ends_with($line, ':')) {
                    break;
                }
                $found[] = $line;
            }
        }
        return implode("\n", array_filter($found ?? [], 'strlen'));
    }

    /**
     * Sets the kind of institution and the theme.
     *
     * @param int $courseid Course id.
     * @param string $archetype Kind of institution.
     * @param string $theme Theme of the covers.
     */
    public static function set_style(int $courseid, string $archetype, string $theme): void {
        $format = \core_courseformat\base::instance($courseid);
        $before = covers::clean_theme((string) $format->get_format_options()['covertheme']);
        $theme = covers::clean_theme($theme);
        $format->update_course_format_options(['archetype' => archetype::clean($archetype), 'covertheme' => $theme]);
        if ($before === $theme) {
            return;
        }
        foreach (course_map::get($courseid)['sections'] as $sectionid => $data) {
            // Drawings follow the theme, uploaded pictures stay.
            if (!empty($data['cover']['key']) && locks::can_change_section($courseid, $sectionid)) {
                section_meta::save($courseid, $sectionid, ['cover' => ['key' => covers::key($theme, $data['num'])]]);
            }
        }
    }

    /**
     * Creates the sections and activities of an outline behind the existing sections. Empty sections are used first.
     *
     * @param stdClass $course Course.
     * @param array $sections Result of the outline parser.
     * @return array Counts of sections and activities.
     */
    public static function create_from_outline(stdClass $course, array $sections): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        \core_php_time_limit::raise(300);
        $courseid = (int) $course->id;
        $actions = \core_courseformat\formatactions::section($courseid);
        $free = self::unused_sections($courseid);
        $counts = ['sections' => 0, 'activities' => 0];
        foreach (array_slice($sections, 0, outline_parser::MAX_SECTIONS) as $entry) {
            $sectionid = array_shift($free) ?? (int) $actions->create()->id;
            $section = get_fast_modinfo($courseid)->get_section_info_by_id($sectionid);
            $actions->update($section, ['name' => $entry['name']]);
            $values = ['archetype_role' => $entry['role'] ?: 'lecture', 'outcomes' => $entry['outcomes']];
            if ($entry['minutes'] && !array_filter(array_column($entry['activities'], 'minutes'))) {
                $values['estimated_minutes'] = $entry['minutes'];
            }
            section_meta::save($courseid, $sectionid, $values);
            foreach ($entry['activities'] as $activity) {
                $cmid = activity_factory::create(
                    $course,
                    (int) $section->section,
                    $activity['modname'],
                    $activity['name'],
                    '',
                    $activity['url']
                );
                if ($cmid && $activity['minutes']) {
                    section_meta::save_cm($courseid, $cmid, ['estimated_minutes' => $activity['minutes']]);
                }
                $counts['activities'] += (int) ($cmid > 0);
            }
            $counts['sections']++;
        }
        self::beautify_course($courseid);
        return $counts;
    }

    /**
     * Sections without a name, a description and activities, such as those of a new course.
     *
     * @param int $courseid Course id.
     * @return int[] Section ids in the order of the course.
     */
    private static function unused_sections(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $free = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $isfree = (int) $section->section && empty($section->component) && (string) $section->name === ''
                && trim((string) $section->summary) === '' && empty($modinfo->sections[$section->section]);
            if ($isfree && locks::can_change_section($courseid, (int) $section->id)) {
                $free[] = (int) $section->id;
            } else {
                // Only the empty sections at the end, so that the order of the outline is kept.
                $free = [];
            }
        }
        return $free;
    }
}
