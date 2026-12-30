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

#[\PHPUnit\Framework\Attributes\CoversClass(remediation::class)]
/**
 * Tests of the hints after a weak quiz result.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\remediation
 */
final class remediation_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;

    /** @var \stdClass Learner. */
    private $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->get_plugin_generator('format_atlas')->create_atlas_course(3);
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Creates an activity.
     *
     * @param string $type Type.
     * @param string $name Name.
     * @param int $section Number of the section.
     * @param string[] $tags Topics.
     * @param array $more More settings.
     * @return \stdClass
     */
    private function add(string $type, string $name, int $section, array $tags = [], array $more = []): \stdClass {
        return $this->getDataGenerator()->create_module($type, [
            'course' => $this->course->id, 'name' => $name, 'section' => $section, 'tags' => $tags,
        ] + $more);
    }

    /**
     * Gives the learner a grade.
     *
     * @param \stdClass $quiz Quiz.
     * @param float $grade Grade out of 100.
     */
    private function grade(\stdClass $quiz, float $grade): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        grade_update('mod/quiz', $this->course->id, 'mod', 'quiz', $quiz->id, 0, [
            'userid' => $this->student->id, 'rawgrade' => $grade,
        ], ['itemname' => $quiz->name, 'grademax' => 100, 'grademin' => 0]);
        \format_atlas_generator::forget();
    }

    /**
     * Names that the learner is shown.
     *
     * @return string[]
     */
    private function names(): array {
        $this->setUser($this->student);
        $data = remediation::export(learner::for_user((int) $this->course->id, (int) $this->student->id));
        return array_column($data['items'] ?? [], 'name');
    }

    /**
     * Activities with the same topic are shown, but only those in front of the quiz that can be opened.
     */
    public function test_same_topic(): void {
        $this->add('page', 'Tables & keys', 1, ['Joins']);
        $this->add('page', 'Hidden page', 1, ['Joins'], ['visible' => 0]);
        $this->add('page', 'Other topic', 2, ['Bayes']);
        $quiz = $this->add('quiz', 'Quiz', 2, ['joins']);
        $this->add('page', 'Later page', 3, ['Joins']);
        $this->assertSame([], $this->names());
        $this->grade($quiz, 69);
        $this->assertSame(['Tables & keys'], $this->names());
        $this->grade($quiz, 70);
        $this->assertSame([], $this->names());
    }

    /**
     * Without topics, the own section and the sections that lead to it are used.
     */
    public function test_leading_sections(): void {
        $quiz = $this->add('quiz', 'Quiz', 3);
        $this->grade($quiz, 10);
        $this->assertSame(['Reading 3', 'Practice 3'], $this->names());
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $courseid = (int) $this->course->id;
        $source = $generator->section($this->course, 1);
        graph::save($courseid, $source, $generator->section($this->course, 3), 'completion', []);
        \format_atlas_generator::forget();
        // The section with the quiz is closed now, so its result is not discussed.
        $this->assertSame([], $this->names());
        $this->setAdminUser();
        $generator->finish_section($this->course, 1, $this->student);
        $this->assertSame(['Practice 1', 'Reading 3', 'Practice 3'], $this->names());
    }

    /**
     * A grade that is hidden from the learner is not given away.
     */
    public function test_hidden_grade(): void {
        global $DB;
        $quiz = $this->add('quiz', 'Quiz', 1);
        $this->grade($quiz, 10);
        $this->assertSame(['Reading 1', 'Practice 1'], $this->names());
        $DB->set_field('grade_items', 'hidden', 1, ['iteminstance' => $quiz->id, 'itemmodule' => 'quiz']);
        \format_atlas_generator::forget();
        $this->assertSame([], $this->names());
    }
}
