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

use format_atlas\local\engine\bkt_mastery;
use stdClass;

/**
 * Look back at a course: study times, longest streak, best comeback and strongest topics of one learner.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recap {
    /**
     * Figures of a learner.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner.
     * @return array
     */
    public static function export(\format_atlas $format, learner $learner): array {
        $course = $format->get_course();
        $state = state::get($learner->courseid, $learner->userid);
        $progress = $learner->course_progress();
        $hours = habits::times($state)['hours'];
        $minutes = intdiv((int) $state->verified_seat_secs, 60);
        $peak = $hours ? (int) array_search(max($hours), $hours, true) : -1;
        return [
            'course' => format_string($course->fullname, true, ['escape' => false]),
            'percent' => $progress['percent'],
            'done' => $progress['done'],
            'total' => $progress['total'],
            'time' => $minutes ? text::minutes($minutes) : '',
            'streak' => (int) $state->streak_longest,
            'hasstreak' => (int) $state->streak_longest > 0,
            'peak' => $peak >= 0 ? self::hour($peak) . ' - ' . self::hour(($peak + 1) % 24) : '',
            'hours' => self::bars($hours),
            'hashours' => (bool) $hours,
            'comeback' => self::comeback($course, $learner),
            'topics' => self::topics($format, $learner),
            'isempty' => !$progress['done'] && !$minutes,
        ];
    }

    /**
     * An hour in the notation of the person.
     *
     * @param int $hour Hour from 0 to 23.
     * @return string
     */
    private static function hour(int $hour): string {
        return userdate(gmmktime($hour, 0, 0, 1, 5, 2026), get_string('strftimetime', 'core_langconfig'), 0, false);
    }

    /**
     * Study time by hour as heights in percent.
     *
     * @param int[] $hours Seconds by hour.
     * @return array
     */
    private static function bars(array $hours): array {
        $highest = $hours ? max($hours) : 0;
        $bars = [];
        for ($hour = 0; $hour < 24 && $highest; $hour++) {
            $seconds = $hours[$hour] ?? 0;
            $bars[] = [
                'hour' => self::hour($hour),
                'height' => (int) round(100 * $seconds / $highest),
                'minutes' => text::minutes((int) ceil($seconds / 60)),
                'peak' => $seconds === $highest,
                'tick' => $hour % 6 === 0,
            ];
        }
        return $bars;
    }

    /**
     * The quiz with the largest step up from the first to a later attempt, in the shortest time when several are equal.
     *
     * @param stdClass $course Course.
     * @param learner $learner Learner.
     * @return array|null
     */
    private static function comeback(stdClass $course, learner $learner): ?array {
        global $DB;
        $attempts = engine\mastery::visible_attempts((int) $course->id, $learner->userid);
        if (count($attempts) < 2) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts));
        $sql = "SELECT a.uniqueid, a.quiz, a.sumgrades, a.timefinish, q.sumgrades AS maximum
                  FROM {quiz_attempts} a
                  JOIN {quiz} q ON q.id = a.quiz
                 WHERE a.uniqueid {$insql} AND a.sumgrades IS NOT NULL AND q.sumgrades > 0
              ORDER BY a.quiz, a.attempt";
        $first = [];
        $best = null;
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $percent = 100 * $row->sumgrades / $row->maximum;
            $first[$row->quiz] ??= [$percent, (int) $row->timefinish];
            $gain = $percent - $first[$row->quiz][0];
            $time = (int) $row->timefinish - $first[$row->quiz][1];
            if ($gain > 0 && (!$best || $gain > $best['gain'] || ($gain === $best['gain'] && $time < $best['time']))) {
                $best = [
                    'gain' => $gain, 'time' => $time, 'cmid' => $attempts[$row->uniqueid], 'from' => $first[$row->quiz][0],
                    'to' => $percent,
                ];
            }
        }
        return $best ? [
            'name' => $learner->modinfo->get_cm($best['cmid'])->get_formatted_name(['escape' => false]),
            'from' => text::percent($best['from']),
            'to' => text::percent($best['to']),
            'days' => format_time(max(HOURSECS, $best['time'])),
        ] : null;
    }

    /**
     * Mastered sections, the strongest first.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner.
     * @return string[]
     */
    private static function topics(\format_atlas $format, learner $learner): array {
        $values = [];
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            $mastery = $learner->mastery($sectionid);
            $section = $learner->modinfo->get_section_info_by_id($sectionid);
            if ($mastery !== null && $mastery >= bkt_mastery::MASTERED && $section && $format->is_section_visible($section)) {
                $values[$sectionid] = $mastery;
            }
        }
        arsort($values);
        return array_map(
            fn(int $id): string => $format->get_plain_section_name($learner->modinfo->get_section_info_by_id($id)),
            array_slice(array_keys($values), 0, 5)
        );
    }
}
