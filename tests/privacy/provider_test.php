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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use format_atlas\local\governance\audit_log;
use format_atlas\local\governance\record;
use format_atlas\local\pods;
use format_atlas\local\pulse;
use format_atlas\local\qa;
use format_atlas\local\state;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests of export and erasure.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var string[] Tables with a column userid. */
    private const TABLES = ['user_state', 'pulse_signals', 'pod_members', 'portfolios', 'qa_votes', 'qa_threads', 'audit_log'];

    /** @var \stdClass Course. */
    private $course;

    /** @var int[] Two learners. */
    private array $people = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $generator->create_atlas_course(1, ['auditlog' => 1]);
        $courseid = (int) $this->course->id;
        $section = $generator->section($this->course, 1);
        $format = \core_courseformat\base::instance($courseid);
        $threads = [];
        foreach ([0, 1] as $i) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => "Learner$i"]);
            $this->people[$i] = $userid = (int) $user->id;
            $generator->finish_section($this->course, 1, $user);
            state::set($courseid, $userid, ['presence_optin' => 1]);
            pulse::set($courseid, $section, 0, $userid, 'dense');
            pulse::set_muddiest($courseid, $section, $userid, "note$i");
            pods::join($this->course, $section, $userid);
            record::issue($format, $user);
            foreach (['open', 'answered'] as $title) {
                $threads[$i][$title] = $generator->create_question([
                    'course' => $courseid, 'section' => 1, 'userid' => $userid, 'title' => "$title$i", 'body' => 'Body',
                ]);
            }
            qa::resolve($this->course, qa::get($this->course, $threads[$i]['answered'], 2), 2, 'Because', false);
        }
        foreach ([0, 1] as $i) {
            qa::vote(qa::get($this->course, $threads[1 - $i]['answered'], 2), $this->people[$i]);
        }
    }

    /**
     * Number of rows of a person in all tables.
     *
     * @param int $userid Person.
     * @return int[]
     */
    private function rows(int $userid): array {
        global $DB;
        $count = fn(string $table): int => $DB->count_records('format_atlas_' . $table, ['userid' => $userid]);
        return array_combine(self::TABLES, array_map($count, self::TABLES));
    }

    /**
     * All tables with a person are declared, with texts that exist.
     */
    public function test_metadata(): void {
        global $DB;
        $declared = [];
        foreach (provider::get_metadata(new collection('format_atlas'))->get_collection() as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'format_atlas'), $item->get_summary());
            foreach ((array) $item->get_privacy_fields() as $text) {
                $this->assertTrue(get_string_manager()->string_exists($text, 'format_atlas'), $text);
            }
            $declared[] = $item->get_name();
        }
        foreach ($DB->get_tables(false) as $table) {
            if (strpos($table, 'format_atlas_') === 0 && isset($DB->get_columns($table)['userid'])) {
                $this->assertContains($table, $declared);
            }
        }
    }

    /**
     * The export holds the data of one person and nothing of the other.
     */
    public function test_export(): void {
        $context = \context_course::instance($this->course->id);
        $contexts = provider::get_contexts_for_userid($this->people[0])->get_contextids();
        $this->assertEquals([$context->id], $contexts);
        $userlist = new userlist($context, 'format_atlas');
        provider::get_users_in_context($userlist);
        foreach ($this->people as $id) {
            $this->assertContains($id, $userlist->get_userids());
        }
        $this->export_context_data_for_user($this->people[0], $context, 'format_atlas');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $all = json_encode($this->collect($writer), JSON_UNESCAPED_SLASHES);
        foreach (['open0', 'answered0', 'note0', 'Learner0'] as $text) {
            $this->assertStringContainsString($text, $all);
        }
        foreach (['open1', 'note1', 'Learner1'] as $text) {
            $this->assertStringNotContainsString($text, $all);
        }
    }

    /**
     * Everything that was exported.
     *
     * @param object $writer Writer.
     * @return array
     */
    private function collect(object $writer): array {
        $property = new \ReflectionProperty($writer, 'data');
        $property->setAccessible(true);
        return json_decode(json_encode($property->getValue($writer)), true) ?? [];
    }

    /**
     * Erasing one person leaves the other alone and keeps the audit log valid.
     */
    public function test_erasure(): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        $courseid = (int) $this->course->id;
        audit_log::seal($courseid);
        $total = $DB->count_records(audit_log::TABLE);
        $before = $this->rows($this->people[1]);
        $this->assertNotContains(0, $before);
        $user = \core_user::get_user($this->people[0]);
        provider::delete_data_for_user(new approved_contextlist($user, 'format_atlas', [$context->id]));
        $this->assertSame([0], array_values(array_unique($this->rows($this->people[0]))));
        $this->assertSame($before, $this->rows($this->people[1]));
        $this->assertSame($total, $DB->count_records(audit_log::TABLE));
        $this->assertSame(0, audit_log::verify($courseid)['broken']);
        // The answered question helps others and stays without its author and text; the vote is gone.
        $titles = $DB->get_fieldset_select('format_atlas_qa_threads', 'title', '1 = 1 ORDER BY id');
        $this->assertSame([get_string('qa_erased', 'format_atlas'), 'open1', 'answered1'], $titles);
        $this->assertEquals(0, $DB->get_field('format_atlas_qa_threads', 'upvotes', ['title' => 'answered1']));

        provider::delete_data_for_users(new approved_userlist($context, 'format_atlas', [$this->people[1]]));
        $this->assertSame([0], array_values(array_unique($this->rows($this->people[1]))));
    }

    /**
     * Erasing a whole course.
     */
    public function test_erasure_of_a_course(): void {
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        foreach ($this->people as $id) {
            $this->assertSame([0], array_values(array_unique($this->rows($id))));
        }
        provider::delete_data_for_all_users_in_context(\context_system::instance());
    }
}
