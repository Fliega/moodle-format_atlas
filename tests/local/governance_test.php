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

use format_atlas\local\governance\audit_log;
use format_atlas\local\governance\blueprint;
use format_atlas\local\governance\insights;
use format_atlas\local\governance\locks;
use format_atlas\local\governance\mentor;
use format_atlas\local\governance\nudge;
use format_atlas\local\governance\preflight;
use format_atlas\local\governance\record;
use format_atlas\local\governance\rollover;
use format_atlas\local\governance\signoff;

#[\PHPUnit\Framework\Attributes\CoversClass(audit_log::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(insights::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(locks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mentor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(nudge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(preflight::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(record::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(rollover::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(signoff::class)]
/**
 * Tests of the pages for institutions.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\governance\audit_log
 * @covers \format_atlas\local\governance\blueprint
 * @covers \format_atlas\local\governance\insights
 * @covers \format_atlas\local\governance\locks
 * @covers \format_atlas\local\governance\mentor
 * @covers \format_atlas\local\governance\nudge
 * @covers \format_atlas\local\governance\preflight
 * @covers \format_atlas\local\governance\record
 * @covers \format_atlas\local\governance\rollover
 * @covers \format_atlas\local\governance\signoff
 */
final class governance_test extends \advanced_testcase {
    /** @var \format_atlas_generator Test data. */
    private $generator;

    /** @var \stdClass Course. */
    private $course;

    /** @var \stdClass Learner. */
    private $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $this->generator->create_atlas_course(2, ['auditlog' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol(
            $this->course,
            'student',
            ['firstname' => 'Ann', 'lastname' => 'Lee']
        );
    }

    /**
     * Course format of the course.
     *
     * @return \format_atlas
     */
    private function format(): \format_atlas {
        return \core_courseformat\base::instance($this->course->id);
    }

    /**
     * Opening a page for the first time is no withdrawn completion, but a removed tick is.
     */
    public function test_audit_log_first_view(): void {
        global $DB;
        $course = get_course($this->course->id);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1,
        ]);
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $completion = new \completion_info($course);
        $this->setUser($this->student);
        $completion->set_module_viewed($cm, $this->student->id);
        $where = ['itemid' => $cm->id, 'userid' => $this->student->id];
        $keys = fn(): array => array_values($DB->get_fieldset_select(
            audit_log::TABLE,
            'event_key',
            'itemid = :itemid AND userid = :userid ORDER BY id',
            $where
        ));
        $this->assertSame(['completed'], $keys());
        $this->setAdminUser();
        $completion->update_state($cm, COMPLETION_INCOMPLETE, $this->student->id, true);
        $this->assertSame(['completed', 'reopened'], $keys());
    }

    /**
     * Changed, removed and added entries are noticed.
     */
    public function test_audit_log(): void {
        global $DB;
        $courseid = (int) $this->course->id;
        $this->generator->finish_section($this->course, 1, $this->student);
        $this->assertSame(2, $DB->count_records(audit_log::TABLE, ['event_key' => 'completed', 'userid' => $this->student->id]));
        audit_log::add($courseid, (int) $this->student->id, 'record', 0, ['b' => 1, 'a' => 2]);
        $this->assertSame(3, audit_log::seal($courseid));
        $this->assertSame(0, audit_log::seal($courseid));
        audit_log::add($courseid, 0, 'synced', 0);
        $state = audit_log::verify($courseid);
        $this->assertSame([4, 3, 0], [$state['total'], $state['sealed'], $state['broken']]);

        $rows = $DB->get_records(audit_log::TABLE, ['courseid' => $courseid], 'id');
        [$first, $second, $third] = array_values($rows);
        // The person can be removed without breaking the chain.
        $DB->set_field(audit_log::TABLE, 'userid', 0, ['id' => $first->id]);
        $this->assertSame(0, audit_log::verify($courseid)['broken']);
        $DB->set_field(audit_log::TABLE, 'timecreated', 5, ['id' => $second->id]);
        $this->assertSame((int) $second->id, audit_log::verify($courseid)['broken']);
        $DB->update_record(audit_log::TABLE, $second);
        $DB->delete_records(audit_log::TABLE, ['id' => $second->id]);
        $this->assertSame((int) $third->id, audit_log::verify($courseid)['broken']);
        $this->expectException(\coding_exception::class);
        audit_log::add($courseid, 0, 'nonsense', 0);
    }

    /**
     * Details of an entry are shown in words, while the stored form stays as it is.
     */
    public function test_audit_log_details(): void {
        global $DB;
        $courseid = (int) $this->course->id;
        $modinfo = get_fast_modinfo($courseid);
        $modinfo->get_cms();
        $describe = function (array $details) use ($DB, $courseid, $modinfo): string {
            audit_log::add($courseid, 0, 'synced', 0, $details);
            $rows = audit_log::rows($courseid, 0, 1);
            $row = $rows->current();
            $rows->close();
            $this->assertEquals($details, json_decode($row->metadata_json, true));
            return audit_log::describe($row, $modinfo)['details'];
        };
        $this->assertSame('', $describe(['state' => COMPLETION_COMPLETE, 'byother' => 0]));
        $this->assertSame('set by another person', $describe(['state' => COMPLETION_COMPLETE, 'byother' => 1]));
        $this->assertSame('replaced: 2, version 7', $describe(['replaced' => 2, 'version' => 7]));
        $this->assertSame('dates moved by 0 days', $describe(['days' => 0, 'cleared' => 0]));
    }

    /**
     * A record holds finished sections only, and any change makes it invalid.
     */
    public function test_record(): void {
        global $DB;
        $this->generator->create_section_detail([
            'course' => $this->course->id, 'section' => 1, 'credit_value' => 0.5, 'credit_framework' => 'ects',
            'skills' => [['framework' => 'esco', 'code' => 'S2.7', 'label' => 'analyse data']],
        ]);
        $this->generator->finish_section($this->course, 1, $this->student);
        $document = record::issue($this->format(), $this->student);
        $this->assertSame('Ann Lee', $document['learner']);
        $this->assertCount(1, $document['sections']);
        $this->assertSame('Science A & B', $document['course']);
        // Mastery is unknown without graded work, so no skill is claimed.
        $this->assertSame([], $document['skills']);
        $found = record::find($document['code']);
        $this->assertSame($document['fingerprint'], $found['fingerprint']);
        $this->assertSame($document['fingerprint'], record::fingerprint($found));
        $this->assertNull(record::find(strtoupper($document['code'])));
        $this->assertNull(record::find(''));
        $pdf = record::pdf($document);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));

        [$issued] = record::issued((int) $this->course->id, (int) $this->student->id);
        $row = $DB->get_record('format_atlas_portfolios', ['id' => $issued['id']]);
        $DB->set_field(
            'format_atlas_portfolios',
            'payload_json',
            str_replace('Ann', 'Ben', $row->payload_json),
            ['id' => $row->id]
        );
        $this->assertNull(record::find($document['code']));
        // Somebody else cannot withdraw it.
        record::withdraw((int) $this->course->id, 2, $issued['id']);
        $this->assertSame(1, $DB->count_records('format_atlas_portfolios'));
        record::withdraw((int) $this->course->id, (int) $this->student->id, $issued['id']);
        $this->assertSame(0, $DB->count_records('format_atlas_portfolios'));
    }

    /**
     * Confirming is possible once and only after the work.
     */
    public function test_signoff(): void {
        $courseid = (int) $this->course->id;
        $section = $this->generator->section($this->course, 1);
        $userid = (int) $this->student->id;
        $this->assertNull(signoff::export($courseid, $section, $userid));
        $this->generator->create_section_detail(['course' => $courseid, 'section' => 1, 'signoff_required' => 1]);
        try {
            signoff::confirm($courseid, $section, $userid);
            $this->fail('Too early');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_signoffearly', $e->errorcode);
        }
        $this->generator->finish_section($this->course, 1, $this->student);
        signoff::confirm($courseid, $section, $userid);
        signoff::confirm($courseid, $section, $userid);
        global $DB;
        $this->assertSame(1, $DB->count_records(audit_log::TABLE, ['event_key' => 'signoff']));
        $this->assertNotSame('', signoff::export($courseid, $section, $userid)['confirmed']);
    }

    /**
     * Risk, absence and people who stopped.
     */
    public function test_insights(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $away = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator->finish_section($this->course, 1, $this->student);
        $DB->insert_record('user_lastaccess', (object) [
            'userid' => $this->student->id, 'courseid' => $this->course->id, 'timeaccess' => time(),
        ]);
        $cmid = get_fast_modinfo($this->course)->sections[1][0];
        $DB->set_field('course_modules', 'completionexpected', time() - DAYSECS, ['id' => $cmid]);
        rebuild_course_cache($this->course->id, true);
        $learners = insights::get($this->course, (int) $teacher->id)['learners'];
        $this->assertSame([50, 0, 0, false], [
            $learners[$this->student->id]['percent'], $learners[$this->student->id]['overdue'],
            $learners[$this->student->id]['risk'], $learners[$this->student->id]['stalled'],
        ]);
        // Absent for long (40) and all of the due work missing (35).
        $this->assertSame(
            [0, 1, 75],
            [$learners[$away->id]['percent'], $learners[$away->id]['overdue'], $learners[$away->id]['risk']]
        );
        $DB->set_field('course_modules_completion', 'timemodified', time() - 9 * DAYSECS, ['userid' => $this->student->id]);
        $this->assertTrue(insights::get($this->course, (int) $teacher->id)['learners'][$this->student->id]['stalled']);
    }

    /**
     * Reminders reach only the own learners, once in three days, with their names filled in.
     */
    public function test_nudge(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $outsider = $this->getDataGenerator()->create_user();
        $messages = $this->redirectMessages();
        $ids = [(int) $this->student->id, (int) $this->student->id, (int) $outsider->id, (int) $teacher->id];
        $this->assertSame(1, nudge::send($this->course, (int) $teacher->id, $ids, 'Hello {name}, next: {activity} <b>x</b>'));
        [$message] = $messages->get_messages();
        $this->assertStringContainsString('Hello Ann, next: Reading 1', $message->fullmessage);
        $this->assertSame(0, nudge::send($this->course, (int) $teacher->id, $ids, 'Again'));
        $this->expectException(\moodle_exception::class);
        nudge::send($this->course, (int) $teacher->id, $ids, '  ');
    }

    /**
     * A mentor sees the assigned people only.
     */
    public function test_mentor(): void {
        $other = $this->getDataGenerator()->create_user();
        $parent = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability(mentor::CAPABILITY, CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $parent->id, \context_user::instance($this->student->id)->id);
        $this->setUser($parent);
        $this->assertSame([(int) $this->student->id], array_map('intval', array_keys(mentor::supervised((int) $parent->id))));
        $this->assertTrue(mentor::can_view((int) $this->student->id));
        $this->assertFalse(mentor::can_view((int) $other->id));
        $this->assertFalse(mentor::can_view(0));
        $this->assertFalse(mentor::supervises_anyone((int) $other->id));
    }

    /**
     * Locked sections are copied, protected, renewed and released.
     */
    public function test_blueprint(): void {
        global $DB;
        $child = $this->generator->create_atlas_course(1);
        $teacher = $this->getDataGenerator()->create_and_enrol($child, 'editingteacher');
        $this->generator->create_section_detail([
            'course' => $this->course->id, 'section' => 1, 'is_blueprint_locked' => 1, 'outcomes' => 'Read',
        ]);
        $admin = (int) get_admin()->id;
        $linkid = blueprint::link((int) $this->course->id, (int) $child->id, $admin);
        $counts = blueprint::sync($linkid);
        $this->assertSame([1, 2, 0], [$counts['sections'], $counts['created'], $counts['replaced']]);
        $modinfo = get_fast_modinfo($child);
        [$copyid] = locks::sections((int) $child->id);
        $copy = $modinfo->get_section_info_by_id($copyid);
        $this->assertCount(2, $modinfo->sections[$copy->section]);
        $this->assertSame('Read', section_meta::get($copyid)->outcomes);
        $context = \context_module::instance($modinfo->sections[$copy->section][0]);
        $this->assertFalse(has_capability('moodle/course:manageactivities', $context, $teacher));
        $this->assertFalse(locks::can_change_section((int) $child->id, $copyid));
        $this->assertTrue(locks::can_change_section((int) $child->id, $this->generator->section($child, 1)));

        // Only what has changed is copied again.
        $counts = blueprint::sync($linkid);
        $this->assertSame([0, 0], [$counts['created'], $counts['replaced']]);
        $page = $DB->get_record('page', ['name' => 'Reading 1', 'course' => $this->course->id]);
        $DB->set_field('page', 'content', 'New text', ['id' => $page->id]);
        $this->assertSame([0, 1], array_values(array_intersect_key(blueprint::sync($linkid), ['created' => 1, 'replaced' => 1])));
        $this->assertTrue($DB->record_exists_select(
            'page',
            'course = ? AND ' . $DB->sql_compare_text('content') . ' = ?',
            [$child->id, 'New text']
        ));
        $modinfo = get_fast_modinfo($child);
        $names = array_map(fn(int $id): string => $modinfo->get_cm($id)->name, $modinfo->sections[$copy->section]);
        $this->assertSame(['Reading 1', 'Practice 1'], $names);

        blueprint::unlink((int) $this->course->id, $linkid);
        $this->assertTrue(locks::can_change_section((int) $child->id, $copyid));
        $context = \context_module::instance($modinfo->sections[$copy->section][0]);
        $this->assertTrue(has_capability('moodle/course:manageactivities', $context, $teacher));
    }

    /**
     * Links need the right in both courses and never form a chain.
     */
    public function test_blueprint_links(): void {
        $child = $this->generator->create_atlas_course(1);
        $third = $this->generator->create_atlas_course(1);
        $admin = (int) get_admin()->id;
        blueprint::link((int) $this->course->id, (int) $child->id, $admin);
        foreach ([[$child, $third], [$third, $this->course], [$third, $child], [$third, $third]] as [$from, $to]) {
            try {
                blueprint::link((int) $from->id, (int) $to->id, $admin);
                $this->fail('A chain');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_link', $e->errorcode);
            }
        }
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->expectException(\required_capability_exception::class);
        blueprint::link((int) $this->course->id, (int) $third->id, (int) $manager->id);
    }

    /**
     * A queued copy stops when the person has lost the right.
     */
    public function test_blueprint_task_checks_rights(): void {
        global $DB;
        $child = $this->generator->create_atlas_course(1);
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($manager->id, $this->course->id, 'manager');
        $this->getDataGenerator()->enrol_user($manager->id, $child->id, 'manager');
        $this->generator->create_section_detail(['course' => $this->course->id, 'section' => 1, 'is_blueprint_locked' => 1]);
        $linkid = blueprint::link((int) $this->course->id, (int) $child->id, (int) $manager->id);
        \format_atlas\task\sync_blueprint::queue($linkid);
        role_unassign_all(['userid' => $manager->id, 'contextid' => \context_course::instance($child->id)->id]);
        $this->expectOutputRegex('/no right any more/');
        $this->runAdhocTasks(\format_atlas\task\sync_blueprint::class);
        $this->assertSame(0, $DB->count_records('format_atlas_blueprint_map'));
    }

    /**
     * The next term: dates move, and the work of learners goes only when asked for.
     */
    public function test_rollover(): void {
        global $DB;
        $section = $this->generator->section($this->course, 1);
        $courseid = (int) $this->course->id;
        $this->generator->finish_section($this->course, 1, $this->student);
        $this->generator->create_question(
            ['course' => $courseid, 'section' => 1, 'userid' => $this->student->id, 'title' => 'Open']
        );
        $id = $this->generator->create_question([
            'course' => $courseid, 'section' => 1, 'userid' => $this->student->id, 'title' => 'Answered',
        ]);
        qa::resolve($this->course, qa::get($this->course, $id, 2), 2, 'Yes', false);
        $begin = time();
        live::save(
            $courseid,
            $section,
            ['timestart' => $begin, 'timeend' => $begin + 60, 'recordingurl' => 'https://example.org/f']
        );
        $brief = rollover::brief($this->format(), 2);
        $this->assertCount(2, $brief['questions']);
        $this->assertStringContainsString('Science A & B', rollover::markdown($this->format(), $brief));

        $start = (int) $this->course->startdate + 180 * DAYSECS;
        rollover::run($this->course, $start, false, 2);
        $this->assertEquals($start, $DB->get_field('course', 'startdate', ['id' => $courseid]));
        $row = $DB->get_record('format_atlas_live_sessions', ['courseid' => $courseid]);
        $this->assertEquals($begin + 180 * DAYSECS, $row->timestart);
        $this->assertNull($row->recordingurl);
        $this->assertSame(2, $DB->count_records('course_modules_completion'));

        rollover::run(get_course($courseid, false), $start, true, 2);
        $this->assertSame(0, $DB->count_records('course_modules_completion'));
        $this->assertSame(0, $DB->count_records(state::TABLE, ['courseid' => $courseid]));
        $threads = array_values($DB->get_records('format_atlas_qa_threads', ['courseid' => $courseid]));
        $this->assertSame(['Answered', 0], [$threads[0]->title, (int) $threads[0]->userid]);
        $this->assertCount(1, $threads);
    }

    /**
     * The check finds what is missing.
     */
    public function test_preflight(): void {
        $this->assertNotSame([], preflight::run($this->format()));
    }
}
