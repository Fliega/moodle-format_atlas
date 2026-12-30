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
 * The stored study state of a person in a course: one row, created when it is first needed.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class state {
    /** @var string Table. */
    public const TABLE = 'format_atlas_user_state';

    /** @var \stdClass[] Rows read in this request. */
    private static array $rows = [];

    /**
     * Forgets rows read in this request.
     */
    public static function reset(): void {
        self::$rows = [];
    }

    /**
     * State of a person; an empty one when nothing is stored.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return \stdClass
     */
    public static function get(int $courseid, int $userid): \stdClass {
        global $DB;
        $key = "$courseid-$userid";
        if (!isset(self::$rows[$key])) {
            $row = $DB->get_record(self::TABLE, ['userid' => $userid, 'courseid' => $courseid]);
            if (count(self::$rows) > 100) {
                self::$rows = [];
            }
            self::$rows[$key] = $row ?: self::blank($courseid, $userid);
        }
        return clone self::$rows[$key];
    }

    /**
     * An empty state.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return \stdClass
     */
    public static function blank(int $courseid, int $userid): \stdClass {
        return (object) [
            'id' => 0, 'userid' => $userid, 'courseid' => $courseid, 'active_lens' => '', 'streak_days' => 0, 'streak_longest' => 0,
            'streak_shields' => 0, 'streak_lastday' => 0, 'shield_lastday' => 0, 'verified_seat_secs' => 0, 'last_beat' => 0,
            'study_hours_json' => null, 'mastery_vector_json' => null, 'mastery_time' => 0, 'risk_score' => 0, 'last_nudged' => 0,
            'presence_optin' => 0, 'presence_sectionid' => 0, 'last_active' => 0, 'previous_visit' => 0,
        ];
    }

    /**
     * Changes fields of a state.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param array $values Column names and values.
     */
    public static function set(int $courseid, int $userid, array $values): void {
        global $DB;
        $values['timemodified'] = time();
        $where = ['userid' => $userid, 'courseid' => $courseid];
        $id = $DB->get_field(self::TABLE, 'id', $where);
        if (!$id) {
            try {
                $row = array_merge((array) self::blank($courseid, $userid), $values);
                unset($row['id']);
                $DB->insert_record(self::TABLE, (object) $row);
            } catch (\dml_write_exception $e) {
                // Another request created the row at the same moment.
                $id = $DB->get_field(self::TABLE, 'id', $where, MUST_EXIST);
            }
        }
        if ($id) {
            $DB->update_record(self::TABLE, (object) ($values + ['id' => $id]));
        }
        unset(self::$rows["$courseid-$userid"]);
    }

    /**
     * Changes a state step by step, while no other request can do the same.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param callable $change Gets the present state and returns the columns to change.
     * @return \stdClass The new state.
     */
    public static function update(int $courseid, int $userid, callable $change): \stdClass {
        $lock = \core\lock\lock_config::get_lock_factory('format_atlas')->get_lock("state-$courseid-$userid", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            unset(self::$rows["$courseid-$userid"]);
            $values = $change(self::get($courseid, $userid));
            if ($values) {
                self::set($courseid, $userid, $values);
            }
        } finally {
            $lock->release();
        }
        return self::get($courseid, $userid);
    }

    /**
     * Notes a visit of the course page. A new visit starts after half an hour without one.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return \stdClass State with the time of the visit before.
     */
    public static function visit(int $courseid, int $userid): \stdClass {
        $state = self::get($courseid, $userid);
        $now = time();
        if ($now - (int) $state->last_active < 5 * MINSECS) {
            return $state;
        }
        $values = ['last_active' => $now];
        if ($now - (int) $state->last_active > 30 * MINSECS) {
            $values['previous_visit'] = (int) $state->last_active;
        }
        self::set($courseid, $userid, $values);
        return self::get($courseid, $userid);
    }
}
