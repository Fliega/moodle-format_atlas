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

/**
 * Finds earlier material that is worth another look after a weak quiz result.
 *
 * Activities with the same topic come first. Without topics, the sections that lead to the quiz are used.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remediation {
    /** @var int A result below this percentage counts as weak. */
    public const WEAK = 70;

    /** @var int Largest number of activities shown. */
    private const SHOWN = 3;

    /**
     * Data for the template, for the last weak quiz of the course that has earlier material.
     *
     * @param learner $learner Learner.
     * @return array|null
     */
    public static function export(learner $learner): ?array {
        $order = array_merge(...array_values(array_map(
            fn(int $sectionid): array => array_keys($learner->cms($sectionid)),
            array_keys($learner->map['sections'])
        )));
        foreach (array_reverse($order) as $cmid) {
            $percent = $learner->map['cms'][$cmid]['modname'] === 'quiz' ? $learner->grade_percent($cmid) : null;
            if ($percent === null || $percent >= self::WEAK || !$learner->modinfo->get_cm($cmid)->uservisible) {
                continue;
            }
            $before = array_slice($order, 0, (int) array_search($cmid, $order, true));
            $items = self::material($learner, $cmid, $before);
            if ($items) {
                return [
                    'name' => $learner->modinfo->get_cm($cmid)->get_formatted_name(['escape' => false]),
                    'percent' => (int) floor($percent),
                    'items' => $items,
                ];
            }
        }
        return null;
    }

    /**
     * Earlier activities that fit to a quiz.
     *
     * @param learner $learner Learner.
     * @param int $quizid Course module of the quiz.
     * @param int[] $before Course modules in front of the quiz, in the order of the course.
     * @return array
     */
    private static function material(learner $learner, int $quizid, array $before): array {
        $map = $learner->map['cms'];
        $before = array_filter($before, function (int $cmid) use ($learner, $map): bool {
            $cm = $learner->modinfo->get_cm($cmid);
            return $cm->uservisible && $cm->url && $map[$cmid]['modname'] !== 'quiz';
        });
        $topics = self::topics($map[$quizid]['concepts']);
        $fitting = array_filter(
            $before,
            fn(int $cmid): bool => (bool) array_intersect($topics, self::topics($map[$cmid]['concepts']))
        );
        if (!$fitting) {
            $sections = [$map[$quizid]['sectionid']];
            foreach (graph::edges($learner->courseid) as $edge) {
                if ($edge['target'] === $map[$quizid]['sectionid']) {
                    $sections[] = $edge['source'];
                }
            }
            $fitting = array_filter($before, fn(int $cmid): bool => in_array($map[$cmid]['sectionid'], $sections, true));
        }
        return array_map(function (int $cmid) use ($learner): array {
            $cm = $learner->modinfo->get_cm($cmid);
            return ['name' => $cm->get_formatted_name(['escape' => false]), 'url' => $cm->url->out(false)];
        }, array_slice(array_values($fitting), -self::SHOWN));
    }

    /**
     * Topics in a form that can be compared.
     *
     * @param string[] $names Names of the topics.
     * @return string[]
     */
    private static function topics(array $names): array {
        return array_map([\core_text::class, 'strtolower'], $names);
    }
}
