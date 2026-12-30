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
 * Live sessions of sections: when, where, what is still unclear before, and the recording after.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class live {
    /** @var string Table. */
    private const TABLE = 'format_atlas_live_sessions';

    /** @var int Seconds before the start from which the link to join is shown. */
    private const EARLY = 900;

    /** @var int Longest timer in minutes. */
    public const MAX_TIMER = 180;

    /** @var array Sessions by course, for this request. */
    private static array $sessions = [];

    /**
     * Session of a section.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return stdClass|null
     */
    public static function get(int $courseid, int $sectionid): ?stdClass {
        global $DB;
        self::$sessions[$courseid] ??= array_column(
            $DB->get_records(self::TABLE, ['courseid' => $courseid], 'id'),
            null,
            'sectionid'
        );
        return self::$sessions[$courseid][$sectionid] ?? null;
    }

    /**
     * Forgets what was read in this request.
     */
    public static function reset(): void {
        self::$sessions = [];
    }

    /**
     * Stores values of a session.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param array $values Columns.
     */
    public static function save(int $courseid, int $sectionid, array $values): void {
        global $DB;
        foreach (['joinurl', 'recordingurl'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = text::url($values[$field]);
            }
        }
        $values['timemodified'] = time();
        self::reset();
        $row = self::get($courseid, $sectionid);
        if ($row) {
            $DB->update_record(self::TABLE, (object) (['id' => $row->id] + $values));
        } else {
            $DB->insert_record(self::TABLE, (object) (['courseid' => $courseid, 'sectionid' => $sectionid] + $values));
        }
        self::reset();
    }

    /**
     * Starts a timer that everybody in the section sees, or stops it.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $minutes Minutes, 0 to stop.
     * @param string $label What it is for.
     */
    public static function set_timer(int $courseid, int $sectionid, int $minutes, string $label): void {
        $minutes = max(0, min(self::MAX_TIMER, $minutes));
        self::save($courseid, $sectionid, [
            'timerend' => $minutes ? time() + $minutes * MINSECS : 0, 'timerlabel' => text::plain($label, 100),
        ]);
    }

    /**
     * Data for the box that learners see.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return array|null Null when there is nothing to show.
     */
    public static function export(int $courseid, int $sectionid, int $userid): ?array {
        $row = self::get($courseid, $sectionid);
        if (!$row || (!$row->timestart && !$row->recordingurl)) {
            return null;
        }
        $now = time();
        $isover = $row->timeend && $row->timeend < $now;
        if ($isover && !$row->recordingurl) {
            return null;
        }
        $format = get_string('strftimedatetimeshort', 'core_langconfig');
        return [
            'sectionid' => $sectionid,
            'isover' => $isover,
            'isnow' => !$isover && $row->timestart <= $now,
            'time' => $row->timestart ? userdate($row->timestart, $format) : '',
            'joinurl' => !$isover && $row->timestart - self::EARLY <= $now ? (string) $row->joinurl : '',
            'recordingurl' => $isover ? (string) $row->recordingurl : '',
            'canask' => !$isover && features::on($courseid, 'showpulse') && people::is_learner($courseid, $userid),
            'note' => self::own_note($sectionid, $userid),
        ] + self::timer($row);
    }

    /**
     * The timer, if it runs.
     *
     * @param stdClass|null $row Session.
     * @return array
     */
    public static function timer(?stdClass $row): array {
        $left = $row ? (int) $row->timerend - time() : 0;
        return ['hastimer' => $left > 0, 'left' => max(0, $left), 'timerlabel' => $row ? (string) $row->timerlabel : ''];
    }

    /**
     * What a learner has written before the session.
     *
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return string
     */
    private static function own_note(int $sectionid, int $userid): string {
        global $DB;
        $key = ['sectionid' => $sectionid, 'userid' => $userid, 'signal_type' => pulse::MUDDIEST];
        return (string) $DB->get_field('format_atlas_pulse_signals', 'note', $key, IGNORE_MULTIPLE);
    }

    /**
     * Data for the screen in the room. It never shows names of learners.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Teacher.
     * @return array
     */
    public static function screen(stdClass $course, int $sectionid, int $userid): array {
        $signals = pulse::totals($course, $userid)[$sectionid] ?? ['clear' => 0, 'dense' => 0, 'need_example' => 0, 'total' => 0];
        $bars = [];
        foreach (pulse::SIGNALS as $signal) {
            $bars[] = [
                'signal' => $signal, 'label' => get_string('signal_' . $signal, 'format_atlas'), 'count' => $signals[$signal],
                'width' => $signals['total'] ? (int) round(100 * $signals[$signal] / $signals['total']) : 0,
            ];
        }
        $threads = features::on($course, 'showqa') ? qa::export($course, $sectionid, $userid) : [];
        $open = array_values(array_filter($threads, fn(array $thread): bool => !$thread['resolved']));
        $notes = pulse::muddiest($course, $sectionid, $userid);
        return self::timer(self::get((int) $course->id, $sectionid)) + [
            'bars' => $bars,
            'notes' => array_slice($notes, 0, 12),
            'hasnotes' => (bool) $notes,
            'questions' => array_map(
                fn(array $thread): array => ['title' => $thread['title'], 'votes' => $thread['votes']],
                array_slice($open, 0, 8)
            ),
            'hasquestions' => (bool) $open,
        ];
    }
}
