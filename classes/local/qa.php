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

use context_course;
use stdClass;

/**
 * Questions about a section, their official answers and the teacher who looks after them.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class qa {
    /** @var string Table. */
    private const TABLE = 'format_atlas_qa_threads';

    /** @var int Questions that a person can ask in a course within a day. */
    public const PER_DAY = 10;

    /** @var int Longest text. */
    public const MAX_BODY = 4000;

    /** @var int Seconds in which the same question of a person counts as sent twice. */
    private const TWIN = 600;

    /** @var int Questions shown per section. */
    private const SHOWN = 50;

    /**
     * Stores a question and tells the teacher who looks after the group.
     *
     * @param stdClass $course Course.
     * @param \section_info $section Section.
     * @param int $userid Person who asks.
     * @param string $title Question.
     * @param string $body Details.
     * @return int Id.
     */
    public static function ask(stdClass $course, \section_info $section, int $userid, string $title, string $body): int {
        global $DB;
        $title = text::plain($title, 255);
        if ($title === '') {
            throw new \moodle_exception('error_question', 'format_atlas');
        }
        $body = text::plain($body, self::MAX_BODY);
        $twin = self::sent_before((int) $section->id, $userid, $title, $body);
        if ($twin) {
            return $twin;
        }
        $select = 'courseid = :courseid AND userid = :userid AND timecreated > :since';
        $params = ['courseid' => $course->id, 'userid' => $userid, 'since' => time() - DAYSECS];
        if ($DB->count_records_select(self::TABLE, $select, $params) >= self::PER_DAY) {
            throw new \moodle_exception('error_toomany', 'format_atlas');
        }
        $groupid = people::filing_group($course, $userid);
        $thread = (object) [
            'courseid' => $course->id, 'sectionid' => $section->id, 'userid' => $userid, 'groupid' => $groupid,
            'assigned_taid' => self::assistant($course, $userid), 'title' => $title, 'body' => $body,
            'timecreated' => time(), 'timemodified' => time(),
        ];
        $thread->id = $DB->insert_record(self::TABLE, $thread);
        if ($thread->assigned_taid) {
            notify::question($course, $section, $thread);
        }
        webhooks::send($course, 'question.asked', ['question' => $title], $userid);
        return (int) $thread->id;
    }

    /**
     * The same question, sent a moment ago. It arrives twice when the answer of the server was lost on the way.
     *
     * @param int $sectionid Section id.
     * @param int $userid Person who asks.
     * @param string $title Question.
     * @param string $body Details.
     * @return int Id, 0 without one.
     */
    private static function sent_before(int $sectionid, int $userid, string $title, string $body): int {
        global $DB;
        $select = 'sectionid = :sectionid AND userid = :userid AND title = :title AND timecreated > :since';
        $params = ['sectionid' => $sectionid, 'userid' => $userid, 'title' => $title, 'since' => time() - self::TWIN];
        foreach ($DB->get_records_select(self::TABLE, $select, $params, 'id', 'id, title, body') as $row) {
            if ($row->title === $title && (string) $row->body === $body) {
                return (int) $row->id;
            }
        }
        return 0;
    }

    /**
     * Teacher for the questions of a person: one who shares a group, tutors before course authors, the least busy first.
     *
     * @param stdClass $course Course.
     * @param int $userid Learner.
     * @return int 0 when there is none.
     */
    public static function assistant(stdClass $course, int $userid): int {
        global $DB;
        $context = context_course::instance($course->id);
        $groups = people::own_groups((int) $course->id, $userid);
        $teachers = $groups ? get_enrolled_users($context, 'format/atlas:resolveqa', $groups, 'u.id', 'u.id', 0, 0, true) : [];
        $teachers = $teachers ?: get_enrolled_users($context, 'format/atlas:resolveqa', 0, 'u.id', 'u.id', 0, 0, true);
        $candidates = [];
        foreach (array_keys($teachers) as $id) {
            if ((int) $id !== $userid && (!people::is_limited($course, $id) || people::can_see($course, $id, $userid))) {
                $candidates[(int) $id] = (int) has_capability('moodle/course:update', $context, $id);
            }
        }
        if (!$candidates) {
            return 0;
        }
        $candidates = array_keys($candidates, min($candidates), true);
        [$insql, $params] = $DB->get_in_or_equal($candidates, SQL_PARAMS_NAMED);
        $sql = "SELECT assigned_taid, COUNT(id) FROM {format_atlas_qa_threads}
                 WHERE courseid = :courseid AND timeresolved = 0 AND assigned_taid {$insql}
              GROUP BY assigned_taid";
        $open = $DB->get_records_sql_menu($sql, $params + ['courseid' => $course->id]);
        usort($candidates, fn(int $a, int $b): int => [(int) ($open[$a] ?? 0), $a] <=> [(int) ($open[$b] ?? 0), $b]);
        return $candidates[0];
    }

    /**
     * Condition for the questions that a person may read: own ones, those for everybody and those of the own groups.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @return array SQL for the table alias t and parameters.
     */
    private static function readable(stdClass $course, int $userid): array {
        if (!people::is_limited($course, $userid)) {
            return ['t.courseid = :courseid', ['courseid' => $course->id]];
        }
        [$groupsql, $params] = people::group_condition($course, $userid, 't.groupid');
        $sql = "t.courseid = :courseid AND (t.userid = :reader OR t.groupid = 0 OR t.groupid {$groupsql})";
        return [$sql, $params + ['courseid' => $course->id, 'reader' => $userid]];
    }

    /**
     * A question that a person may read.
     *
     * @param stdClass $course Course.
     * @param int $threadid Question.
     * @param int $userid Person.
     * @return stdClass
     */
    public static function get(stdClass $course, int $threadid, int $userid): stdClass {
        global $DB;
        [$where, $params] = self::readable($course, $userid);
        $thread = $DB->get_record_sql(
            "SELECT t.* FROM {format_atlas_qa_threads} t WHERE t.id = :id AND {$where}",
            $params + ['id' => $threadid]
        );
        if (!$thread) {
            throw new \moodle_exception('error_noquestion', 'format_atlas');
        }
        return $thread;
    }

    /**
     * Questions of a section: pinned ones first, then those with most votes.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Person who reads.
     * @return array Data for the template.
     */
    public static function export(stdClass $course, int $sectionid, int $userid): array {
        global $DB;
        [$where, $params] = self::readable($course, $userid);
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT t.*, v.id AS voteid, {$fields}
                  FROM {format_atlas_qa_threads} t
             LEFT JOIN {user} u ON u.id = t.userid
             LEFT JOIN {format_atlas_qa_votes} v ON v.threadid = t.id AND v.userid = :voter
                 WHERE t.sectionid = :sectionid AND {$where}
              ORDER BY t.is_pinned DESC, t.upvotes DESC, t.timecreated DESC, t.id DESC";
        $rows = $DB->get_records_sql($sql, $params + ['voter' => $userid, 'sectionid' => $sectionid], 0, self::SHOWN);
        $context = context_course::instance($course->id);
        $canresolve = has_capability('format/atlas:resolveqa', $context, $userid);
        return array_values(array_map(fn(stdClass $row): array => [
            'id' => (int) $row->id,
            'title' => $row->title,
            'body' => $row->body,
            'answer' => (string) $row->resolution_body,
            'resolved' => (int) $row->timeresolved > 0,
            'pinned' => (bool) $row->is_pinned,
            'votes' => (int) $row->upvotes,
            'voted' => (bool) $row->voteid,
            'canvote' => (int) $row->userid !== $userid,
            'canresolve' => $canresolve,
            'candelete' => $canresolve || ((int) $row->userid === $userid && !$row->timeresolved),
            'mine' => (int) $row->assigned_taid === $userid,
            'author' => (int) $row->userid && $row->firstname !== null
                ? fullname($row, has_capability('moodle/site:viewfullnames', $context, $userid))
                : get_string('unknownuser'),
            'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
        ], $rows));
    }

    /**
     * Adds or takes back the vote of a person.
     *
     * @param stdClass $thread Question.
     * @param int $userid Person.
     * @param bool|null $wanted Whether the vote should exist afterwards, null for the other state than now.
     * @return int Votes.
     */
    public static function vote(stdClass $thread, int $userid, ?bool $wanted = null): int {
        global $DB;
        if ((int) $thread->userid === $userid) {
            throw new \moodle_exception('error_ownvote', 'format_atlas');
        }
        $key = ['threadid' => $thread->id, 'userid' => $userid];
        $exists = $DB->record_exists('format_atlas_qa_votes', $key);
        $wanted ??= !$exists;
        if (!$wanted) {
            $DB->delete_records('format_atlas_qa_votes', $key);
        } else if (!$exists) {
            try {
                $DB->insert_record('format_atlas_qa_votes', (object) ($key + ['timecreated' => time()]));
            } catch (\dml_write_exception $e) {
                debugging('format_atlas: vote exists', DEBUG_DEVELOPER);
            }
        }
        $votes = $DB->count_records('format_atlas_qa_votes', ['threadid' => $thread->id]);
        $DB->set_field(self::TABLE, 'upvotes', $votes, ['id' => $thread->id]);
        return $votes;
    }

    /**
     * Stores the official answer.
     *
     * @param stdClass $course Course.
     * @param stdClass $thread Question.
     * @param int $userid Teacher.
     * @param string $answer Answer.
     * @param bool $pin Whether it stays on top of the section.
     */
    public static function resolve(stdClass $course, stdClass $thread, int $userid, string $answer, bool $pin): void {
        global $DB;
        $answer = text::plain($answer, self::MAX_BODY);
        if ($answer === '') {
            throw new \moodle_exception('error_answer', 'format_atlas');
        }
        $isnew = !$thread->timeresolved;
        $DB->update_record(self::TABLE, (object) [
            'id' => $thread->id, 'resolution_body' => $answer, 'resolved_by' => $userid, 'timeresolved' => time(),
            'is_pinned' => (int) $pin, 'timemodified' => time(),
        ]);
        if ($isnew && (int) $thread->userid !== $userid) {
            notify::answer($course, $thread, $userid);
            webhooks::send($course, 'question.answered', ['question' => $thread->title]);
        }
    }

    /**
     * Best answered question of a section that is not pinned yet.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Teacher who looks.
     * @return int 0 when there is none.
     */
    public static function best_resolved(stdClass $course, int $sectionid, int $userid): int {
        global $DB;
        [$where, $params] = self::readable($course, $userid);
        $sql = "SELECT t.id FROM {format_atlas_qa_threads} t
                 WHERE t.sectionid = :sectionid AND t.timeresolved > 0 AND t.is_pinned = 0 AND {$where}
              ORDER BY t.upvotes DESC, t.id";
        $rows = $DB->get_fieldset_sql($sql, $params + ['sectionid' => $sectionid]);
        return (int) ($rows[0] ?? 0);
    }

    /**
     * Questions with the most votes, as far as somebody may read them.
     *
     * @param stdClass $course Course.
     * @param int $userid Reader.
     * @param int $limit Number of questions.
     * @return stdClass[] Rows with title, upvotes and resolution_body.
     */
    public static function most_wanted(stdClass $course, int $userid, int $limit): array {
        global $DB;
        [$where, $params] = self::readable($course, $userid);
        $sql = "SELECT t.id, t.title, t.upvotes, t.resolution_body
                  FROM {format_atlas_qa_threads} t
                 WHERE {$where}
              ORDER BY t.upvotes DESC, t.id";
        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Pins an answered question.
     *
     * @param stdClass $thread Question.
     */
    public static function pin(stdClass $thread): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $thread->id, 'is_pinned' => 1, 'timemodified' => time()]);
    }
}
