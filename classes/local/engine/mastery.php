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

namespace format_atlas\local\engine;

use format_atlas\local\course_map;
use format_atlas\local\state;
use mod_quiz\question\display_options;

/**
 * Mastery of the sections of a course for one person.
 *
 * It is always worked out from the answers and grades that exist now, so regrading, deleted attempts and hidden grades
 * need no correction of their own. Only results that the person may see are used.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mastery {
    /** @var int How many answers a single grade stands for. */
    private const GRADE_WEIGHT = 3;

    /** @var int Answers read per person at most. */
    private const LIMIT = 5000;

    /**
     * Mastery by section.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return float[] By section id; sections without graded work are missing.
     */
    public static function vector(int $courseid, int $userid): array {
        if ($userid <= 0 || isguestuser($userid)) {
            return [];
        }
        $state = state::get($courseid, $userid);
        $stored = json_decode((string) $state->mastery_vector_json, true);
        if (is_array($stored) && (int) $state->mastery_time > time() - DAYSECS) {
            return $stored;
        }
        return self::refresh($courseid, $userid);
    }

    /**
     * Works the mastery out again and stores it.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return float[]
     */
    public static function refresh(int $courseid, int $userid): array {
        $scores = self::scores($courseid, $userid);
        $vector = array_map([bkt_mastery::class, 'trace'], $scores);
        if ($vector || state::get($courseid, $userid)->id) {
            state::set($courseid, $userid, ['mastery_vector_json' => json_encode((object) $vector), 'mastery_time' => time()]);
        }
        return $vector;
    }

    /**
     * Marks the stored mastery as out of date after a new grade or attempt.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     */
    public static function outdate(int $courseid, int $userid): void {
        global $DB;
        $DB->set_field(state::TABLE, 'mastery_time', 0, ['courseid' => $courseid, 'userid' => $userid]);
        state::reset();
    }

    /**
     * Scores by section, the oldest first.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return array Lists of scores by section id.
     */
    private static function scores(int $courseid, int $userid): array {
        $map = course_map::get($courseid);
        $answers = self::answers($courseid, $userid);
        $rows = [];
        foreach ($answers as $cmid => $list) {
            array_push($rows, ...array_map(fn(array $answer): array => [$cmid, $answer[0], $answer[1]], $list));
        }
        foreach (self::grades($courseid, $userid) as $cmid => [$time, $score]) {
            if (!isset($answers[$cmid])) {
                array_push($rows, ...array_fill(0, self::GRADE_WEIGHT, [$cmid, $time, $score]));
            }
        }
        usort($rows, fn(array $a, array $b): int => $a[1] <=> $b[1]);
        $scores = [];
        foreach ($rows as [$cmid, , $score]) {
            $sectionid = $map['cms'][$cmid]['sectionid'] ?? 0;
            if (isset($map['sections'][$sectionid])) {
                $scores[$sectionid][] = $score;
            }
        }
        return $scores;
    }

    /**
     * Answers in quizzes whose marks the person may see now.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return array Lists of time and score by course module id.
     */
    private static function answers(int $courseid, int $userid): array {
        global $DB;
        $attempts = self::visible_attempts($courseid, $userid);
        if (!$attempts) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts), SQL_PARAMS_NAMED, 'usage');
        $sql = "SELECT qa.id, qa.questionusageid, qas.fraction, qas.timecreated
                  FROM {question_attempts} qa
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE qa.questionusageid {$insql} AND qa.maxmark > 0 AND qas.fraction IS NOT NULL
                       AND qas.sequencenumber = (SELECT MAX(last.sequencenumber)
                                                   FROM {question_attempt_steps} last
                                                  WHERE last.questionattemptid = qa.id)
              ORDER BY qas.timecreated, qa.id";
        $answers = [];
        foreach ($DB->get_records_sql($sql, $params, 0, self::LIMIT) as $row) {
            $answers[$attempts[$row->questionusageid]][] = [(int) $row->timecreated, (float) $row->fraction];
        }
        return $answers;
    }

    /**
     * Finished attempts whose marks may be seen.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param string $what marks or rightanswer.
     * @return int[] Course module ids by question usage id.
     */
    public static function visible_attempts(int $courseid, int $userid, string $what = 'marks'): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quizzes = get_fast_modinfo($courseid, $userid)->get_instances_of('quiz');
        if (!$quizzes) {
            return [];
        }
        $sql = "SELECT a.*
                  FROM {quiz_attempts} a
                  JOIN {quiz} q ON q.id = a.quiz
                 WHERE q.course = :courseid AND a.userid = :userid AND a.preview = 0 AND a.state = :state";
        $params = ['courseid' => $courseid, 'userid' => $userid, 'state' => \mod_quiz\quiz_attempt::FINISHED];
        $attempts = $DB->get_records_sql($sql, $params);
        $settings = $attempts ? $DB->get_records_list('quiz', 'id', array_column($attempts, 'quiz')) : [];
        $settings = array_map(fn(\stdClass $quiz): \stdClass => quiz_update_effective_access($quiz, $userid), $settings);
        $visible = [];
        foreach ($attempts as $attempt) {
            $quiz = $settings[$attempt->quiz] ?? null;
            $cm = $quizzes[$attempt->quiz] ?? null;
            if (!$quiz || !$cm || !$cm->visible) {
                continue;
            }
            $options = display_options::make_from_quiz($quiz, quiz_attempt_state($quiz, $attempt));
            $shown = $what === 'marks' ? $options->marks >= display_options::MARK_AND_MAX : (bool) $options->rightanswer;
            if ($shown && $options->attempt) {
                $visible[(int) $attempt->uniqueid] = (int) $cm->id;
            }
        }
        return $visible;
    }

    /**
     * Grades the person may see.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return array Time and score by course module id.
     */
    private static function grades(int $courseid, int $userid): array {
        global $DB;
        $grades = \format_atlas\local\learner::for_user($courseid, $userid)->grades();
        if (!$grades) {
            return [];
        }
        $sql = "SELECT i.id, i.itemmodule, i.iteminstance, g.timemodified, g.timecreated
                  FROM {grade_items} i
                  JOIN {grade_grades} g ON g.itemid = i.id
                 WHERE i.courseid = :courseid AND i.itemtype = 'mod' AND i.itemnumber = 0 AND g.userid = :userid";
        $instances = get_fast_modinfo($courseid, $userid)->get_instances();
        $result = [];
        foreach ($DB->get_records_sql($sql, ['courseid' => $courseid, 'userid' => $userid]) as $row) {
            $cmid = (int) ($instances[$row->itemmodule][$row->iteminstance]->id ?? 0);
            if (isset($grades[$cmid])) {
                $result[$cmid] = [(int) ($row->timemodified ?: $row->timecreated), $grades[$cmid] / 100];
            }
        }
        return $result;
    }
}
