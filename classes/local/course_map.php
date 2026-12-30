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

namespace format_atlas\local;

use cache;
use course_modinfo;

/**
 * What the views need to know about a course and what is the same for everybody. Cached until the course changes.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_map {
    /** @var int Raised when the structure of the cached data changes. */
    private const SCHEMA = 1;

    /**
     * The map of a course.
     *
     * @param int $courseid Course id.
     * @return array sections, cms, grades (items and linear) and totals.
     */
    public static function get(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid, -1);
        $revision = self::SCHEMA . '-' . $modinfo->get_course()->cacherev;
        $cache = cache::make('format_atlas', 'course_blueprint');
        $stored = $cache->get($courseid);
        if (is_array($stored) && $stored['revision'] === $revision) {
            return $stored['map'];
        }
        $map = self::build($modinfo);
        $cache->set($courseid, ['revision' => $revision, 'map' => $map]);
        return $map;
    }

    /**
     * Forgets the map after a change that Moodle does not count as a change of the course.
     *
     * @param int $courseid Course id.
     */
    public static function purge(int $courseid): void {
        $cache = cache::make('format_atlas', 'course_blueprint');
        $cache->delete($courseid);
        $cache->delete('edges' . $courseid);
        graph::reset();
    }

    /**
     * Sections of a course with the section that holds them: subsections belong to the section around them.
     *
     * @param course_modinfo $modinfo Course.
     * @return int[] Id of the outer section by section id.
     */
    public static function outer_sections(course_modinfo $modinfo): array {
        $outer = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (empty($section->component)) {
                $outer[(int) $section->id] = (int) $section->id;
            }
        }
        foreach ($modinfo->get_instances_of('subsection') as $cm) {
            $inner = (int) ($cm->customdata['sectionid'] ?? 0);
            if ($inner && isset($outer[(int) $cm->section])) {
                $outer[$inner] = (int) $cm->section;
            }
        }
        return $outer;
    }

    /**
     * Builds the map.
     *
     * @param course_modinfo $modinfo Course.
     * @return array
     */
    private static function build(course_modinfo $modinfo): array {
        $courseid = (int) $modinfo->get_course_id();
        $options = \core_courseformat\base::instance($courseid)->get_format_options();
        $grades = grade_weights::for_course($courseid);
        $cms = self::build_cms($modinfo, $grades['items']);
        $sections = self::build_sections($modinfo, $cms, $options);
        return [
            'sections' => $sections,
            'cms' => $cms,
            'grades' => $grades,
            'minutes' => array_sum(array_column($sections, 'minutes')),
            'credits' => round(array_sum(array_column($sections, 'credits')), 2),
            'framework' => credits::framework($options),
        ];
    }

    /**
     * Activities of the course.
     *
     * @param course_modinfo $modinfo Course.
     * @param array $gradeitems Result of grade_weights.
     * @return array By course module id.
     */
    private static function build_cms(course_modinfo $modinfo, array $gradeitems): array {
        global $DB;
        $courseid = (int) $modinfo->get_course_id();
        $minutes = estimator::course($modinfo);
        $meta = $DB->get_records(
            'format_atlas_cm_meta',
            ['courseid' => $courseid],
            '',
            'cmid, estimated_minutes, is_mandatory, in_corpus'
        );
        $shares = [];
        foreach ($gradeitems as $item) {
            if ($item['cmid']) {
                $shares[$item['cmid']] = round(($shares[$item['cmid']] ?? 0) + $item['share'], 2);
            }
        }
        $outer = self::outer_sections($modinfo);
        $ids = array_map('intval', array_keys($modinfo->get_cms()));
        $tags = $ids ? \core_tag_tag::get_items_tags('core', 'course_modules', $ids) : [];
        $cms = [];
        foreach ($modinfo->get_cms() as $cm) {
            $id = (int) $cm->id;
            $own = $meta[$id] ?? null;
            $cms[$id] = [
                'id' => $id,
                'sectionid' => $outer[(int) $cm->section] ?? (int) $cm->section,
                'modname' => $cm->modname,
                'minutes' => (int) ($own->estimated_minutes ?? $minutes[$id] ?? 0),
                'ownminutes' => isset($own->estimated_minutes),
                'mandatory' => !empty($own->is_mandatory),
                'corpus' => !empty($own->in_corpus),
                'graded' => isset($shares[$id]),
                'share' => $shares[$id] ?? 0.0,
                'tracked' => (int) $cm->completion !== COMPLETION_TRACKING_NONE,
                'concepts' => array_values(array_map(fn($tag): string => $tag->rawname, $tags[$id] ?? [])),
            ];
        }
        return $cms;
    }

    /**
     * Sections of the course without section 0 and subsections.
     *
     * @param course_modinfo $modinfo Course.
     * @param array $cms Activities.
     * @param array $options Course settings.
     * @return array By section id, in the order of the course.
     */
    private static function build_sections(course_modinfo $modinfo, array $cms, array $options): array {
        $meta = section_meta::for_course((int) $modinfo->get_course_id());
        $order = self::activity_order($modinfo);
        $framework = credits::framework($options);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!(int) $section->section || !empty($section->component)) {
                continue;
            }
            $id = (int) $section->id;
            $own = $meta[$id] ?? section_meta::blank($id);
            $cmids = $order[$id] ?? [];
            $visible = array_filter($cmids, fn(int $cmid): bool => (bool) $modinfo->get_cm($cmid)->visible);
            $sum = array_sum(array_map(fn(int $cmid): int => $cms[$cmid]['minutes'], $visible));
            $minutes = $own->estimated_minutes === null ? $sum : (int) $own->estimated_minutes;
            $graded = count(array_filter($visible, fn(int $cmid): bool => $cms[$cmid]['graded']));
            $load = $own->cognitive_load ?? estimator::load($minutes, $graded, count($visible), (int) $options['weeklybudget']);
            $kind = $own->credit_framework ?: $framework;
            $sections[$id] = [
                'id' => $id,
                'num' => (int) $section->section,
                'cmids' => $cmids,
                'minutes' => $minutes,
                'load' => (int) $load,
                'pace' => estimator::pace($minutes, (int) $options['weeklybudget']),
                'share' => round(array_sum(array_map(fn(int $cmid): float => $cms[$cmid]['share'], $visible)), 2),
                'credits' => $own->credit_value === null ? credits::from_minutes($minutes, $kind) : (float) $own->credit_value,
                'framework' => $kind,
                'role' => (string) $own->archetype_role,
                'cover' => $own->cover,
                'labs' => $own->labs,
                'skills' => $own->skills,
                'outcomes' => (string) $own->outcomes,
                'testoutcmid' => (int) $own->testout_cmid,
                'testoutmin' => (float) $own->testout_mingrade,
                'signoff' => (bool) $own->signoff_required,
                'locked' => (bool) $own->is_blueprint_locked,
            ];
        }
        return $sections;
    }

    /**
     * Activities of each section in the order of the page, with those of subsections in their place.
     *
     * @param course_modinfo $modinfo Course.
     * @return array Lists of course module ids by section id.
     */
    private static function activity_order(course_modinfo $modinfo): array {
        $bynumber = $modinfo->get_sections();
        $byid = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $byid[(int) $section->id] = $bynumber[$section->section] ?? [];
        }
        $order = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!empty($section->component)) {
                continue;
            }
            $list = [];
            foreach ($byid[(int) $section->id] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->modname === 'subsection') {
                    array_push($list, ...array_map('intval', $byid[(int) ($cm->customdata['sectionid'] ?? 0)] ?? []));
                } else {
                    $list[] = (int) $cmid;
                }
            }
            $order[(int) $section->id] = $list;
        }
        return $order;
    }
}
