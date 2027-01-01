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
 * Short signals of learners about a section or an activity. Teachers see totals only.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pulse {
    /** @var string Table. */
    private const TABLE = 'format_atlas_pulse_signals';

    /** @var string[] Signals. */
    public const SIGNALS = ['clear', 'dense', 'need_example'];

    /** @var string Question before a live session: what is still unclear. */
    public const MUDDIEST = 'muddiest';

    /**
     * Stores the signal of a person. A second signal replaces the first, the same one again takes it back.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $cmid Course module id, 0 for the section.
     * @param int $userid Person.
     * @param string $signal Signal.
     * @param bool|null $wanted Whether the signal should be there afterwards, null for the other state than now.
     * @return string Signal that is stored now.
     */
    public static function set(
        int $courseid,
        int $sectionid,
        int $cmid,
        int $userid,
        string $signal,
        ?bool $wanted = null
    ): string {
        global $DB;
        if (!in_array($signal, self::SIGNALS, true)) {
            throw new \invalid_parameter_exception('Unknown signal');
        }
        $before = self::chosen($sectionid, $cmid, $userid);
        $wanted ??= $before !== $signal;
        if ($wanted === ($before === $signal)) {
            // Sent twice, or from a page that is no longer up to date.
            return $before;
        }
        [$insql, $params] = $DB->get_in_or_equal(self::SIGNALS, SQL_PARAMS_NAMED);
        $params += ['sectionid' => $sectionid, 'cmid' => $cmid, 'userid' => $userid];
        $where = "sectionid = :sectionid AND cmid = :cmid AND userid = :userid AND signal_type {$insql}";
        $DB->delete_records_select(self::TABLE, $where, $params);
        if (!$wanted) {
            return '';
        }
        $DB->insert_record(self::TABLE, (object) [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'cmid' => $cmid, 'userid' => $userid,
            'signal_type' => $signal, 'timecreated' => time(),
        ]);
        return $signal;
    }

    /**
     * Signal that a person has given.
     *
     * @param int $sectionid Section id.
     * @param int $cmid Course module id.
     * @param int $userid Person.
     * @return string
     */
    public static function chosen(int $sectionid, int $cmid, int $userid): string {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::SIGNALS, SQL_PARAMS_NAMED);
        $params += ['sectionid' => $sectionid, 'cmid' => $cmid, 'userid' => $userid];
        $where = "sectionid = :sectionid AND cmid = :cmid AND userid = :userid AND signal_type {$insql}";
        $rows = $DB->get_records_select(self::TABLE, $where, $params, 'id DESC', 'id, signal_type', 0, 1);
        return $rows ? reset($rows)->signal_type : '';
    }

    /**
     * Totals by section, from learners whom the teacher may see. Sections with signals from too few people are left out.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher who looks.
     * @return array total, dense, need_example, clear and people by section id.
     */
    public static function totals(stdClass $course, int $viewerid): array {
        global $DB;
        [$where, $params] = self::seen_by($course, $viewerid);
        [$insql, $inparams] = $DB->get_in_or_equal(self::SIGNALS, SQL_PARAMS_NAMED);
        $sql = "SELECT MIN(s.id) AS id, s.sectionid, s.signal_type, COUNT(s.id) AS amount
                  FROM {format_atlas_pulse_signals} s
                 WHERE s.courseid = :courseid AND s.signal_type {$insql} AND {$where}
              GROUP BY s.sectionid, s.signal_type";
        $params += $inparams + ['courseid' => $course->id];
        $result = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $id = (int) $row->sectionid;
            $result[$id] ??= array_fill_keys([...self::SIGNALS, 'total', 'people'], 0);
            $result[$id][$row->signal_type] = (int) $row->amount;
            $result[$id]['total'] += (int) $row->amount;
        }
        $sql = "SELECT s.sectionid, COUNT(DISTINCT s.userid) AS amount
                  FROM {format_atlas_pulse_signals} s
                 WHERE s.courseid = :courseid AND s.signal_type {$insql} AND {$where}
              GROUP BY s.sectionid";
        foreach ($DB->get_records_sql_menu($sql, $params) as $id => $people) {
            $result[(int) $id]['people'] = (int) $people;
        }
        return array_filter($result, fn(array $row): bool => $row['people'] >= people::MINIMUM);
    }

    /**
     * Condition for the signals that a teacher may count.
     *
     * @param stdClass $course Course.
     * @param int $viewerid Teacher.
     * @return array SQL and parameters.
     */
    private static function seen_by(stdClass $course, int $viewerid): array {
        global $DB;
        if (!people::is_limited($course, $viewerid)) {
            return ['1 = 1', []];
        }
        $groups = people::own_groups((int) $course->id, $viewerid) ?: [-1];
        [$insql, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'pulse');
        return ["s.userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid {$insql})", $params];
    }

    /**
     * Forgets the signals of a section after it was changed because of them.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     */
    public static function forget(int $courseid, int $sectionid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid, 'sectionid' => $sectionid]);
    }

    /**
     * Stores what is still unclear before a live session.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @param string $note Text; an empty one takes it back.
     */
    public static function set_muddiest(int $courseid, int $sectionid, int $userid, string $note): void {
        global $DB;
        $key = ['courseid' => $courseid, 'sectionid' => $sectionid, 'userid' => $userid, 'signal_type' => self::MUDDIEST];
        $DB->delete_records(self::TABLE, $key);
        $note = text::plain($note, 255);
        if ($note !== '') {
            $DB->insert_record(self::TABLE, (object) ($key + ['cmid' => 0, 'note' => $note, 'timecreated' => time()]));
        }
    }

    /**
     * Unclear points of a section without names, the newest first.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $viewerid Teacher who looks.
     * @return string[]
     */
    public static function muddiest(stdClass $course, int $sectionid, int $viewerid): array {
        global $DB;
        [$where, $params] = self::seen_by($course, $viewerid);
        $sql = "SELECT s.id, s.note
                  FROM {format_atlas_pulse_signals} s
                 WHERE s.courseid = :courseid AND s.sectionid = :sectionid AND s.signal_type = :type AND {$where}
              ORDER BY s.id DESC";
        $params += ['courseid' => $course->id, 'sectionid' => $sectionid, 'type' => self::MUDDIEST];
        return array_values(
            array_map(fn(stdClass $row): string => (string) $row->note, $DB->get_records_sql($sql, $params, 0, 100))
        );
    }
}
