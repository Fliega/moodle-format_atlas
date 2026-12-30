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

namespace format_atlas\privacy;

use context;
use context_course;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use format_atlas\local\cleanup;
use format_atlas\local\comfort;
use format_atlas\local\state;

/**
 * Privacy API: what is stored about people, how it is exported and how it is deleted.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var array Columns with people by table. All tables have a course id, except votes and pod members. */
    private const PEOPLE = [
        'format_atlas_user_state' => ['userid'],
        'format_atlas_fsrs_cards' => ['userid'],
        'format_atlas_pulse_signals' => ['userid'],
        'format_atlas_qa_threads' => ['userid', 'assigned_taid', 'resolved_by'],
        'format_atlas_audit_log' => ['userid'],
        'format_atlas_portfolios' => ['userid'],
    ];

    /** @var array Table of the parent and its key by table without a course id. */
    private const CHILDREN = [
        'format_atlas_qa_votes' => ['format_atlas_qa_threads', 'threadid'],
        'format_atlas_pod_members' => ['format_atlas_study_pods', 'podid'],
    ];

    /** @var array Stored columns by table, for the description. */
    private const COLUMNS = [
        'user_state' => [
            'userid', 'active_lens', 'streak_days', 'streak_shields', 'verified_seat_secs', 'study_hours_json',
            'mastery_vector_json',
            'risk_score', 'last_nudged', 'presence_optin', 'presence_sectionid', 'last_active',
        ],
        'fsrs_cards' => ['userid', 'questionid', 'stability', 'difficulty', 'due_time', 'last_review', 'reps', 'lapses'],
        'pulse_signals' => ['userid', 'signal_type', 'note', 'timecreated'],
        'qa_threads' => ['userid', 'assigned_taid', 'title', 'body', 'resolution_body', 'resolved_by', 'timecreated'],
        'qa_votes' => ['userid', 'timecreated'],
        'pod_members' => ['userid', 'timecreated'],
        'audit_log' => ['userid', 'subject_hash', 'event_key', 'itemid', 'metadata_json', 'timecreated'],
        'portfolios' => ['userid', 'code', 'payload_json', 'timecreated'],
        'blueprint_links' => ['usermodified'],
    ];

    /**
     * Describes the stored data.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (self::COLUMNS as $table => $columns) {
            $texts = [];
            foreach ($columns as $column) {
                $texts[$column] = 'privacy:metadata:' . $column;
            }
            $collection->add_database_table('format_atlas_' . $table, $texts, 'privacy:metadata:' . $table);
        }
        $collection->add_user_preference(comfort::PREFERENCE, 'privacy:metadata:preference:comfort');
        $collection->add_user_preference('format_atlas_promode', 'privacy:metadata:preference:promode');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        $collection->add_external_location_link('webhooks', [
            'name' => 'privacy:metadata:webhooks:name',
            'idnumber' => 'privacy:metadata:webhooks:idnumber',
            'section' => 'privacy:metadata:webhooks:section',
            'question' => 'privacy:metadata:webhooks:question',
        ], 'privacy:metadata:webhooks');
        return $collection;
    }

    /**
     * Exports the preferences of a person.
     *
     * @param int $userid Person.
     */
    public static function export_user_preferences(int $userid) {
        $names = [comfort::PREFERENCE => 'comfort', 'format_atlas_promode' => 'promode'];
        foreach ($names as $name => $key) {
            $value = get_user_preferences($name, null, $userid);
            if ($value !== null) {
                $text = get_string('privacy:metadata:preference:' . $key, 'format_atlas');
                writer::export_user_preference('format_atlas', $name, $value, $text);
            }
        }
    }

    /**
     * Courses with data about a person.
     *
     * @param int $userid Person.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $sql = "SELECT ctx.id FROM {context} ctx JOIN ";
        $end = " ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level";
        foreach (self::PEOPLE as $table => $columns) {
            foreach ($columns as $column) {
                $list->add_from_sql("{$sql} {{$table}} t {$end} WHERE t.{$column} = :userid", [
                    'level' => CONTEXT_COURSE, 'userid' => $userid,
                ]);
            }
        }
        foreach (self::CHILDREN as $table => [$parent, $key]) {
            $list->add_from_sql("{$sql} {{$parent}} t {$end} JOIN {{$table}} c ON c.{$key} = t.id WHERE c.userid = :userid", [
                'level' => CONTEXT_COURSE, 'userid' => $userid,
            ]);
        }
        $list->add_from_sql(
            "SELECT ctx.id FROM {context} ctx JOIN {format_atlas_blueprint_links} t
                 ON ctx.instanceid = t.mastercourseid AND ctx.contextlevel = :level WHERE t.usermodified = :userid",
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        return $list;
    }

    /**
     * People with data in a course.
     *
     * @param userlist $userlist List to add to.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        foreach (self::PEOPLE as $table => $columns) {
            foreach ($columns as $column) {
                $userlist->add_from_sql('person', "SELECT {$column} AS person FROM {{$table}}
                    WHERE courseid = :courseid AND {$column} > 0", $params);
            }
        }
        foreach (self::CHILDREN as $table => [$parent, $key]) {
            $userlist->add_from_sql('userid', "SELECT c.userid FROM {{$table}} c JOIN {{$parent}} t ON t.id = c.{$key}
                WHERE t.courseid = :courseid", $params);
        }
        $sql = 'SELECT usermodified FROM {format_atlas_blueprint_links} WHERE mastercourseid = :courseid AND usermodified > 0';
        $userlist->add_from_sql('usermodified', $sql, $params);
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist Courses.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_course) {
                continue;
            }
            foreach (self::export((int) $context->instanceid, $userid) as $name => $rows) {
                if ($rows) {
                    $path = [get_string('pluginname', 'format_atlas'), get_string('privacy:path:' . $name, 'format_atlas')];
                    writer::with_context($context)->export_data($path, (object) [$name => $rows]);
                }
            }
        }
    }

    /**
     * Data of a person in a course.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return array Rows by name.
     */
    private static function export(int $courseid, int $userid): array {
        global $DB;
        $params = ['courseid' => $courseid, 'userid' => $userid];
        $result = [
            'state' => [], 'cards' => [], 'signals' => [], 'questions' => [], 'votes' => [], 'pods' => [], 'log' => [],
            'records' => [],
        ];
        $plain = [
            'state' => ['format_atlas_user_state', 'user_state'], 'cards' => ['format_atlas_fsrs_cards', 'fsrs_cards'],
            'signals' => ['format_atlas_pulse_signals', 'pulse_signals'], 'log' => ['format_atlas_audit_log', 'audit_log'],
            'records' => ['format_atlas_portfolios', 'portfolios'],
        ];
        foreach ($plain as $name => [$table, $key]) {
            $fields = 'id, ' . implode(', ', array_diff(self::COLUMNS[$key], ['userid', 'subject_hash']));
            $result[$name] = array_map([self::class, 'readable'], array_values($DB->get_records($table, $params, 'id', $fields)));
        }
        $threads = $DB->get_records_select(
            'format_atlas_qa_threads',
            'courseid = :courseid AND (userid = :userid OR assigned_taid = :assistant OR resolved_by = :resolver)',
            $params + ['assistant' => $userid, 'resolver' => $userid],
            'id'
        );
        foreach ($threads as $thread) {
            // The text of another person is exported only as far as it is needed to understand the own answer.
            $isown = (int) $thread->userid === $userid;
            $result['questions'][] = (object) [
                'title' => $thread->title, 'body' => $isown ? $thread->body : '',
                'resolution_body' => (string) $thread->resolution_body,
                'asked' => transform::yesno($isown), 'assigned' => transform::yesno((int) $thread->assigned_taid === $userid),
                'answered' => transform::yesno((int) $thread->resolved_by === $userid),
                'timecreated' => transform::datetime($thread->timecreated),
            ];
        }
        $sql = 'SELECT v.id, t.title, v.timecreated FROM {format_atlas_qa_votes} v
                  JOIN {format_atlas_qa_threads} t ON t.id = v.threadid
                 WHERE t.courseid = :courseid AND v.userid = :userid ORDER BY v.id';
        $result['votes'] = array_map([self::class, 'readable'], array_values($DB->get_records_sql($sql, $params)));
        $sql = 'SELECT m.id, p.pod_name, m.timecreated FROM {format_atlas_pod_members} m
                  JOIN {format_atlas_study_pods} p ON p.id = m.podid
                 WHERE p.courseid = :courseid AND m.userid = :userid ORDER BY m.id';
        $result['pods'] = array_map([self::class, 'readable'], array_values($DB->get_records_sql($sql, $params)));
        return $result;
    }

    /**
     * Row with dates that people can read.
     *
     * @param \stdClass $row Row.
     * @return \stdClass
     */
    private static function readable(\stdClass $row): \stdClass {
        unset($row->id);
        foreach (['timecreated', 'due_time', 'last_review', 'last_nudged', 'last_active'] as $field) {
            if (isset($row->$field)) {
                $row->$field = $row->$field ? transform::datetime($row->$field) : '';
            }
        }
        return $row;
    }

    /**
     * Deletes the data of all people in a course, for example when its retention period has ended.
     *
     * @param context $context Context.
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        if (!$context instanceof context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        cleanup::threads('courseid = :courseid', $params);
        cleanup::pods('courseid = :courseid', $params);
        foreach (['user_state', 'fsrs_cards', 'pulse_signals', 'audit_log', 'portfolios'] as $table) {
            $DB->delete_records('format_atlas_' . $table, $params);
        }
        $DB->set_field('format_atlas_blueprint_links', 'usermodified', 0, ['mastercourseid' => $context->instanceid]);
        state::reset();
    }

    /**
     * Deletes the data of a person.
     *
     * @param approved_contextlist $contextlist Courses.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::erase($context, [(int) $contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the data of several people in a course.
     *
     * @param approved_userlist $userlist People.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::erase($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes the data of people in a course.
     *
     * Entries of the audit log lose the name and keep a pseudonym, so that the seals stay valid. An answered question keeps its
     * official answer, because other learners read it, but no text or name of the person who asked.
     *
     * @param context $context Context.
     * @param int[] $userids People.
     */
    private static function erase(context $context, array $userids): void {
        global $DB;
        if (!$context instanceof context_course || !$userids) {
            return;
        }
        $courseid = (int) $context->instanceid;
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'person');
        $params['courseid'] = $courseid;
        $where = "courseid = :courseid AND userid {$insql}";
        foreach (['user_state', 'fsrs_cards', 'pulse_signals', 'portfolios'] as $table) {
            $DB->delete_records_select('format_atlas_' . $table, $where, $params);
        }
        $DB->set_field_select('format_atlas_audit_log', 'userid', 0, $where, $params);
        cleanup::threads("{$where} AND timeresolved = 0", $params);
        $threads = $DB->get_fieldset_select('format_atlas_qa_threads', 'id', $where, $params);
        foreach ($threads as $id) {
            $DB->update_record('format_atlas_qa_threads', (object) [
                'id' => $id, 'userid' => 0, 'title' => get_string('qa_erased', 'format_atlas'), 'body' => '',
            ]);
        }
        foreach (['assigned_taid', 'resolved_by'] as $column) {
            $where = "courseid = :courseid AND {$column} {$insql}";
            $DB->set_field_select('format_atlas_qa_threads', $column, 0, $where, $params);
        }
        foreach (self::CHILDREN as $table => [$parent, $key]) {
            $where = "userid {$insql} AND {$key} IN (SELECT id FROM {{$parent}} WHERE courseid = :courseid)";
            $DB->delete_records_select($table, $where, $params);
        }
        $DB->execute(
            'UPDATE {format_atlas_qa_threads}
                SET upvotes = (SELECT COUNT(1) FROM {format_atlas_qa_votes} v WHERE v.threadid = {format_atlas_qa_threads}.id)
              WHERE courseid = :courseid',
            ['courseid' => $courseid]
        );
        $where = "mastercourseid = :courseid AND usermodified {$insql}";
        $DB->set_field_select('format_atlas_blueprint_links', 'usermodified', 0, $where, $params);
        state::reset();
    }
}
