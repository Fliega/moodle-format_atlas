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

use stdClass;

/**
 * Study days, streaks, shields and study time of a learner. Only the learner sees them.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class habits {
    /** @var int Shields that somebody can hold. */
    public const MAX_SHIELDS = 2;

    /** @var int Longest time in seconds that one sign of life can add. */
    public const MAX_BEAT = 90;

    /** @var int Study time in seconds that makes a study day. */
    public const DAY_SECONDS = 300;

    /**
     * The present day of a person as a number such as 20260914.
     *
     * @param int $userid Person.
     * @param int $time Time, now by default.
     * @return int
     */
    public static function day(int $userid, int $time = 0): int {
        $user = \core_user::get_user($userid, 'id, timezone');
        return (int) userdate($time ?: time(), '%Y%m%d', \core_date::get_user_timezone($user ?: null), false);
    }

    /**
     * Days between two day numbers.
     *
     * @param int $from Earlier day.
     * @param int $to Later day.
     * @return int
     */
    private static function between(int $from, int $to): int {
        $utc = new \DateTimeZone('UTC');
        $start = \DateTimeImmutable::createFromFormat('!Ymd', (string) $from, $utc);
        $end = \DateTimeImmutable::createFromFormat('!Ymd', (string) $to, $utc);
        return $start && $end ? (int) $start->diff($end)->format('%r%a') : PHP_INT_MAX;
    }

    /**
     * New streak after a study day.
     *
     * @param stdClass $state Stored state.
     * @param int $today Day number.
     * @return array Values to store, empty when the day was counted already.
     */
    public static function next(stdClass $state, int $today): array {
        $last = (int) $state->streak_lastday;
        $gap = $last ? self::between($last, $today) : 0;
        if ($last && $gap <= 0) {
            return [];
        }
        $missed = $gap - 1;
        $shields = (int) $state->streak_shields;
        $days = 1;
        if ($last && $missed <= $shields) {
            $days = (int) $state->streak_days + 1;
            $shields -= $missed;
        }
        return [
            'streak_days' => $days,
            'streak_longest' => max($days, (int) $state->streak_longest),
            'streak_shields' => $shields,
            'streak_lastday' => $today,
        ];
    }

    /**
     * Streak as it stands today, 0 when it has ended.
     *
     * @param stdClass $state Stored state.
     * @param int $today Day number.
     * @return int
     */
    public static function current(stdClass $state, int $today): int {
        $last = (int) $state->streak_lastday;
        return $last && self::between($last, $today) - 1 <= (int) $state->streak_shields ? (int) $state->streak_days : 0;
    }

    /**
     * Notes that a person has studied today.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @return stdClass State.
     */
    public static function studied(stdClass $course, int $userid): stdClass {
        if (!features::on($course, 'showhabits')) {
            return state::get((int) $course->id, $userid);
        }
        $today = self::day($userid);
        return state::update((int) $course->id, $userid, fn(stdClass $state): array => self::next($state, $today));
    }

    /**
     * Gives a shield for a brain refresh at the weekend, one per day.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @return bool Whether there is a new shield.
     */
    public static function earn_shield(stdClass $course, int $userid): bool {
        $today = self::day($userid);
        $weekday = (int) \DateTimeImmutable::createFromFormat('!Ymd', (string) $today)->format('N');
        $earned = false;
        if ($weekday < 6 || !features::on($course, 'showhabits')) {
            return false;
        }
        state::update((int) $course->id, $userid, function (stdClass $state) use ($today, &$earned): array {
            $earned = (int) $state->streak_shields < self::MAX_SHIELDS && (int) $state->shield_lastday !== $today;
            return $earned ? ['streak_shields' => (int) $state->streak_shields + 1, 'shield_lastday' => $today] : [];
        });
        return $earned;
    }

    /**
     * Adds study time. The time is measured here, so that a page cannot claim more than has passed.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @param int $sectionid Section, for those who show that they are studying.
     * @return stdClass State.
     */
    public static function beat(stdClass $course, int $userid, int $sectionid): stdClass {
        $now = time();
        $today = self::day($userid);
        $hour = (int) userdate($now, '%H', \core_date::get_user_timezone(\core_user::get_user($userid)), false);
        $counts = features::on($course, 'showhabits');
        $change = function (stdClass $state) use ($now, $today, $hour, $sectionid, $counts): array {
            $values = ['last_beat' => $now, 'last_active' => $now];
            if ($state->presence_optin) {
                $values['presence_sectionid'] = $sectionid;
            }
            $passed = $now - (int) $state->last_beat;
            if (!$counts || $passed <= 0 || $passed > 2 * self::MAX_BEAT) {
                return $values;
            }
            $seconds = min($passed, self::MAX_BEAT);
            $times = self::times($state);
            $times['hours'][$hour] = ($times['hours'][$hour] ?? 0) + $seconds;
            $times['today'] = ($times['day'] === $today ? $times['today'] : 0) + $seconds;
            $times['day'] = $today;
            $values['verified_seat_secs'] = (int) $state->verified_seat_secs + $seconds;
            $values['study_hours_json'] = json_encode(['hours' => (object) $times['hours']] + $times);
            return $values + ($times['today'] >= self::DAY_SECONDS ? self::next($state, $today) : []);
        };
        return state::update((int) $course->id, $userid, $change);
    }

    /**
     * Study time by hour of the day, and of the last study day.
     *
     * @param stdClass $state Stored state.
     * @return array hours, day and today.
     */
    public static function times(stdClass $state): array {
        $stored = json_decode((string) $state->study_hours_json, true) ?: [];
        return [
            'hours' => array_map('intval', (array) ($stored['hours'] ?? [])),
            'day' => (int) ($stored['day'] ?? 0),
            'today' => (int) ($stored['today'] ?? 0),
        ];
    }

    /**
     * Figures for the banner.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @return array|null Null when habits are switched off.
     */
    public static function export(stdClass $course, int $userid): ?array {
        if (!features::on($course, 'showhabits')) {
            return null;
        }
        $state = state::get((int) $course->id, $userid);
        $today = self::day($userid);
        $days = self::current($state, $today);
        $minutes = intdiv((int) $state->verified_seat_secs, 60);
        return [
            'streak' => $days,
            'hasstreak' => $days > 0,
            'studiedtoday' => (int) $state->streak_lastday === $today,
            'shields' => (int) $state->streak_shields,
            'hasshields' => $days > 0 && (int) $state->streak_shields > 0,
            'time' => $minutes ? text::minutes($minutes) : '',
        ];
    }
}
