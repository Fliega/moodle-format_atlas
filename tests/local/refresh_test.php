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

use format_atlas\local\engine\mastery;

#[\PHPUnit\Framework\Attributes\CoversClass(refresh::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mastery::class)]
/**
 * Tests of cards and mastery with a real quiz.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\refresh
 * @covers \format_atlas\local\engine\mastery
 */
final class refresh_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;

    /** @var \stdClass Learner. */
    private $student;

    /** @var \stdClass Quiz. */
    private $quiz;

    /** @var int Section. */
    private int $section;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $generator->create_atlas_course(1);
        $this->section = $generator->section($this->course, 1);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->quiz = $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $this->course->id, 'section' => 1, 'grade' => 100, 'sumgrades' => 4, 'questionsperpage' => 0,
        ]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($this->quiz->cmid)->id]);
        for ($i = 1; $i <= 4; $i++) {
            $question = $questions->create_question('shortanswer', null, ['category' => $category->id, 'name' => "Question $i"]);
            quiz_add_quiz_question($question->id, $this->quiz, 0, 1);
        }
        \mod_quiz\quiz_settings::create($this->quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Takes the quiz.
     *
     * @param string[] $answers Answers by slot; "frog" is right.
     */
    private function attempt(array $answers): void {
        global $DB;
        $this->setUser($this->student);
        $settings = \mod_quiz\quiz_settings::create($this->quiz->id, $this->student->id);
        $usage = \question_engine::make_questions_usage_by_activity('mod_quiz', $settings->get_context());
        $usage->set_preferred_behaviour($settings->get_quiz()->preferredbehaviour);
        $time = time() - 10 * DAYSECS;
        $attempt = quiz_create_attempt($settings, 1, false, $time, false, $this->student->id);
        quiz_start_new_attempt($settings, $usage, $attempt, 1, $time);
        quiz_attempt_save_started($settings, $usage, $attempt);
        $object = \mod_quiz\quiz_attempt::create($attempt->id);
        $object->process_submitted_actions($time, false, array_map(fn(string $answer): array => ['answer' => $answer], $answers));
        $object = \mod_quiz\quiz_attempt::create($attempt->id);
        if (method_exists($object, 'process_submit')) {
            $object->process_submit($time, false);
            $object->process_grade_submission($time);
        } else {
            $object->process_finish($time, false);
        }
        $DB->set_field('question_attempts', 'timemodified', $time, ['questionusageid' => $object->get_uniqueid()]);
        $this->setAdminUser();
        \format_atlas_generator::forget();
        \cache_helper::purge_by_definition('format_atlas', 'learner_telemetry');
        mastery::outdate((int) $this->course->id, (int) $this->student->id);
        state::reset();
    }

    /**
     * Cards come from answers that the learner has seen the solution of.
     */
    public function test_cards(): void {
        global $DB;
        $this->attempt([1 => 'frog', 2 => 'frog', 3 => 'wrong', 4 => 'frog']);
        $courseid = (int) $this->course->id;
        $userid = (int) $this->student->id;
        $this->assertSame(4, refresh::due_count($this->course, $userid));
        refresh::collect($courseid, $userid);
        $this->assertSame(4, $DB->count_records('format_atlas_fsrs_cards'));
        $this->assertCount(2, refresh::due($courseid, $userid, 2));
        $card = array_values(refresh::due($courseid, $userid, 8, $this->section))[0];
        $this->assertGreaterThanOrEqual(1, refresh::review($this->course, $userid, (int) $card->id, 3));
        $this->assertCount(3, refresh::due($courseid, $userid));
        // The same answer sent twice changes nothing.
        $before = $DB->get_record('format_atlas_fsrs_cards', ['id' => $card->id]);
        refresh::review($this->course, $userid, (int) $card->id, 1);
        $this->assertEquals($before, $DB->get_record('format_atlas_fsrs_cards', ['id' => $card->id]));
        // Nobody else can touch the card.
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->expectException(\dml_missing_record_exception::class);
        refresh::review($this->course, (int) $other->id, (int) $card->id, 3);
    }

    /**
     * A long question keeps what follows a sign such as "<".
     */
    public function test_long_question(): void {
        global $DB;
        $this->attempt([1 => 'frog']);
        $long = 'If a<b and p<0.05 hold, ' . str_repeat('read on ', 200);
        $DB->set_field('question_attempts', 'questionsummary', $long);
        $this->setUser($this->student);
        $question = \format_atlas\external\get_cards::execute((int) $this->course->id)[0]['question'];
        $this->assertStringStartsWith('If a<b and p<0.05 hold, read on', $question);
        $this->assertStringEndsWith('...', $question);
        $this->assertLessThanOrEqual(900, \core_text::strlen($question));
    }

    /**
     * Neither cards nor mastery tell what the review options of the quiz keep back.
     */
    public function test_review_options(): void {
        global $DB;
        $this->attempt([1 => 'frog', 2 => 'frog', 3 => 'frog', 4 => 'frog']);
        $courseid = (int) $this->course->id;
        $userid = (int) $this->student->id;
        $this->assertGreaterThan(0.85, mastery::refresh($courseid, $userid)[$this->section]);
        $DB->set_field('quiz', 'reviewrightanswer', 0, ['id' => $this->quiz->id]);
        $this->assertSame([], refresh::due($courseid, $userid));
        $this->assertNotSame([], mastery::visible_attempts($courseid, $userid, 'marks'));
        $DB->set_field('quiz', 'reviewmarks', 0, ['id' => $this->quiz->id]);
        quiz_grade_item_update($DB->get_record('quiz', ['id' => $this->quiz->id]));
        \format_atlas_generator::forget();
        $this->assertSame([], mastery::visible_attempts($courseid, $userid, 'marks'));
        $this->assertArrayNotHasKey($this->section, mastery::refresh($courseid, $userid));
    }

    /**
     * Hidden quizzes give no cards.
     */
    public function test_hidden_quiz(): void {
        $this->attempt([1 => 'frog', 2 => 'frog', 3 => 'frog', 4 => 'frog']);
        set_coursemodule_visible($this->quiz->cmid, 0);
        \format_atlas_generator::forget();
        $this->assertSame([], refresh::due((int) $this->course->id, (int) $this->student->id));
    }
}
