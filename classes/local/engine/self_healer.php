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

namespace format_atlas\local\engine;

use format_atlas\local\core_actions;
use format_atlas\local\course_map;
use format_atlas\local\governance\locks;
use format_atlas\local\pulse;
use format_atlas\local\qa;
use format_atlas\local\section_meta;
use stdClass;

/**
 * Finds sections that many learners find too dense, and offers teachers a way to improve them.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class self_healer {
    /** @var int Signals needed before anything is said about a section. */
    public const MINIMUM = 10;

    /** @var float Share of "too dense" from which a hint appears. */
    public const RATE = 0.15;

    /**
     * Whether the signals of a section call for a change.
     *
     * @param int $total All signals.
     * @param int $dense Signals "too dense".
     * @return bool
     */
    public static function is_triggered(int $total, int $dense): bool {
        return $total >= self::MINIMUM && $dense / $total >= self::RATE;
    }

    /**
     * Hints for the sections of a course, the densest first.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher who looks.
     * @return array sectionid, total, percent, threadid of the best resolved question and whether a split makes sense.
     */
    public static function hints(stdClass $course, int $viewerid): array {
        $map = course_map::get((int) $course->id);
        $hints = [];
        foreach (pulse::totals($course, $viewerid) as $sectionid => $totals) {
            if (!isset($map['sections'][$sectionid]) || !self::is_triggered($totals['total'], $totals['dense'])) {
                continue;
            }
            $hints[] = [
                'sectionid' => $sectionid,
                'total' => $totals['total'],
                'percent' => (int) round(100 * $totals['dense'] / $totals['total']),
                'threadid' => qa::best_resolved($course, $sectionid, $viewerid),
                'cansplit' => count(self::parts((int) $course->id, $sectionid)) >= 2,
            ];
        }
        usort($hints, fn(array $a, array $b): int => $b['percent'] <=> $a['percent']);
        return $hints;
    }

    /**
     * Splits a section into two with about the same workload. The second half moves into a new section behind it.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section.
     * @return int Id of the new section.
     */
    public static function split(stdClass $course, int $sectionid): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $courseid = (int) $course->id;
        locks::require_section_change($courseid, $sectionid);
        $parts = self::parts($courseid, $sectionid);
        $moved = array_slice(array_keys($parts), self::middle($parts));
        if (!$moved) {
            throw new \moodle_exception('error_split', 'format_atlas');
        }
        $format = \core_courseformat\base::instance($course);
        $section = get_fast_modinfo($course)->get_section_info_by_id($sectionid);
        $name = $format->get_plain_section_name($section);
        $actions = \core_courseformat\formatactions::section($courseid);
        $created = $actions->create((int) $section->section + 1);
        $new = get_fast_modinfo($courseid)->get_section_info_by_id((int) $created->id);
        $actions->update($new, [
            'name' => get_string('split_name', 'format_atlas', $name),
            'visible' => (int) $section->visible,
            'availability' => $section->availability,
        ]);
        foreach ($moved as $cmid) {
            core_actions::move_to_end($courseid, $cmid, (int) $created->id);
        }
        section_meta::copy($courseid, $sectionid, (int) $created->id, ['archetype_role', 'cover']);
        \format_atlas\local\graph::continue_after($courseid, $sectionid, (int) $created->id);
        pulse::forget($courseid, $sectionid);
        return (int) $created->id;
    }

    /**
     * What a section consists of. A subsection is one part, since its activities belong together.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return int[] Minutes by course module id, in the order of the page.
     */
    private static function parts(int $courseid, int $sectionid): array {
        $map = course_map::get($courseid);
        $modinfo = get_fast_modinfo($courseid);
        $minutes = fn(array $cmids): int => array_sum(array_map(fn($id): int => $map['cms'][$id]['minutes'] ?? 0, $cmids));
        $section = $modinfo->get_section_info_by_id($sectionid);
        $parts = [];
        foreach ($section ? $modinfo->sections[$section->section] ?? [] : [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $inner = $cm->modname === 'subsection'
                ? $modinfo->get_section_info_by_id((int) ($cm->customdata['sectionid'] ?? 0)) : null;
            $parts[(int) $cmid] = $minutes($inner ? $modinfo->sections[$inner->section] ?? [] : [$cmid]);
        }
        return $parts;
    }

    /**
     * Where a list of durations falls into two halves that are as equal as possible.
     *
     * @param int[] $minutes Durations.
     * @return int Number of entries in the first half, at least 1.
     */
    public static function middle(array $minutes): int {
        $total = array_sum($minutes);
        $best = 1;
        $smallest = PHP_INT_MAX;
        $sum = 0;
        foreach (array_values($minutes) as $i => $value) {
            $sum += $value;
            $difference = abs($total - 2 * $sum);
            if ($i < count($minutes) - 1 && $difference < $smallest) {
                $smallest = $difference;
                $best = $i + 1;
            }
        }
        return $best;
    }
}
