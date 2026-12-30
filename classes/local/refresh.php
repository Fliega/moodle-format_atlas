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

use format_atlas\local\engine\fsrs_scheduler;
use format_atlas\local\engine\mastery;
use stdClass;

/**
 * Brain refresh: quiz questions that somebody has answered come back shortly before they are forgotten.
 *
 * Only questions whose right answer the review options of the quiz show at this moment are used.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class refresh {
    /** @var string Table. */
    private const TABLE = 'format_atlas_fsrs_cards';

    /** @var int Cards in one round, about two minutes. */
    public const ROUND = 8;

    /** @var int Cards per person and course. */
    private const MAX_CARDS = 500;

    /**
     * Number of cards that are due, remembered for some minutes.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @return int
     */
    public static function due_count(stdClass $course, int $userid): int {
        if (!features::on($course, 'showhabits')) {
            return 0;
        }
        $cache = \cache::make('format_atlas', 'learner_telemetry');
        $key = "due{$course->id}_{$userid}";
        $count = $cache->get($key);
        if ($count === false) {
            self::collect((int) $course->id, $userid);
            $count = count(self::due((int) $course->id, $userid, self::MAX_CARDS));
            $cache->set($key, $count);
        }
        return (int) $count;
    }

    /**
     * Forgets the remembered number.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     */
    private static function forget_count(int $courseid, int $userid): void {
        \cache::make('format_atlas', 'learner_telemetry')->delete("due{$courseid}_{$userid}");
    }

    /**
     * Makes cards of questions that were answered since the last time.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     */
    public static function collect(int $courseid, int $userid): void {
        global $DB;
        $attempts = mastery::visible_attempts($courseid, $userid, 'answers');
        $known = $DB->get_records_menu(self::TABLE, ['courseid' => $courseid, 'userid' => $userid], '', 'questionid, id');
        if (!$attempts || count($known) >= self::MAX_CARDS) {
            return;
        }
        $map = course_map::get($courseid);
        [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts), SQL_PARAMS_NAMED, 'usage');
        $sql = "SELECT qa.id, qa.questionusageid, qa.questionid, qa.timemodified, qas.fraction
                  FROM {question_attempts} qa
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE qa.questionusageid {$insql} AND qas.fraction IS NOT NULL AND qa.maxmark > 0
                       AND qa.rightanswer IS NOT NULL
                       AND qas.sequencenumber = (SELECT MAX(last.sequencenumber)
                                                   FROM {question_attempt_steps} last
                                                  WHERE last.questionattemptid = qa.id)
              ORDER BY qa.id DESC";
        foreach ($DB->get_records_sql($sql, $params, 0, 2000) as $row) {
            $cmid = $attempts[$row->questionusageid];
            if (isset($known[$row->questionid]) || !isset($map['cms'][$cmid]) || count($known) >= self::MAX_CARDS) {
                continue;
            }
            $known[$row->questionid] = 0;
            self::add($courseid, $userid, $cmid, $map['cms'][$cmid]['sectionid'], $row);
        }
    }

    /**
     * Stores a card. The answer in the quiz counts as the first review.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param int $cmid Quiz.
     * @param int $sectionid Section.
     * @param stdClass $row Answer.
     */
    private static function add(int $courseid, int $userid, int $cmid, int $sectionid, stdClass $row): void {
        global $DB;
        $fraction = (float) $row->fraction;
        $rating = $fraction >= 0.99 ? fsrs_scheduler::GOOD : ($fraction >= 0.5 ? fsrs_scheduler::HARD : fsrs_scheduler::AGAIN);
        [$stability, $difficulty] = fsrs_scheduler::first($rating);
        $time = (int) $row->timemodified ?: time();
        try {
            $DB->insert_record(self::TABLE, (object) [
                'userid' => $userid, 'courseid' => $courseid, 'sectionid' => $sectionid, 'cmid' => $cmid,
                'questionid' => $row->questionid, 'questionattemptid' => $row->id,
                'stability' => $stability, 'difficulty' => $difficulty,
                'due_time' => $time + (int) round(fsrs_scheduler::interval($stability) * DAYSECS),
                'last_review' => $time, 'reps' => 1, 'lapses' => (int) ($rating === fsrs_scheduler::AGAIN), 'timecreated' => time(),
            ]);
        } catch (\dml_write_exception $e) {
            // Another request has stored the same card at this moment.
            debugging('format_atlas: card exists', DEBUG_DEVELOPER);
        }
    }

    /**
     * Cards that are due and whose answer may be shown now.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param int $limit Cards at most.
     * @param int $sectionid Only from this section, 0 for all.
     * @return stdClass[] With question and answer as plain text.
     */
    public static function due(int $courseid, int $userid, int $limit = self::ROUND, int $sectionid = 0): array {
        global $DB;
        $attempts = mastery::visible_attempts($courseid, $userid, 'answers');
        if (!$attempts) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts), SQL_PARAMS_NAMED, 'usage');
        $params += ['courseid' => $courseid, 'userid' => $userid, 'now' => time()];
        $extra = '';
        if ($sectionid) {
            $extra = 'AND c.sectionid = :sectionid';
            $params['sectionid'] = $sectionid;
        }
        $sql = "SELECT c.*, qa.questionsummary, qa.rightanswer
                  FROM {format_atlas_fsrs_cards} c
                  JOIN {question_attempts} qa ON qa.id = c.questionattemptid
                 WHERE c.courseid = :courseid AND c.userid = :userid AND c.due_time <= :now {$extra}
                       AND qa.questionusageid {$insql}
              ORDER BY c.due_time, c.id";
        $cards = array_filter(
            $DB->get_records_sql($sql, $params, 0, self::MAX_CARDS),
            fn(stdClass $card): bool => trim((string) $card->questionsummary) !== '' && trim((string) $card->rightanswer) !== ''
        );
        return array_slice($cards, 0, $limit);
    }

    /**
     * A card whose answer the person may see.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param int $cardid Card.
     * @return stdClass With question and answer as plain text.
     */
    public static function get(int $courseid, int $userid, int $cardid): stdClass {
        global $DB;
        $sql = "SELECT c.*, qa.questionsummary, qa.rightanswer, qa.questionusageid
                  FROM {format_atlas_fsrs_cards} c
                  JOIN {question_attempts} qa ON qa.id = c.questionattemptid
                 WHERE c.id = :id AND c.courseid = :courseid AND c.userid = :userid";
        $card = $DB->get_record_sql($sql, ['id' => $cardid, 'courseid' => $courseid, 'userid' => $userid], MUST_EXIST);
        if (!isset(mastery::visible_attempts($courseid, $userid, 'answers')[$card->questionusageid])) {
            throw new \moodle_exception('error_noquestion', 'format_atlas');
        }
        return $card;
    }

    /**
     * Stores how well a card was remembered.
     *
     * @param stdClass $course Course.
     * @param int $userid Person.
     * @param int $cardid Card.
     * @param int $rating Answer from 1 to 4.
     * @return int Days until the card comes back.
     */
    public static function review(stdClass $course, int $userid, int $cardid, int $rating): int {
        global $DB;
        $key = ['id' => $cardid, 'userid' => $userid, 'courseid' => $course->id];
        $card = $DB->get_record(self::TABLE, $key, '*', MUST_EXIST);
        $now = time();
        if ((int) $card->due_time > $now) {
            // Sent twice, for example after a lost connection.
            return (int) ceil(((int) $card->due_time - $now) / DAYSECS);
        }
        $days = ($now - (int) $card->last_review) / DAYSECS;
        [$stability, $difficulty] = fsrs_scheduler::review((float) $card->stability, (float) $card->difficulty, $days, $rating);
        // Never the same day again: a forgotten card comes back tomorrow.
        $wait = max(1, fsrs_scheduler::interval($stability));
        $DB->update_record(self::TABLE, (object) [
            'id' => $card->id, 'stability' => $stability, 'difficulty' => $difficulty, 'last_review' => $now,
            'due_time' => $now + (int) round($wait * DAYSECS), 'reps' => (int) $card->reps + 1,
            'lapses' => (int) $card->lapses + (int) ($rating === fsrs_scheduler::AGAIN),
        ]);
        self::forget_count((int) $course->id, $userid);
        return (int) round($wait);
    }
}
