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

namespace format_atlas\local\governance;

use format_atlas\local\course_map;
use format_atlas\local\graph;
use format_atlas\local\text;

/**
 * Checks a course before learners see it.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preflight {
    /** @var int Places named per finding. */
    private const EXAMPLES = 5;

    /**
     * All checks.
     *
     * @param \format_atlas $format Course format.
     * @return array state of the course and list of checks with key, state, text, places and url.
     */
    public static function run(\format_atlas $format): array {
        $courseid = (int) $format->get_courseid();
        $map = course_map::get($courseid);
        $modinfo = get_fast_modinfo($courseid);
        $checks = [
            self::dates($format),
            self::empty_sections($format, $map, $modinfo),
            self::tracking($map, $modinfo),
            self::pace($format, $map, $modinfo),
            self::outcomes($format, $map, $modinfo),
            self::old_dates($map, $modinfo),
            self::rules($format, $map, $modinfo),
            self::pictures($format, $modinfo),
            self::headings($modinfo),
        ];
        $states = array_column($checks, 'state');
        $state = in_array('bad', $states, true) ? 'bad' : (in_array('warn', $states, true) ? 'warn' : 'good');
        return ['state' => $state, 'checks' => $checks];
    }

    /**
     * A finding.
     *
     * @param string $key Check.
     * @param string $state State when there are places.
     * @param string[] $places Names of the places.
     * @return array
     */
    private static function result(string $key, string $state, array $places): array {
        $isgood = !$places;
        return [
            'key' => $key,
            'state' => $isgood ? 'good' : $state,
            'isgood' => $isgood,
            'statelabel' => get_string('check_' . ($isgood ? 'good' : $state), 'format_atlas'),
            'title' => get_string('check_' . $key, 'format_atlas'),
            'text' => $isgood ? '' : get_string('check_' . $key . '_text', 'format_atlas'),
            'places' => array_slice(array_values($places), 0, self::EXAMPLES),
            'more' => max(0, count($places) - self::EXAMPLES),
        ];
    }

    /**
     * Names of sections that fulfil a condition.
     *
     * @param \format_atlas $format Course format.
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @param callable $condition Condition.
     * @return string[]
     */
    private static function sections(\format_atlas $format, array $map, \course_modinfo $modinfo, callable $condition): array {
        $names = [];
        foreach (array_filter($map['sections'], $condition) as $id => $data) {
            $names[] = $format->get_plain_section_name($modinfo->get_section_info_by_id($id));
        }
        return $names;
    }

    /**
     * Start date, and an end that lies after it.
     *
     * @param \format_atlas $format Course format.
     * @return array
     */
    private static function dates(\format_atlas $format): array {
        $course = $format->get_course();
        $bad = $course->enddate && ($course->enddate <= $course->startdate || $course->enddate < time());
        return self::result(
            'dates',
            'bad',
            $bad ? [userdate($course->enddate, get_string('strftimedate', 'core_langconfig'))] : []
        );
    }

    /**
     * Visible sections without anything to do.
     *
     * @param \format_atlas $format Course format.
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function empty_sections(\format_atlas $format, array $map, \course_modinfo $modinfo): array {
        $places = self::sections($format, $map, $modinfo, fn(array $one): bool => !$one['cmids']
            && $modinfo->get_section_info_by_id($one['id'])->visible);
        return self::result('empty', $map['sections'] ? 'warn' : 'bad', $map['sections'] ? $places : ['-']);
    }

    /**
     * Activities that do not count towards progress.
     *
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function tracking(array $map, \course_modinfo $modinfo): array {
        $places = [];
        foreach ($map['cms'] as $cm) {
            $isshown = isset($map['sections'][$cm['sectionid']]) && !in_array($cm['modname'], ['label', 'subsection'], true);
            if ($isshown && !$cm['tracked'] && $modinfo->get_cm($cm['id'])->visible) {
                $places[] = $modinfo->get_cm($cm['id'])->get_formatted_name(['escape' => false]);
            }
        }
        return self::result('tracking', 'warn', $places);
    }

    /**
     * Sections above the planned workload.
     *
     * @param \format_atlas $format Course format.
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function pace(\format_atlas $format, array $map, \course_modinfo $modinfo): array {
        return self::result(
            'pace',
            'warn',
            self::sections($format, $map, $modinfo, fn(array $one): bool => $one['pace'] !== 'balanced')
        );
    }

    /**
     * Sections without learning outcomes.
     *
     * @param \format_atlas $format Course format.
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function outcomes(\format_atlas $format, array $map, \course_modinfo $modinfo): array {
        return self::result(
            'outcomes',
            'warn',
            self::sections($format, $map, $modinfo, fn(array $one): bool => $one['outcomes'] === '')
        );
    }

    /**
     * Dates that are over before the course begins.
     *
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function old_dates(array $map, \course_modinfo $modinfo): array {
        $start = (int) $modinfo->get_course()->startdate;
        $places = [];
        foreach (array_keys($map['cms']) as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $custom = is_array($cm->customdata) ? $cm->customdata : [];
            foreach (['duedate', 'timeclose', 'cutoffdate'] as $field) {
                if (!empty($custom[$field]) && $custom[$field] < $start) {
                    $places[$cmid] = $cm->get_formatted_name(['escape' => false]);
                }
            }
        }
        return self::result('olddates', 'bad', $places);
    }

    /**
     * Rules that nobody can meet, because what they ask for is hidden or not tracked.
     *
     * @param \format_atlas $format Course format.
     * @param array $map Course map.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function rules(\format_atlas $format, array $map, \course_modinfo $modinfo): array {
        $places = [];
        foreach (graph::edges((int) $format->get_courseid()) as $edge) {
            $source = $modinfo->get_section_info_by_id($edge['source']);
            if ($source && !$source->visible) {
                // A hidden section blocks nobody.
                continue;
            }
            $cmids = $map['sections'][$edge['source']]['cmids'] ?? [];
            $visible = array_filter($cmids, fn(int $id): bool => (bool) $modinfo->get_cm($id)->visible);
            $isstuck = match ($edge['type']) {
                graph::MASTERY => !array_filter($visible, fn(int $id): bool => $map['cms'][$id]['graded']),
                graph::DIAGNOSTIC => !in_array($edge['cmid'], $visible, true),
                default => false,
            };
            $target = $modinfo->get_section_info_by_id($edge['target']);
            if ($isstuck && $target) {
                $places[$edge['target']] = $format->get_plain_section_name($target);
            }
        }
        return self::result('rules', 'bad', $places);
    }

    /**
     * Texts of the course that the accessibility checks look at.
     *
     * @param \course_modinfo $modinfo Course.
     * @return array Pairs of name and HTML. Two pages may have the same name.
     */
    private static function texts(\course_modinfo $modinfo): array {
        global $DB;
        $texts = [];
        $pages = $DB->get_records('page', ['course' => $modinfo->get_course_id()], 'id', 'id, name, content');
        foreach ($pages as $page) {
            $texts[] = [text::plain((string) $page->name, 200), (string) $page->content];
        }
        return $texts;
    }

    /**
     * Names of the texts that fulfil a condition.
     *
     * @param array $texts Pairs of name and HTML.
     * @param callable $condition Gets the HTML.
     * @return string[]
     */
    private static function names(array $texts, callable $condition): array {
        return array_column(array_filter($texts, fn(array $one): bool => $condition($one[1])), 0);
    }

    /**
     * Pictures without a description.
     *
     * @param \format_atlas $format Course format.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function pictures(\format_atlas $format, \course_modinfo $modinfo): array {
        $texts = self::texts($modinfo);
        foreach ($modinfo->get_section_info_all() as $section) {
            $texts[] = [$format->get_plain_section_name($section), (string) $section->summary];
        }
        $places = self::names($texts, function (string $html): bool {
            preg_match_all('~<img\b[^>]*>~i', $html, $images);
            return (bool) array_filter($images[0], fn(string $image): bool => !preg_match('~\salt\s*=~i', $image));
        });
        return self::result('pictures', 'warn', $places);
    }

    /**
     * Pages whose headings skip a level, which makes them hard to follow with a screen reader.
     *
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    private static function headings(\course_modinfo $modinfo): array {
        $places = self::names(self::texts($modinfo), function (string $html): bool {
            preg_match_all('~<h([1-6])\b~i', $html, $levels);
            $before = 0;
            foreach (array_map('intval', $levels[1]) as $level) {
                if ($before && $level > $before + 1) {
                    return true;
                }
                $before = $level;
            }
            return false;
        });
        return self::result('headings', 'warn', $places);
    }
}
