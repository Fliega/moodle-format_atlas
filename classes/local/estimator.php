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

/**
 * Estimates how long activities take, from their content and without any outside service.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class estimator {
    /** @var int[] Minutes for kinds of activities whose content says little about their length. */
    private const DEFAULTS = [
        'assign' => 60, 'bigbluebuttonbn' => 60, 'choice' => 2, 'data' => 20, 'feedback' => 5, 'folder' => 10, 'forum' => 15,
        'glossary' => 10, 'h5pactivity' => 15, 'imscp' => 20, 'lti' => 30, 'resource' => 15, 'scorm' => 30, 'survey' => 5,
        'url' => 10, 'wiki' => 20, 'workshop' => 60, 'subsection' => 0, 'label' => 0,
    ];

    /** @var int Minutes for an embedded video whose length is unknown. */
    private const VIDEO = 5;

    /** @var int Longest estimate for one activity. */
    private const LONGEST = 600;

    /** @var array Tables with texts: table, column of the instance, text columns. */
    private const TEXTS = [
        'page' => [['page', 'id', ['content']]],
        'label' => [['label', 'id', ['intro']]],
        'book' => [['book_chapters', 'bookid', ['content']]],
        'lesson' => [['lesson_pages', 'lessonid', ['contents']]],
        'assign' => [['assign', 'id', ['intro']]],
    ];

    /**
     * Minutes for all activities of a course.
     *
     * @param \course_modinfo $modinfo Course.
     * @return int[] Minutes by course module id.
     */
    public static function course(\course_modinfo $modinfo): array {
        $minutes = [];
        foreach ($modinfo->get_instances() as $modname => $cms) {
            $instances = [];
            foreach ($cms as $cm) {
                $instances[(int) $cm->instance] = (int) $cm->id;
            }
            foreach (self::for_module($modname, array_keys($instances)) as $instanceid => $value) {
                $minutes[$instances[$instanceid]] = $value;
            }
        }
        return $minutes;
    }

    /**
     * Minutes for activities of one kind.
     *
     * @param string $modname Kind of activity.
     * @param int[] $instanceids Instance ids.
     * @return int[] Minutes by instance id.
     */
    private static function for_module(string $modname, array $instanceids): array {
        $minutes = array_fill_keys($instanceids, self::DEFAULTS[$modname] ?? 10);
        if ($modname === 'quiz') {
            return self::quizzes($instanceids);
        }
        if (!isset(self::TEXTS[$modname])) {
            return $minutes;
        }
        $base = $modname === 'assign' ? self::DEFAULTS['assign'] : 0;
        $reading = self::reading(self::TEXTS[$modname], $instanceids);
        foreach ($instanceids as $id) {
            $minutes[$id] = min(self::LONGEST, $base + ($reading[$id] ?? 0));
            if ($modname !== 'label') {
                $minutes[$id] = max(1, $minutes[$id]);
            }
        }
        return $minutes;
    }

    /**
     * Reading time of the texts of activities.
     *
     * @param array $tables Tables as in TEXTS.
     * @param int[] $instanceids Instance ids.
     * @return int[] Minutes by instance id.
     */
    private static function reading(array $tables, array $instanceids): array {
        global $DB;
        $seconds = [];
        foreach ($tables as [$table, $column, $texts]) {
            [$insql, $params] = $DB->get_in_or_equal($instanceids);
            $fields = $column === 'id' ? 'id, ' : "id, {$column}, ";
            $records = $DB->get_recordset_select($table, "{$column} {$insql}", $params, '', $fields . implode(', ', $texts));
            foreach ($records as $record) {
                foreach ($texts as $text) {
                    $seconds[$record->$column] = ($seconds[$record->$column] ?? 0) + self::seconds((string) $record->$text);
                }
            }
            $records->close();
        }
        return array_map(fn(int $value): int => (int) ceil($value / 60), $seconds);
    }

    /**
     * Seconds needed to read a text and watch the videos in it.
     *
     * @param string $html Text.
     * @return int
     */
    public static function seconds(string $html): int {
        $speed = max(50, (int) (get_config('format_atlas', 'wordsperminute') ?: 200));
        $videos = preg_match_all('~<video\b|<iframe\b|youtube\.com/watch|youtu\.be/|vimeo\.com/\d~i', $html);
        return (int) round(count_words($html) / $speed * 60) + $videos * self::VIDEO * 60;
    }

    /**
     * Minutes for quizzes: the number of questions, at most the time limit.
     *
     * @param int[] $instanceids Quiz ids.
     * @return int[]
     */
    private static function quizzes(array $instanceids): array {
        global $DB;
        $perquestion = max(1, (int) (get_config('format_atlas', 'minutesperquestion') ?: 2));
        [$insql, $params] = $DB->get_in_or_equal($instanceids);
        $sql = "SELECT q.id, q.timelimit, COUNT(s.id) AS slots
                  FROM {quiz} q
             LEFT JOIN {quiz_slots} s ON s.quizid = q.id
                 WHERE q.id {$insql}
              GROUP BY q.id, q.timelimit";
        $minutes = array_fill_keys($instanceids, $perquestion);
        foreach ($DB->get_records_sql($sql, $params) as $quiz) {
            $value = max(1, (int) $quiz->slots) * $perquestion;
            $minutes[(int) $quiz->id] = $quiz->timelimit ? min($value, (int) ceil($quiz->timelimit / 60)) : $value;
        }
        return $minutes;
    }

    /**
     * Cognitive load from 0 to 100: mostly time against the weekly budget, then graded and different activities.
     *
     * @param int $minutes Minutes of the section.
     * @param int $graded Graded activities.
     * @param int $activities Activities.
     * @param int $budget Weekly budget in minutes.
     * @return int
     */
    public static function load(int $minutes, int $graded, int $activities, int $budget): int {
        $time = min(1, $minutes / (1.5 * max(1, $budget)));
        return (int) round(70 * $time + 20 * min(1, $graded / 3) + 10 * min(1, $activities / 12));
    }

    /**
     * Word for a load: balanced, heavy or overloaded.
     *
     * @param int $minutes Minutes of the section.
     * @param int $budget Weekly budget in minutes.
     * @return string
     */
    public static function pace(int $minutes, int $budget): string {
        if ($minutes <= $budget) {
            return 'balanced';
        }
        return $minutes <= 1.5 * $budget ? 'heavy' : 'overloaded';
    }
}
