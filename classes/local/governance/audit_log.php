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

use format_atlas\local\features;
use stdClass;

/**
 * Audit log of a course. Every entry carries a keyed fingerprint, and a task links the entries to a chain.
 *
 * A later change, a deleted entry or a swapped order breaks the chain. Whoever controls both the database and the secret of
 * the site could still write a new chain, which is why the last seal can be kept outside of Moodle.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audit_log {
    /** @var string Table. */
    public const TABLE = 'format_atlas_audit_log';

    /** @var string[] Kinds of entries. */
    public const EVENTS = ['completed', 'reopened', 'signoff', 'testout', 'record', 'sectionlocked', 'synced', 'rollover'];

    /**
     * Secret of the site for the fingerprints.
     *
     * @return string
     */
    private static function secret(): string {
        $secret = (string) get_config('format_atlas', 'auditsecret');
        if ($secret === '') {
            $secret = random_string(64);
            set_config('auditsecret', $secret, 'format_atlas');
        }
        return $secret;
    }

    /**
     * Pseudonym of a person. It stays in the log when the person is deleted.
     *
     * @param int $userid Person.
     * @return string
     */
    public static function subject(int $userid): string {
        return $userid ? hash_hmac('sha256', 'person-' . $userid, self::secret()) : '';
    }

    /**
     * Adds an entry when the course keeps a log.
     *
     * @param int $courseid Course id.
     * @param int $userid Person whom it is about.
     * @param string $event Kind of entry.
     * @param int $itemid Section or activity.
     * @param array $metadata Details without names or free text.
     */
    public static function add(int $courseid, int $userid, string $event, int $itemid, array $metadata = []): void {
        if (features::on($courseid, 'auditlog')) {
            self::write($courseid, $userid, $event, $itemid, $metadata);
        }
    }

    /**
     * Adds an entry in any case. Confirmations of learners need it, since the entry is the confirmation.
     *
     * @param int $courseid Course id.
     * @param int $userid Person whom it is about.
     * @param string $event Kind of entry.
     * @param int $itemid Section or activity.
     * @param array $metadata Details without names or free text.
     */
    public static function write(int $courseid, int $userid, string $event, int $itemid, array $metadata = []): void {
        global $DB;
        if (!in_array($event, self::EVENTS, true)) {
            throw new \coding_exception('Unknown kind of entry: ' . $event);
        }
        ksort($metadata);
        $row = (object) [
            'courseid' => $courseid, 'userid' => $userid, 'subject_hash' => self::subject($userid), 'event_key' => $event,
            'itemid' => $itemid, 'metadata_json' => json_encode((object) $metadata), 'is_imported' => 0, 'timecreated' => time(),
        ];
        $row->payload_hash = self::fingerprint($row);
        $DB->insert_record(self::TABLE, $row);
    }

    /**
     * The last entry about the completion of an activity by a person.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param int $cmid Activity.
     * @return string "completed", "reopened" or an empty text.
     */
    public static function last_completion(int $courseid, int $userid, int $cmid): string {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(['completed', 'reopened'], SQL_PARAMS_NAMED);
        $rows = $DB->get_records_select(
            self::TABLE,
            "userid = :userid AND courseid = :courseid AND itemid = :itemid AND event_key {$insql}",
            $params + ['userid' => $userid, 'courseid' => $courseid, 'itemid' => $cmid],
            'id DESC',
            'id, event_key',
            0,
            1
        );
        return $rows ? reset($rows)->event_key : '';
    }

    /**
     * The entry of the last move to a new term that removed the work of the learners.
     *
     * @param int $courseid Course id.
     * @return int Id of the entry, 0 without one.
     */
    public static function last_clearing(int $courseid): int {
        global $DB;
        $key = ['courseid' => $courseid, 'event_key' => 'rollover'];
        foreach ($DB->get_records(self::TABLE, $key, 'id DESC', 'id, metadata_json') as $row) {
            if (!empty(json_decode((string) $row->metadata_json, true)['cleared'])) {
                return (int) $row->id;
            }
        }
        return 0;
    }

    /**
     * Fingerprint of an entry.
     *
     * @param stdClass $row Entry.
     * @return string
     */
    private static function fingerprint(stdClass $row): string {
        $parts = [
            (int) $row->courseid, (string) $row->subject_hash, (string) $row->event_key, (int) $row->itemid,
            (string) $row->metadata_json, (int) $row->timecreated,
        ];
        return hash_hmac('sha256', json_encode($parts), self::secret());
    }

    /**
     * Links the new entries of a course to its chain.
     *
     * @param int $courseid Course id.
     * @return int Entries sealed.
     */
    public static function seal(int $courseid): int {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('format_atlas')->get_lock('seal-' . $courseid, 0);
        if (!$lock) {
            return 0;
        }
        try {
            $where = 'courseid = :courseid AND is_imported = 0 AND seal_hash IS NOT NULL';
            $last = $DB->get_records_select(self::TABLE, $where, ['courseid' => $courseid], 'id DESC', 'id, seal_hash', 0, 1);
            $seal = $last ? (string) reset($last)->seal_hash : '';
            $where = 'courseid = :courseid AND is_imported = 0 AND seal_hash IS NULL AND id > :last';
            $params = ['courseid' => $courseid, 'last' => $last ? key($last) : 0];
            $rows = $DB->get_records_select(self::TABLE, $where, $params, 'id', 'id, payload_hash', 0, 10000);
            foreach ($rows as $row) {
                $seal = hash_hmac('sha256', $seal . $row->payload_hash, self::secret());
                $DB->set_field(self::TABLE, 'seal_hash', $seal, ['id' => $row->id]);
            }
            return count($rows);
        } finally {
            $lock->release();
        }
    }

    /**
     * Seals the logs of all courses.
     */
    public static function seal_all(): void {
        global $DB;
        $sql = 'SELECT DISTINCT courseid FROM {format_atlas_audit_log} WHERE seal_hash IS NULL AND is_imported = 0';
        foreach ($DB->get_fieldset_sql($sql) as $courseid) {
            self::seal((int) $courseid);
        }
    }

    /**
     * Checks all entries of a course.
     *
     * @param int $courseid Course id.
     * @return array total, sealed, imported, broken (id of the first wrong entry, 0 when all is well) and last (last seal).
     */
    public static function verify(int $courseid): array {
        global $DB;
        $result = ['total' => 0, 'sealed' => 0, 'imported' => 0, 'broken' => 0, 'last' => ''];
        $seal = '';
        $rows = $DB->get_recordset(self::TABLE, ['courseid' => $courseid], 'id');
        foreach ($rows as $row) {
            $result['total']++;
            if ($row->is_imported) {
                $result['imported']++;
                continue;
            }
            $isright = hash_equals(self::fingerprint($row), (string) $row->payload_hash);
            if ($row->seal_hash !== null) {
                $result['sealed']++;
                $seal = hash_hmac('sha256', $seal . $row->payload_hash, self::secret());
                $isright = $isright && hash_equals($seal, (string) $row->seal_hash);
            }
            if (!$isright && !$result['broken']) {
                $result['broken'] = (int) $row->id;
            }
        }
        $rows->close();
        $result['last'] = $seal;
        return $result;
    }

    /**
     * Entries of a course with names, the newest first.
     *
     * @param int $courseid Course id.
     * @param int $from First entry.
     * @param int $limit Number of entries, 0 for all.
     * @return \moodle_recordset
     */
    public static function rows(int $courseid, int $from = 0, int $limit = 0): \moodle_recordset {
        global $DB;
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT a.*, {$fields}
                  FROM {format_atlas_audit_log} a
             LEFT JOIN {user} u ON u.id = a.userid AND u.deleted = 0
                 WHERE a.courseid = :courseid
              ORDER BY a.id DESC";
        return $DB->get_recordset_sql($sql, ['courseid' => $courseid], $from, $limit);
    }

    /**
     * An entry for people.
     *
     * @param stdClass $row Entry with name fields.
     * @param \course_modinfo $modinfo Course.
     * @return array
     */
    public static function describe(stdClass $row, \course_modinfo $modinfo): array {
        $iscm = in_array($row->event_key, ['completed', 'reopened'], true);
        $item = '';
        if ($iscm && isset($modinfo->cms[$row->itemid])) {
            $item = $modinfo->cms[$row->itemid]->get_formatted_name(['escape' => false]);
        } else if (!$iscm && $row->itemid && ($section = $modinfo->get_section_info_by_id((int) $row->itemid))) {
            $item = \core_courseformat\base::instance($modinfo->get_course())->get_plain_section_name($section);
        }
        return [
            'id' => (int) $row->id,
            'time' => userdate($row->timecreated, get_string('strftimedatetimeshortaccurate', 'core_langconfig')),
            'person' => $row->firstname !== null ? fullname($row, true) : (
                $row->subject_hash ? substr($row->subject_hash, 0, 12) : ''
            ),
            'event' => get_string('audit_' . $row->event_key, 'format_atlas'),
            'item' => $item,
            'details' => self::details((array) json_decode((string) $row->metadata_json, true), $modinfo),
            'fingerprint' => $row->payload_hash,
            'seal' => (string) $row->seal_hash,
            'imported' => (bool) $row->is_imported,
        ];
    }

    /**
     * The details of an entry in words. The stored form stays as it is, because the fingerprint covers it.
     *
     * @param array $metadata Details as they are stored.
     * @param \course_modinfo $modinfo Course.
     * @return string
     */
    private static function details(array $metadata, \course_modinfo $modinfo): string {
        $parts = [];
        foreach ($metadata as $key => $value) {
            $value = is_scalar($value) ? $value : json_encode($value);
            $parts[] = match ((string) $key) {
                'state' => match ((int) $value) {
                    COMPLETION_COMPLETE_PASS => get_string('completion-pass', 'core_completion'),
                    COMPLETION_COMPLETE_FAIL => get_string('completion-fail', 'core_completion'),
                    default => '',
                },
                'byother' => $value ? get_string('auditdetail_byother', 'format_atlas') : '',
                'cleared' => $value ? get_string('auditdetail_cleared', 'format_atlas') : '',
                'cmid' => isset($modinfo->cms[$value]) ? $modinfo->cms[$value]->get_formatted_name(['escape' => false]) : '',
                'sections', 'created', 'replaced', 'changed', 'days', 'version', 'fingerprint' =>
                    get_string('auditdetail_' . $key, 'format_atlas', $value),
                default => $key . ': ' . $value,
            };
        }
        return implode(', ', array_filter($parts, fn(string $part): bool => $part !== ''));
    }
}
