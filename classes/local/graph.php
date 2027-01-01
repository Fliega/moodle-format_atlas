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
use format_atlas;

/**
 * Rules that open a section after another one: a graph without loops.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph {
    /** @var string Table. */
    public const TABLE = 'format_atlas_branch_edges';

    /** @var string All tracked activities of the source are done. */
    public const COMPLETION = 'completion';

    /** @var string The source is mastered to a given percentage. */
    public const MASTERY = 'mastery';

    /** @var string An activity was passed with a given grade. */
    public const DIAGNOSTIC = 'diagnostic';

    /** @var string The person belongs to a site cohort. */
    public const COHORT = 'cohort';

    /** @var string[] Kinds of rules. */
    public const TYPES = [self::COMPLETION, self::MASTERY, self::DIAGNOSTIC, self::COHORT];

    /** @var array Unmet rules by course and person, for this request. */
    private static array $unmet = [];

    /**
     * Forgets results of this request.
     */
    public static function reset(): void {
        self::$unmet = [];
        state::reset();
        learner::reset();
    }

    /**
     * Rules of a course.
     *
     * @param int $courseid Course id.
     * @return array List of id, source, target, type, min, cmid and cohortid.
     */
    public static function edges(int $courseid): array {
        global $DB;
        $cache = cache::make('format_atlas', 'course_blueprint');
        $edges = $cache->get('edges' . $courseid);
        if (is_array($edges)) {
            return $edges;
        }
        $edges = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $courseid], 'id') as $record) {
            $edges[] = [
                'id' => (int) $record->id,
                'source' => (int) $record->source_sectionid,
                'target' => (int) $record->target_sectionid,
                'type' => in_array($record->condition_type, self::TYPES, true) ? $record->condition_type : self::COMPLETION,
            ] + self::clean_condition(json_decode((string) $record->condition_json, true));
        }
        $cache->set('edges' . $courseid, $edges);
        return $edges;
    }

    /**
     * Details of a rule within the allowed range.
     *
     * @param mixed $condition Decoded data.
     * @return array min, cmid and cohortid.
     */
    public static function clean_condition($condition): array {
        $condition = is_array($condition) ? $condition : [];
        $min = is_numeric($condition['min'] ?? null) ? (float) $condition['min'] : 85.0;
        return [
            'min' => max(1.0, min(100.0, $min)),
            'cmid' => (int) (is_numeric($condition['cmid'] ?? null) ? $condition['cmid'] : 0),
            'cohortid' => (int) (is_numeric($condition['cohortid'] ?? null) ? $condition['cohortid'] : 0),
        ];
    }

    /**
     * Whether a new rule would close a loop.
     *
     * @param array $edges Rules with source and target.
     * @param int $source Source of the new rule.
     * @param int $target Target of the new rule.
     * @return bool
     */
    public static function closes_loop(array $edges, int $source, int $target): bool {
        $reached = [$target => true];
        $queue = [$target];
        while ($queue) {
            $current = array_shift($queue);
            if ($current === $source) {
                return true;
            }
            foreach ($edges as $edge) {
                if ($edge['source'] === $current && !isset($reached[$edge['target']])) {
                    $reached[$edge['target']] = true;
                    $queue[] = $edge['target'];
                }
            }
        }
        return false;
    }

    /**
     * Saves a rule. There is one rule at most between two sections.
     *
     * @param int $courseid Course id.
     * @param int $source Section that comes first.
     * @param int $target Section that opens.
     * @param string $type Kind of rule.
     * @param array $condition min, cmid and cohortid.
     * @return int Id of the rule.
     */
    public static function save(int $courseid, int $source, int $target, string $type, array $condition): int {
        global $DB;
        $sections = course_map::get($courseid)['sections'];
        if (!isset($sections[$source], $sections[$target]) || !in_array($type, self::TYPES, true)) {
            throw new \invalid_parameter_exception('Unknown section or kind of rule');
        }
        $others = array_filter(
            self::edges($courseid),
            fn(array $edge): bool => $edge['source'] !== $source || $edge['target'] !== $target
        );
        if ($source === $target || self::closes_loop($others, $source, $target)) {
            throw new \moodle_exception('error_loop', 'format_atlas');
        }
        $condition = self::clean_condition($condition);
        if ($type === self::DIAGNOSTIC && !in_array($condition['cmid'], $sections[$source]['cmids'], true)) {
            throw new \moodle_exception('error_rulecm', 'format_atlas');
        }
        $keep = [self::MASTERY => ['min'], self::DIAGNOSTIC => ['min', 'cmid'], self::COHORT => ['cohortid']][$type] ?? [];
        $record = (object) [
            'courseid' => $courseid,
            'source_sectionid' => $source,
            'target_sectionid' => $target,
            'condition_type' => $type,
            'condition_json' => json_encode((object) array_intersect_key($condition, array_flip($keep))),
            'timemodified' => time(),
        ];
        $id = $DB->get_field(self::TABLE, 'id', ['source_sectionid' => $source, 'target_sectionid' => $target]);
        if ($id) {
            $record->id = $id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $record->timecreated = time();
            $id = $DB->insert_record(self::TABLE, $record);
        }
        self::changed($courseid);
        return (int) $id;
    }

    /**
     * Keeps the rules right after a section was split: what waited for the section now waits for both parts.
     *
     * @param int $courseid Course id.
     * @param int $sectionid First part.
     * @param int $newid Second part.
     */
    public static function continue_after(int $courseid, int $sectionid, int $newid): void {
        course_map::purge($courseid);
        $moved = course_map::get($courseid)['sections'][$newid]['cmids'] ?? [];
        foreach (self::edges($courseid) as $edge) {
            if ($edge['target'] === $sectionid) {
                self::save($courseid, $edge['source'], $newid, $edge['type'], $edge);
            } else if ($edge['source'] === $sectionid && $edge['type'] === self::DIAGNOSTIC) {
                if (in_array($edge['cmid'], $moved, true)) {
                    self::delete($courseid, $edge['id']);
                    self::save($courseid, $newid, $edge['target'], $edge['type'], $edge);
                }
            } else if ($edge['source'] === $sectionid && $edge['type'] !== self::COHORT) {
                self::save($courseid, $newid, $edge['target'], $edge['type'], $edge);
            }
        }
    }

    /**
     * Deletes a rule of a course.
     *
     * @param int $courseid Course id.
     * @param int $id Id of the rule.
     */
    public static function delete(int $courseid, int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id, 'courseid' => $courseid]);
        self::changed($courseid);
    }

    /**
     * After a change, everybody gets the availability of the sections worked out again.
     *
     * @param int $courseid Course id.
     */
    public static function changed(int $courseid): void {
        course_map::purge($courseid);
        rebuild_course_cache($courseid, true);
    }

    /**
     * Rules a person does not meet yet for a section.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return array
     */
    public static function unmet(int $courseid, int $sectionid, int $userid): array {
        if ($userid <= 0) {
            return [];
        }
        $rules = array_filter(self::edges($courseid), fn(array $edge): bool => $edge['target'] === $sectionid);
        if (!$rules) {
            return [];
        }
        $key = "$courseid-$userid-$sectionid";
        if (!isset(self::$unmet[$key])) {
            // Rules of a section are worked out once per request. An empty list stops a repeated call from within.
            self::$unmet[$key] = [];
            self::$unmet[$key] = array_values(array_filter(
                $rules,
                fn(array $rule): bool => !self::is_met($courseid, $userid, $rule)
            ));
        }
        return self::$unmet[$key];
    }

    /**
     * Whether a person meets a rule.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param array $rule Rule.
     * @return bool
     */
    private static function is_met(int $courseid, int $userid, array $rule): bool {
        global $DB;
        if ($rule['type'] === self::COHORT) {
            return $DB->record_exists('cohort_members', ['cohortid' => $rule['cohortid'], 'userid' => $userid]);
        }
        $learner = learner::for_user($courseid, $userid);
        $source = $learner->modinfo->get_section_info_by_id($rule['source']);
        if ($source && !$source->visible) {
            // Nobody can work in a section that a teacher has hidden, so it blocks nobody.
            return true;
        }
        if ($rule['type'] === self::DIAGNOSTIC) {
            return ($learner->grade_percent($rule['cmid']) ?? -1) >= $rule['min'];
        }
        if ($learner->is_exempt($rule['source'])) {
            return true;
        }
        if ($source && !$source->available) {
            // What is still closed cannot be finished.
            return false;
        }
        if ($rule['type'] === self::MASTERY) {
            return ($learner->mastery($rule['source']) ?? 0) * 100 >= $rule['min'];
        }
        $progress = $learner->section_progress($rule['source']);
        return $progress['done'] >= $progress['total'];
    }

    /**
     * Sentence that says what opens a section. Names are escaped.
     *
     * @param format_atlas $format Course format.
     * @param array $rules Unmet rules.
     * @return string HTML.
     */
    public static function describe(format_atlas $format, array $rules): string {
        $modinfo = $format->get_modinfo();
        $texts = [];
        foreach ($rules as $rule) {
            $source = $modinfo->get_section_info_by_id($rule['source']);
            $visible = $source && $source->visible;
            $texts[] = get_string('rule_' . $rule['type'] . '_text', 'format_atlas', (object) [
                'section' => $visible ? $format->get_section_name($source) : get_string('earliersection', 'format_atlas'),
                'min' => format_float($rule['min'], 1, true, true),
            ]);
        }
        return implode(' ', $texts);
    }

    /**
     * Places the sections in layers, so that every rule points to a later layer.
     *
     * @param int[] $sectionids Section ids in the order of the course.
     * @param array $edges Rules.
     * @return array Lists of section ids by layer.
     */
    public static function layers(array $sectionids, array $edges): array {
        $depth = array_fill_keys($sectionids, 0);
        for ($round = 0; $round < count($sectionids); $round++) {
            $moved = false;
            foreach ($edges as $edge) {
                if (!isset($depth[$edge['source']], $depth[$edge['target']])) {
                    continue;
                }
                if ($depth[$edge['target']] <= $depth[$edge['source']]) {
                    $depth[$edge['target']] = $depth[$edge['source']] + 1;
                    $moved = true;
                }
            }
            if (!$moved) {
                break;
            }
        }
        $layers = [];
        foreach ($depth as $sectionid => $layer) {
            $layers[$layer][] = $sectionid;
        }
        ksort($layers);
        return array_values($layers);
    }
}
