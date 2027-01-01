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

namespace format_atlas\external;

use core_external\external_api;
use format_atlas\local\graph;
use format_atlas\local\state;

#[\PHPUnit\Framework\Attributes\CoversClass(base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_lens::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(kickstart::class)]
/**
 * Tests of the web services, above all of who may do what.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\external\base
 * @covers \format_atlas\external\get_lens
 * @covers \format_atlas\external\kickstart
 */
final class external_test extends \advanced_testcase {
    /** @var \format_atlas_generator Test data. */
    private $generator;

    /** @var \stdClass Course. */
    private $course;

    /** @var \stdClass Learner. */
    private $student;

    /** @var \stdClass Teacher. */
    private $teacher;

    /** @var int First section. */
    private int $section;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $this->generator->create_atlas_course(3, ['showpods' => 1, 'showpresence' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->section = $this->generator->section($this->course, 1);
    }

    /**
     * Calls a function as somebody and checks the result against its description.
     *
     * @param \stdClass|null $user Person, null for a guest.
     * @param string $name Function without the prefix.
     * @param array $args Values after the course.
     * @return mixed
     */
    private function call(?\stdClass $user, string $name, array $args = []) {
        $user ? $this->setUser($user) : $this->setGuestUser();
        \format_atlas_generator::forget();
        $class = 'format_atlas\\external\\' . $name;
        $names = array_keys($class::execute_parameters()->keys);
        $values = $class::validate_parameters(
            $class::execute_parameters(),
            array_combine(array_slice($names, 0, count($args) + 1), [$this->course->id, ...$args])
        );
        return external_api::clean_returnvalue($class::execute_returns(), $class::execute(...array_values($values)));
    }

    /**
     * Functions that belong to teachers, with values.
     *
     * @return array
     */
    public static function teacher_functions(): array {
        return [
            'kickstart' => ['kickstart', ['university', 'scholar', "Week 1: A\n- B", false]],
            'kickstart, only to look' => ['kickstart', ['', '', 'Week 1: A', true]],
            'heal' => ['heal_section', ['SECTION', 'split']],
            'delete a rule' => ['delete_rule', [1]],
            'answer a question' => ['resolve_question', [1, 'Yes', false]],
            'timer' => ['set_timer', ['SECTION', 5, '']],
            'live screen' => ['get_live', ['SECTION']],
            'invented learner' => ['get_lens', ['bento', 0, 'struggling']],
        ];
    }

    /**
     * Learners and guests are refused.
     *
     * @dataProvider teacher_functions
     * @param string $name Function.
     * @param array $args Values.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('teacher_functions')]
    public function test_teachers_only(string $name, array $args): void {
        $args = array_map(fn($value) => $value === 'SECTION' ? $this->section : $value, $args);
        foreach ([$this->student, null, $this->getDataGenerator()->create_user()] as $user) {
            try {
                $this->call($user, $name, $args);
                $this->fail("$name was allowed");
            } catch (\required_capability_exception | \require_login_exception $e) {
                $this->assertNotSame('', $e->errorcode);
            }
        }
    }

    /**
     * Functions that only learners use.
     */
    public function test_learners_only(): void {
        $functions = [
            'ask_question' => [$this->section, 'Why?', ''], 'set_signal' => [$this->section, 0, 'clear'],
            'set_pod' => [$this->section, true], 'set_presence' => [true], 'heartbeat' => [$this->section],
            'set_muddiest' => [$this->section, 'x'], 'review_card' => [1, 3], 'vote_question' => [1],
            'finish_refresh' => [], 'write_catchup' => [], 'confirm_section' => [$this->section],
        ];
        foreach ($functions as $name => $args) {
            foreach ([null, $this->getDataGenerator()->create_user()] as $user) {
                try {
                    $this->call($user, $name, $args);
                    $this->fail("$name was allowed");
                } catch (\moodle_exception $e) {
                    $this->assertContains($e->errorcode, ['nopermissions', 'requireloginerror', 'notenrolled'], $name);
                }
            }
        }
    }

    /**
     * Every view works for learners and teachers, with locked sections and awkward names.
     */
    public function test_views(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        \core_courseformat\formatactions::section($this->course)->update(
            get_fast_modinfo($this->course)->get_section_info(1),
            ['name' => 'A & B <script>alert(1)</script>', 'summary' => '<p>Text</p><script>alert(2)</script>']
        );
        $this->generator->finish_section($this->course, 1, $this->student);
        foreach (array_keys(\format_atlas\local\lenses::all()) as $lens) {
            foreach ([$this->student, $this->teacher] as $user) {
                $html = $this->call($user, 'get_lens', [$lens])['html'];
                $this->assertNotSame('', trim($html), $lens);
                $this->assertStringNotContainsString('<script>alert', $html);
                $this->assertStringNotContainsString('&amp;amp;', $html);
            }
        }
        $this->assertSame($lens, state::get((int) $this->course->id, (int) $this->student->id)->active_lens);
        // A teacher who only looks leaves no trace as a learner.
        $this->assertSame(0, state::get((int) $this->course->id, (int) $this->teacher->id)->id);
        foreach (['struggling', 'advanced'] as $mode) {
            $this->assertNotSame('', $this->call($this->teacher, 'get_lens', ['bento', 0, $mode])['html']);
        }
        $this->expectException(\invalid_parameter_exception::class);
        $this->call($this->student, 'get_lens', ['other']);
    }

    /**
     * Closed and hidden sections give nothing away.
     */
    public function test_closed_sections(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $closed = $this->generator->section($this->course, 2);
        \core_courseformat\formatactions::section($this->course)->update(
            get_fast_modinfo($this->course)->get_section_info(3),
            ['visible' => 0]
        );
        $hidden = $this->generator->section($this->course, 3);
        $other = $this->generator->create_atlas_course(1);
        foreach ([$closed, $hidden, $this->generator->section($other, 1), 0] as $sectionid) {
            foreach (
                ['get_drawer' => [], 'heartbeat' => [], 'ask_question' => ['Why?', ''], 'set_pod' => [true]] as $name => $args
            ) {
                try {
                    $this->call($this->student, $name, [$sectionid, ...$args]);
                    $this->fail("$name in section $sectionid");
                } catch (\moodle_exception $e) {
                    $this->assertSame('error_nosection', $e->errorcode);
                }
            }
        }
        $html = $this->call($this->student, 'get_lens', ['bento'])['html'];
        $this->assertStringNotContainsString('Reading 2', $html);
        $this->assertStringNotContainsString('Reading 3', $html);
        $names = json_encode($this->call($this->student, 'get_palette'));
        $this->assertStringContainsString('Reading 1', $names);
        $this->assertStringNotContainsString('Reading 2', $names);
        $this->assertStringNotContainsString('Reading 3', $names);
    }

    /**
     * What a course has switched off cannot be used.
     */
    public function test_switched_off(): void {
        course_get_format($this->course)->update_course_format_options([
            'showqa' => 0, 'showpods' => 0, 'showpresence' => 0, 'showhabits' => 0, 'showpulse' => 0,
        ]);
        $functions = [
            'ask_question' => [$this->section, 'Why?'], 'set_pod' => [$this->section, true], 'set_presence' => [true],
            'review_card' => [1, 3], 'set_signal' => [$this->section, 0, 'clear'],
        ];
        foreach ($functions as $name => $args) {
            try {
                $this->call($this->student, $name, $args);
                $this->fail($name);
            } catch (\moodle_exception $e) {
                $this->assertSame('error_featureoff', $e->errorcode);
            }
        }
    }

    /**
     * An outline becomes sections with activities.
     */
    public function test_kickstart(): void {
        $outline = "Week 1: Cells & tissue\n- Read chapter one\n- Quiz: cells\n- Discuss <b>cells</b>\n"
            . "Week 2: Genes\n- Essay on genes";
        $preview = $this->call($this->teacher, 'kickstart', ['', '', $outline, true]);
        $this->assertSame(2, $preview['sections']);
        $this->assertStringContainsString('Cells &amp; tissue', $preview['html']);
        $before = count(get_fast_modinfo($this->course)->get_section_info_all());
        $result = $this->call($this->teacher, 'kickstart', ['university', 'midnight', $outline, false]);
        $this->assertSame(2, $result['sections']);
        $modinfo = get_fast_modinfo($this->course);
        $this->assertCount($before + 2, $modinfo->get_section_info_all());
        $kinds = array_map(fn(int $id): string => $modinfo->get_cm($id)->modname, $modinfo->sections[$before]);
        $this->assertSame(['page', 'quiz', 'forum'], $kinds);
        // The existing course is only given a better look.
        $report = $this->call($this->teacher, 'kickstart', ['university', 'midnight', '', false]);
        $this->assertGreaterThan(0, $report['sections']);
        $this->assertCount($before + 2, get_fast_modinfo($this->course)->get_section_info_all());
    }

    /**
     * The way of a question.
     */
    public function test_questions(): void {
        $this->redirectMessages();
        $id = $this->call($this->student, 'ask_question', [$this->section, 'Why <b>so</b> & how?', 'Text']);
        $html = $this->call($this->teacher, 'get_drawer', [$this->section])['html'];
        $this->assertStringContainsString('&amp; how?', $html);
        $this->assertStringNotContainsString('<b>so</b>', $html);
        $this->call($this->teacher, 'resolve_question', [$id, 'Because', true]);
        $this->assertStringContainsString('Because', $this->call($this->student, 'get_drawer', [$this->section])['html']);
        // After the answer only a teacher can remove it.
        try {
            $this->call($this->student, 'delete_question', [$id]);
            $this->fail('Deleted');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertTrue($this->call($this->teacher, 'delete_question', [$id]));
    }

    /**
     * Names of sections and activities that Moodle hides from a person appear in no view, search, app page, calendar or record.
     */
    public function test_names_of_hidden_things(): void {
        set_config('enableavailability', 1);
        $courseid = (int) $this->course->id;
        $group = $this->getDataGenerator()->create_group(['courseid' => $courseid]);
        $member = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        groups_add_member($group->id, $member->id);
        $only = json_encode(['op' => '&', 'showc' => [false], 'c' => [['type' => 'group', 'id' => (int) $group->id]]]);
        $actions = \core_courseformat\formatactions::section($this->course);
        $actions->update(get_fast_modinfo($courseid)->get_section_info(2), ['name' => 'Secret section', 'availability' => $only]);
        $due = time() + DAYSECS;
        foreach ([[1, 'Secret task', $only, 1], [1, 'Secret draft', null, 0], [2, 'Secret inner', null, 1]] as $row) {
            [$section, $name, $availability, $visible] = $row;
            $this->getDataGenerator()->create_module('assign', [
                'course' => $courseid, 'section' => $section, 'name' => $name, 'availability' => $availability,
                'visible' => $visible, 'duedate' => $due, 'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        $seen = function (\stdClass $user): string {
            \format_atlas_generator::forget();
            $format = \core_courseformat\base::instance($this->course->id);
            $all = '';
            foreach (['bento', 'focus', 'skilltree', 'syllabus', 'timeline', 'concepts'] as $lens) {
                $all .= $this->call($user, 'get_lens', [$lens])['html'];
            }
            $all .= json_encode($this->call($user, 'get_palette')) . $this->call($user, 'get_drawer', [$this->section])['html'];
            $all .= json_encode(\format_atlas\output\mobile::mobile_course_view(['courseid' => $this->course->id]));
            $all .= \format_atlas\local\feed::calendar($format, (int) $user->id);
            $learner = \format_atlas\local\learner::for_user((int) $this->course->id, (int) $user->id);
            return $all . json_encode(\format_atlas\local\governance\record::collect($format, $learner));
        };
        $outside = $seen($this->student);
        $this->assertStringContainsString('Reading 1', $outside);
        $this->assertStringNotContainsString('Secret', $outside);
        $inside = $seen($member);
        foreach (['Secret section', 'Secret task', 'Secret inner'] as $name) {
            $this->assertStringContainsString($name, $inside);
        }
        $this->assertStringNotContainsString('Secret draft', $inside);
    }

    /**
     * A request that arrives twice, because its answer was lost, does nothing a second time.
     */
    public function test_sent_twice(): void {
        global $DB;
        $this->redirectMessages();
        $question = [$this->section, 'Is p<0.05 enough?', 'With n<30 people'];
        $id = $this->call($this->student, 'ask_question', $question);
        $this->assertSame($id, $this->call($this->student, 'ask_question', $question));
        $this->assertNotSame($id, $this->call($this->student, 'ask_question', [$this->section, 'Is p<0.05 enough?', 'Else']));
        $this->assertSame('Is p<0.05 enough?', $DB->get_field('format_atlas_qa_threads', 'title', ['id' => $id]));
        // Later, the same words are a new question.
        $DB->set_field('format_atlas_qa_threads', 'timecreated', time() - HOURSECS, ['id' => $id]);
        $this->assertNotSame($id, $this->call($this->student, 'ask_question', $question));

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $vote = fn(...$more): int => $this->call($other, 'vote_question', [$id, ...$more]);
        $this->assertSame([1, 1, 0, 0], [$vote(true), $vote(true), $vote(false), $vote(false)]);
        // Without the wanted state, as older pages send it, the vote changes each time.
        $this->assertSame([1, 0], [$vote(), $vote()]);

        $signal = fn(...$more): string => $this->call($this->student, 'set_signal', [$this->section, 0, ...$more]);
        $this->assertSame(['dense', 'dense'], [$signal('dense', true), $signal('dense', true)]);
        // A page that is out of date takes nothing back but what it shows.
        $this->assertSame(['dense', 'clear'], [$signal('clear', false), $signal('clear', true)]);
        $this->assertSame(['', ''], [$signal('clear', false), $signal('clear', false)]);
        $this->assertSame(['clear', ''], [$signal('clear'), $signal('clear')]);
        $this->assertSame(0, $DB->count_records('format_atlas_pulse_signals'));
    }

    /**
     * Rules of another course cannot be deleted.
     */
    public function test_rules_of_other_courses(): void {
        global $DB;
        $other = $this->generator->create_atlas_course(2);
        $id = $this->generator->create_rule(['course' => $other->id, 'source' => 1, 'target' => 2]);
        try {
            $this->call($this->teacher, 'delete_rule', [$id]);
        } catch (\moodle_exception $e) {
            $this->assertNotSame('', $e->getMessage());
        }
        $this->assertSame(1, $DB->count_records(graph::TABLE, ['id' => $id]));
    }

    /**
     * Another course format is refused.
     */
    public function test_other_format(): void {
        $this->course = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $this->setAdminUser();
        $this->expectExceptionMessage(get_string('error_notatlas', 'format_atlas'));
        get_pacing::execute((int) $this->course->id);
    }
}
