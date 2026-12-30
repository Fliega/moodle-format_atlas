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

#[\PHPUnit\Framework\Attributes\CoversClass(graph::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(learner::class)]
/**
 * Tests of the rules between sections and of the progress they look at.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\graph
 * @covers \format_atlas\local\learner
 */
final class graph_test extends \advanced_testcase {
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
        $this->course = $this->generator->create_atlas_course(3);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Whether the learner may open a section.
     *
     * @param int $number Number.
     * @return bool
     */
    private function is_open(int $number): bool {
        $this->generator->forget();
        return (bool) get_fast_modinfo($this->course, $this->student->id)->get_section_info($number)->uservisible;
    }

    /**
     * Progress of the learner.
     *
     * @return learner
     */
    private function learner(): learner {
        $this->generator->forget();
        return learner::for_user((int) $this->course->id, (int) $this->student->id);
    }

    /**
     * The next section opens when the one before is finished.
     */
    public function test_completion(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->assertTrue($this->is_open(1));
        $this->assertFalse($this->is_open(2));
        $this->assertTrue($this->is_open(3));
        $second = $this->generator->section($this->course, 2);
        $this->assertSame('locked', $this->learner()->section_state($second));
        $this->generator->finish_section($this->course, 1, $this->student);
        $this->assertTrue($this->is_open(2));
        // Teachers and administrators are not held up.
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->generator->forget();
        $this->assertTrue((bool) get_fast_modinfo($this->course, $teacher->id)->get_section_info(2)->uservisible);
    }

    /**
     * Activities of a closed section are closed too.
     */
    public function test_activities_are_closed(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->generator->forget();
        $modinfo = get_fast_modinfo($this->course, $this->student->id);
        foreach ($modinfo->sections[2] as $cmid) {
            $this->assertFalse($modinfo->get_cm($cmid)->uservisible);
        }
        $this->assertStringContainsString(
            $modinfo->get_section_info(1)->name ?? '',
            strip_tags((string) $modinfo->get_section_info(2)->availableinfo)
        );
    }

    /**
     * A section that a teacher hides blocks nobody, a closed one still does.
     */
    public function test_hidden_and_closed_source(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 2, 'target' => 3]);
        $this->assertFalse($this->is_open(3));
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        \core_courseformat\formatactions::section($this->course)->update($section, ['visible' => 0]);
        $this->assertTrue($this->is_open(2));
        $this->assertFalse($this->is_open(3));
    }

    /**
     * Circles are refused, also longer ones.
     */
    public function test_no_circles(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 2, 'target' => 3]);
        foreach ([[2, 1], [3, 1], [1, 1]] as [$source, $target]) {
            try {
                $this->generator->create_rule(['course' => $this->course->id, 'source' => $source, 'target' => $target]);
                $this->fail("$source to $target");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_loop', $e->errorcode);
            }
        }
        $this->assertCount(2, graph::edges((int) $this->course->id));
    }

    /**
     * Sections of another course are refused.
     */
    public function test_other_course(): void {
        $other = $this->generator->create_atlas_course(1);
        $this->expectException(\invalid_parameter_exception::class);
        graph::save(
            (int) $this->course->id,
            $this->generator->section($this->course, 1),
            $this->generator->section($other, 1),
            graph::COMPLETION,
            []
        );
    }

    /**
     * Rules by result: a section is opened, or skipped by testing out.
     */
    public function test_diagnostic_and_test_out(): void {
        $quiz = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id, 'section' => 1, 'name' => 'Placement', 'grade' => 100,
        ]);
        $this->generator->create_rule([
            'course' => $this->course->id, 'source' => 1, 'target' => 3, 'type' => graph::DIAGNOSTIC, 'min' => 70,
            'cmid' => $quiz->cmid,
        ]);
        $this->generator->create_section_detail([
            'course' => $this->course->id, 'section' => 2, 'testout_cmid' => $quiz->cmid, 'testout_mingrade' => 80,
        ]);
        $second = $this->generator->section($this->course, 2);
        $this->assertFalse($this->is_open(3));
        $this->grade($quiz, 75);
        $this->assertTrue($this->is_open(3));
        $this->assertFalse($this->learner()->is_exempt($second));
        $this->grade($quiz, 80);
        $this->assertTrue($this->learner()->is_exempt($second));
        $this->assertSame(get_string('state_exempt', 'format_atlas'), $this->learner()->state_label($second));
        // A hidden grade is not known to the learner and decides nothing.
        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $quiz->id, 'courseid' => $this->course->id]);
        $item->set_hidden(1);
        $this->assertFalse($this->learner()->is_exempt($second));
    }

    /**
     * Stores a grade.
     *
     * @param \stdClass $assign Assignment.
     * @param float $grade Grade.
     */
    private function grade(\stdClass $assign, float $grade): void {
        grade_update('mod/assign', $this->course->id, 'mod', 'assign', $assign->id, 0, [
            'userid' => $this->student->id, 'rawgrade' => $grade,
        ]);
    }

    /**
     * Rules by site cohort.
     */
    public function test_cohort(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $cohort = $this->getDataGenerator()->create_cohort();
        $this->generator->create_rule([
            'course' => $this->course->id, 'source' => 1, 'target' => 2, 'type' => graph::COHORT, 'cohortid' => $cohort->id,
        ]);
        $this->assertFalse($this->is_open(2));
        cohort_add_member($cohort->id, $this->student->id);
        $this->assertTrue($this->is_open(2));
    }

    /**
     * States, progress and the next step.
     */
    public function test_progress(): void {
        $first = $this->generator->section($this->course, 1);
        $this->assertSame('open', $this->learner()->section_state($first));
        $this->assertSame('Reading 1', $this->learner()->next_activity()->name);
        $modinfo = get_fast_modinfo($this->course);
        $completion = new \completion_info($this->course);
        $completion->update_state($modinfo->get_cm($modinfo->sections[1][0]), COMPLETION_COMPLETE, $this->student->id, true);
        $learner = $this->learner();
        $this->assertSame('active', $learner->section_state($first));
        $this->assertSame(50, $learner->section_progress($first)['percent']);
        $this->assertSame('Practice 1', $learner->next_activity()->name);
        $this->generator->finish_section($this->course, 1, $this->student);
        // Without any graded work nothing is claimed about mastery.
        $this->assertSame('done', $this->learner()->section_state($first));
        $this->assertNull($this->learner()->mastery($first));
        $this->assertSame(['done' => 2, 'total' => 6], array_intersect_key(
            $this->learner()->course_progress(),
            ['done' => 1, 'total' => 1]
        ));
    }

    /**
     * Order for the map: every section lies behind the ones it depends on.
     */
    public function test_layers(): void {
        $edges = [['source' => 1, 'target' => 2], ['source' => 2, 'target' => 4], ['source' => 3, 'target' => 4]];
        $this->assertSame([[1, 3], [2], [4]], graph::layers([1, 2, 3, 4], $edges));
    }
}
