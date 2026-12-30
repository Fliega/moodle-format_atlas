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

/**
 * Creates the course and the people of the test plan (docs/TEST_PLAN.md). For test sites only.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
foreach ([$CFG->dirroot, dirname($CFG->dirroot)] as $folder) {
    if (file_exists("{$folder}/vendor/autoload.php")) {
        require_once("{$folder}/vendor/autoload.php");
    }
}
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

use format_atlas\local\graph;
use format_atlas\local\section_meta;

[$options] = cli_get_params(['help' => false, 'password' => '', 'learners' => 60], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Usage: php seed.php --password=<password of the test accounts> [--learners=60]');
    exit(0);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
if ($DB->record_exists('course', ['shortname' => 'ATLASTEST'])) {
    cli_error('The course ATLASTEST exists already. Delete it and the users at_* first.');
}
$learnercount = max(12, (int) $options['learners']);
$CFG->noemailever = true;
set_config('enablecompletion', 1);
\core\session\manager::set_user(get_admin());
mt_srand(7);
$generator = new testing_data_generator();
$quizgenerator = $generator->get_plugin_generator('mod_quiz');
$questions = $generator->get_plugin_generator('core_question');

// Name of the section, names of two pages, topics.
$topics = [
    ['What is data science?', 'Course guide', 'A short history of data', ['foundations']],
    ['Working with tables', 'Reading tables', 'Tidy data', ['tables', 'foundations']],
    ['Describing data', 'Mean, median and spread', 'Charts that tell the truth', ['statistics', 'charts']],
    ['Probability', 'Events and chances', 'Conditional probability', ['probability', 'statistics']],
    ['Bayes networks', 'Bayes in five steps', 'Building a network', ['probability', 'models']],
    ['Testing ideas (p<0.05)', 'Tests & errors', 'What p<0.05 means', ['statistics', 'tests']],
    ['Regression', 'A line through points', 'Residuals', ['models', 'statistics']],
    ['Classification', 'Trees', 'Nearest neighbours', ['models', 'machine learning']],
    ['Working in the lab', 'Safety in the lab', 'Sensors', ['laboratory']],
    ['Text as data', 'Words and counts', 'Topics in texts', ['text', 'machine learning']],
    ['Ethics and data protection', 'Who owns data?', 'Fairness', ['ethics']],
    ['Your own project', 'Planning the project', 'Presenting results', ['project', 'charts']],
];
$start = strtotime('monday this week') - 5 * WEEKSECS;
$course = $generator->create_course([
    'fullname' => 'Introduction to Data Science A & B', 'shortname' => 'ATLASTEST', 'format' => 'atlas',
    'numsections' => count($topics), 'startdate' => $start, 'enddate' => $start + 16 * WEEKSECS, 'enablecompletion' => 1,
    'groupmode' => SEPARATEGROUPS, 'weeklydates' => 1, 'credittarget' => '5', 'showpresence' => 1, 'showteams' => 1,
    'auditlog' => 1,
], ['createsections' => true]);
$courseid = (int) $course->id;

// People. Some names are awkward on purpose.
$firstnames = ['Ada', 'Ben', 'Chloé', 'Dilan', 'Émile', 'Fatima', 'Håkon', 'Jürgen', 'Öykü', 'Søren', '王', 'محمد'];
$lastnames = ['Okafor', 'Müller', 'Rossi', 'Novak', 'Lindqvist', "O'Brien", 'Çelik'];
$adduser = function (string $username, string $first, string $last) use ($generator, $options): stdClass {
    return $generator->create_user([
        'username' => $username, 'firstname' => $first, 'lastname' => $last, 'password' => $options['password'],
        'email' => $username . '@example.com',
    ]);
};
$groups = [];
foreach (['Lab group A', 'Lab group B & C', 'Lab group D'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $courseid, 'name' => $name]);
}
foreach (['at_teacher' => 'editingteacher', 'at_tutor' => 'teacher', 'at_nogroup' => 'teacher'] as $username => $role) {
    $generator->enrol_user($adduser($username, 'Elena', substr($username, 3))->id, $courseid, $role);
}
groups_add_member($groups[1], $DB->get_record('user', ['username' => 'at_tutor']));
$adduser('at_outsider', 'Otto', 'Outside');
$learners = [];
for ($i = 1; $i <= $learnercount; $i++) {
    $learners[$i] = $adduser("at_s{$i}", $firstnames[$i % 12], $i === 2 ? 'A & B' : $lastnames[$i % 7]);
    $generator->enrol_user($learners[$i]->id, $courseid, 'student');
    groups_add_member($groups[$i % 3], $learners[$i]);
}
// Moodle cleans new names. Older accounts and some directories have such names all the same.
$DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $learners[2]->id]);
cli_writeln("{$learnercount} learners");

// Activities.
$words = explode(' ', 'data are collected when somebody asks a question and wants an answer that holds for more than one case');
$text = function (int $count) use ($words): string {
    $paragraphs = [];
    for ($i = 0; $i < $count; $i += 90) {
        $paragraphs[] = '<p>' . ucfirst(
            implode(' ', array_map(fn(): string => $words[array_rand($words)], range(1, 90)))
        ) . '.</p>';
    }
    return implode('', $paragraphs);
};
$category = $questions->create_question_category(['contextid' => context_course::instance($courseid)->id]);
$review = array_fill_keys(['reviewrightanswer', 'reviewmarks', 'reviewmaxmarks', 'reviewattempt', 'reviewcorrectness'], 0x11110);
$quizzes = $cms = [];
foreach ($topics as $index => [$name, $first, $second, $tags]) {
    $section = ['section' => $index + 1];
    $row = $DB->get_record('course_sections', ['course' => $courseid, 'section' => $index + 1], '*', MUST_EXIST);
    course_update_section($course, $row, ['name' => $name]);
    foreach ([$first => 2, $second => 1] as $title => $completion) {
        $cms[$index][] = (int) $generator->create_module('page', [
            'course' => $courseid, 'name' => $title, 'content' => $text([300, 900, 1500, 2600][mt_rand(0, 3)]),
            'completion' => $completion, 'completionview' => (int) ($completion === 2), 'tags' => $tags,
        ], $section)->cmid;
    }
    $quiz = $quizgenerator->create_instance([
        'course' => $courseid, 'name' => "Quiz: {$name}", 'sumgrades' => 6, 'grade' => 100, 'questionsperpage' => 0,
        'timeclose' => $start + ($index + 1) * WEEKSECS + 4 * DAYSECS, 'completion' => 2, 'completionusegrade' => 1,
        'completiongradeitemnumber' => 0, 'tags' => $tags,
    ] + $review, $section);
    for ($number = 1; $number <= 6; $number++) {
        $question = $questions->create_question('shortanswer', null, [
            'category' => $category->id, 'name' => "{$name} {$number}",
            'questiontext' => ['text' => '<p>' . s($name) . ": which word fits number {$number}?</p>", 'format' => FORMAT_HTML],
        ]);
        quiz_add_quiz_question($question->id, $quiz);
    }
    $quizzes[$index] = $quiz;
    $cms[$index][] = (int) $quiz->cmid;
    if ($index % 3 === 2) {
        $cms[$index][] = (int) $generator->create_module('assign', [
            'course' => $courseid, 'name' => 'Report: ' . $name, 'intro' => $text(90), 'grade' => 100, 'completion' => 1,
            'duedate' => $start + ($index + 1) * WEEKSECS + 6 * DAYSECS,
        ], $section)->cmid;
    }
}
rebuild_course_cache($courseid, true);
$ids = array_values(array_map(
    fn($section): int => (int) $section->id,
    array_filter(get_fast_modinfo($courseid)->get_section_info_all(), fn($section): bool => $section->section > 0)
));
foreach ($ids as $id) {
    section_meta::save($courseid, $id, ['outcomes' => "Explain it to others.\nJudge a result with p<0.05."]);
}
$rules = [[0, 1], [0, 2], [1, 3], [2, 3], [3, 4], [2, 5], [5, 6], [4, 7], [6, 7], [7, 9], [9, 11], [10, 11]];
foreach ($rules as $number => [$source, $target]) {
    graph::save($courseid, $ids[$source], $ids[$target], $number % 3 === 1 ? 'mastery' : 'completion', ['min' => 60]);
}
cli_writeln(count($topics) . ' sections, ' . count($rules) . ' rules');

// Work of the learners. Everybody has got to another point and knows a different amount.
$completion = new completion_info(get_course($courseid));
foreach ($learners as $i => $learner) {
    \core\session\manager::set_user($learner);
    $depth = [0, 2, 3, 4, 5, 5, 6, 7][$i % 8];
    $skill = [40, 60, 75, 85, 95][$i % 5];
    for ($index = 0; $index < $depth; $index++) {
        $time = $start + $index * WEEKSECS + mt_rand(0, 4 * DAYSECS);
        $settings = \mod_quiz\quiz_settings::create($quizzes[$index]->id, $learner->id);
        $usage = question_engine::make_questions_usage_by_activity('mod_quiz', $settings->get_context());
        $usage->set_preferred_behaviour('deferredfeedback');
        $row = quiz_create_attempt($settings, 1, false, $time, false, $learner->id);
        quiz_start_new_attempt($settings, $usage, $row, 1, $time);
        quiz_attempt_save_started($settings, $usage, $row);
        $attempt = \mod_quiz\quiz_attempt::create($row->id);
        $answers = array_fill_keys($attempt->get_slots(), null);
        foreach (array_keys($answers) as $slot) {
            $answers[$slot] = ['answer' => mt_rand(0, 100) < $skill ? 'frog' : 'newt'];
        }
        $attempt->process_submitted_actions($time + 300, false, $answers);
        $attempt = \mod_quiz\quiz_attempt::create($row->id);
        if (method_exists($attempt, 'process_submit')) {
            $attempt->process_submit($time + 400, false);
            \mod_quiz\quiz_attempt::create($row->id)->process_grade_submission($time + 400);
        } else {
            $attempt->process_finish($time + 400, false);
        }
        foreach ($cms[$index] as $cmid) {
            $cm = get_fast_modinfo($courseid)->get_cm($cmid);
            if ($index === $depth - 1 && mt_rand(0, 1)) {
                continue;
            }
            if ($cm->completionview) {
                $completion->set_module_viewed($cm, $learner->id);
            } else if ($cm->modname !== 'quiz') {
                $completion->update_state($cm, COMPLETION_COMPLETE, $learner->id);
            }
        }
    }
}
\core\session\manager::set_user(get_admin());
purge_all_caches();
cli_writeln("Course ATLASTEST: {$CFG->wwwroot}/course/view.php?id={$courseid}");
