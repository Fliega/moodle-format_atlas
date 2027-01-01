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

#[\PHPUnit\Framework\Attributes\CoversClass(qa::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pods::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(presence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pulse::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(people::class)]
/**
 * Tests of questions, pods, presence and signals, with a look at separate groups.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\qa
 * @covers \format_atlas\local\pods
 * @covers \format_atlas\local\presence
 * @covers \format_atlas\local\pulse
 * @covers \format_atlas\local\people
 */
final class social_test extends \advanced_testcase {
    /** @var \format_atlas_generator Test data. */
    private $generator;

    /** @var \stdClass Course. */
    private $course;

    /** @var int First section. */
    private int $section;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $this->generator->create_atlas_course(2);
        $this->section = $this->generator->section($this->course, 1);
    }

    /**
     * Enrols a person and puts it into a group.
     *
     * @param string $role Role.
     * @param int $groupid Group, 0 for none.
     * @return int
     */
    private function person(string $role, int $groupid = 0): int {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        if ($groupid) {
            groups_add_member($groupid, $user->id);
        }
        return (int) $user->id;
    }

    /**
     * Switches separate groups on and creates two groups.
     *
     * @return int[]
     */
    private function separate(): array {
        update_course((object) ['id' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $this->course = get_course($this->course->id);
        $make = fn(): int => (int) $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        return [$make(), $make()];
    }

    /**
     * Asks a question.
     *
     * @param int $userid Person.
     * @param string $title Title.
     * @return int
     */
    private function ask(int $userid, string $title = 'Why?'): int {
        return $this->generator->create_question([
            'course' => $this->course->id, 'section' => 1, 'userid' => $userid, 'title' => $title,
        ]);
    }

    /**
     * Titles that somebody can read.
     *
     * @param int $userid Reader.
     * @return string[]
     */
    private function titles(int $userid): array {
        $titles = array_column(qa::export($this->course, $this->section, $userid), 'title');
        sort($titles);
        return $titles;
    }

    /**
     * Questions stay in the group in which they were asked.
     */
    public function test_questions_in_separate_groups(): void {
        [$red, $blue] = $this->separate();
        $ann = $this->person('student', $red);
        $ben = $this->person('student', $blue);
        $kim = $this->person('student', $red);
        $loner = $this->person('student');
        $other = $this->person('student');
        $tutor = $this->person('teacher', $blue);
        $lost = $this->person('teacher');
        $teacher = $this->person('editingteacher');
        $id = $this->ask($ann, 'red');
        $this->ask($ben, 'blue');
        $this->ask($loner, 'none');
        $this->assertSame(['red'], $this->titles($ann));
        $this->assertSame(['red'], $this->titles($kim));
        $this->assertSame(['blue'], $this->titles($ben));
        $this->assertSame(['blue'], $this->titles($tutor));
        // Nobody without a group sees what others without a group ask.
        $this->assertSame(['none'], $this->titles($loner));
        $this->assertSame([], $this->titles($other));
        $this->assertSame([], $this->titles($lost));
        $this->assertSame(['blue', 'none', 'red'], $this->titles($teacher));
        $this->assertCount(1, qa::most_wanted($this->course, $tutor, 10));
        $this->assertCount(3, qa::most_wanted($this->course, $teacher, 10));

        $this->expectExceptionMessage(get_string('error_noquestion', 'format_atlas'));
        qa::get($this->course, $id, $ben);
    }

    /**
     * A question goes to the teacher of the group with the fewest open ones.
     */
    public function test_assistant(): void {
        $messages = $this->redirectMessages();
        [$red, $blue] = $this->separate();
        $student = $this->person('student', $red);
        $lead = $this->person('editingteacher', $red);
        $first = $this->person('teacher', $red);
        $second = $this->person('teacher', $red);
        $this->person('teacher', $blue);
        $this->assertSame($first, qa::assistant($this->course, $student));
        $this->ask($student);
        $this->assertSame($second, qa::assistant($this->course, $student));
        $this->assertNotSame($lead, qa::assistant($this->course, $student));
        $sent = array_values(array_filter($messages->get_messages(), fn($one): bool => $one->component === 'format_atlas'));
        $this->assertCount(1, $sent);
        $this->assertEquals($first, $sent[0]->useridto);
    }

    /**
     * Votes, answers and pins.
     */
    public function test_votes_and_answers(): void {
        $this->redirectMessages();
        $ann = $this->person('student');
        $ben = $this->person('student');
        $teacher = $this->person('editingteacher');
        $id = $this->ask($ann, 'Is p<0.05 & <b>bold</b> enough?');
        $thread = qa::get($this->course, $id, $ben);
        $this->assertStringContainsString('p<0.05 &', $thread->title);
        $this->assertSame(1, qa::vote($thread, $ben));
        $this->assertSame(0, qa::vote($thread, $ben));
        qa::resolve($this->course, $thread, $teacher, 'Read chapter 2', true);
        [$row] = qa::export($this->course, $this->section, $ben);
        $this->assertTrue($row['resolved'] && $row['pinned'] && $row['canvote'] && !$row['canresolve'] && !$row['candelete']);
        $this->assertSame('Read chapter 2', $row['answer']);

        $this->expectExceptionMessage(get_string('error_ownvote', 'format_atlas'));
        qa::vote($thread, $ann);
    }

    /**
     * There is a limit per day.
     */
    public function test_question_limit(): void {
        $student = $this->person('student');
        for ($i = 0; $i < qa::PER_DAY; $i++) {
            $this->ask($student, "Question $i");
        }
        $this->expectExceptionMessage(get_string('error_toomany', 'format_atlas'));
        $this->ask($student);
    }

    /**
     * Pods are filled up before a new one starts, and never mix groups.
     */
    public function test_pods(): void {
        global $DB;
        [$red, $blue] = $this->separate();
        for ($i = 0; $i < pods::LARGEST + 1; $i++) {
            $members[] = $id = $this->person('student', $red);
            pods::join($this->course, $this->section, $id);
            pods::join($this->course, $this->section, $id);
        }
        $ben = $this->person('student', $blue);
        pods::join($this->course, $this->section, $ben);
        $this->assertSame(3, $DB->count_records('format_atlas_study_pods'));
        $this->assertCount(pods::LARGEST, pods::export($this->course, $this->section, $members[0])['members']);
        $this->assertCount(1, pods::export($this->course, $this->section, $ben)['members']);
        pods::leave($this->section, $ben);
        $this->assertFalse(pods::export($this->course, $this->section, $ben)['joined']);
        $this->assertSame(2, $DB->count_records('format_atlas_study_pods'));
        $DB->set_field('format_atlas_study_pods', 'expires_at', time() - 1);
        $this->assertFalse(pods::export($this->course, $this->section, $members[0])['joined']);
        pods::expire();
        $this->assertSame(0, $DB->count_records('format_atlas_study_pods') + $DB->count_records('format_atlas_pod_members'));
        // Without a group there is nobody to work with.
        $loner = $this->person('student');
        $this->assertTrue(pods::export($this->course, $this->section, $loner)['nogroup']);
        $this->expectExceptionMessage(get_string('pod_nogroup', 'format_atlas'));
        pods::join($this->course, $this->section, $loner);
    }

    /**
     * Only people who agreed are counted, and only for those who agreed as well.
     */
    public function test_presence(): void {
        [$red, $blue] = $this->separate();
        course_get_format($this->course)->update_course_format_options(['showpresence' => 1]);
        $ann = $this->person('student', $red);
        foreach ([[$red, true], [$red, false], [$blue, true]] as [$group, $agrees]) {
            $id = $this->person('student', $group);
            presence::set((int) $this->course->id, $id, $agrees);
            habits::beat($this->course, $id, $this->section);
        }
        $this->assertSame(0, presence::export($this->course, $this->section, $ann)['others']);
        presence::set((int) $this->course->id, $ann, true);
        $this->assertSame(1, presence::export($this->course, $this->section, $ann)['others']);
        presence::set((int) $this->course->id, $id, false);
        $this->assertEquals(0, state::get((int) $this->course->id, $id)->presence_sectionid);
    }

    /**
     * Signals can be changed and taken back. Teachers see them from five people on.
     */
    public function test_signals(): void {
        $teacher = $this->person('editingteacher');
        $courseid = (int) $this->course->id;
        for ($i = 1; $i <= people::MINIMUM; $i++) {
            $this->assertSame([], pulse::totals($this->course, $teacher));
            $id = $this->person('student');
            pulse::set($courseid, $this->section, 0, $id, 'clear');
            pulse::set($courseid, $this->section, 0, $id, 'dense');
            pulse::set_muddiest($courseid, $this->section, $id, "Step <i>$i</i>");
        }
        $totals = pulse::totals($this->course, $teacher)[$this->section];
        $this->assertSame([0, 5, 5], [$totals['clear'], $totals['dense'], $totals['people']]);
        $this->assertCount(5, pulse::muddiest($this->course, $this->section, $teacher));
        // The second press takes a signal back.
        $this->assertSame('', pulse::set($courseid, $this->section, 0, $id, 'dense'));
        $this->assertSame([], pulse::totals($this->course, $teacher));
        // A tutor of another group sees nothing.
        $this->separate();
        $this->assertSame([], pulse::muddiest($this->course, $this->section, $this->person('teacher')));
        $this->expectException(\invalid_parameter_exception::class);
        pulse::set($courseid, $this->section, 0, $id, 'muddiest');
    }

    /**
     * Whom a tutor sees.
     */
    public function test_people(): void {
        [$red, $blue] = $this->separate();
        $ann = $this->person('student', $red);
        $this->person('student', $blue);
        $tutor = $this->person('teacher', $red);
        $this->assertSame([$ann], people::learners($this->course, $tutor));
        $this->assertSame([], people::learners($this->course, $tutor, $blue));
        $this->assertSame([], people::learners($this->course, $this->person('teacher')));
        $this->assertCount(2, people::learners($this->course, $this->person('editingteacher')));
        $this->assertFalse(people::is_learner((int) $this->course->id, $tutor));
    }
}
