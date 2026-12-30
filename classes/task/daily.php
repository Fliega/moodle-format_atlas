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

namespace format_atlas\task;

use format_atlas\local\governance\insights;
use format_atlas\local\notify;
use format_atlas\local\pods;
use format_atlas\local\qa;
use format_atlas\local\state;
use format_atlas\local\webhooks;
use stdClass;

/**
 * Once a day: ends study pods and tells teachers about learners who need help since yesterday.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class daily extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_daily', 'format_atlas');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $DB;
        pods::expire();
        $sql = "SELECT c.* FROM {course} c
                 WHERE c.format = :format AND c.visible = 1 AND c.startdate < :now1 AND (c.enddate = 0 OR c.enddate > :now2)";
        $courses = $DB->get_recordset_sql($sql, ['format' => 'atlas', 'now1' => time(), 'now2' => time()]);
        foreach ($courses as $course) {
            self::check($course);
        }
        $courses->close();
    }

    /**
     * Stores the risk of the learners and tells the teacher of the group about new cases, in one message.
     *
     * @param stdClass $course Course.
     */
    private static function check(stdClass $course): void {
        global $DB;
        $before = $DB->get_records_menu(state::TABLE, ['courseid' => $course->id], '', 'userid, risk_score');
        $admin = get_admin();
        $new = [];
        foreach (insights::get($course, (int) $admin->id)['learners'] as $id => $learner) {
            $old = (int) ($before[$id] ?? 0);
            if ($old === $learner['risk']) {
                continue;
            }
            state::set((int) $course->id, $id, ['risk_score' => $learner['risk']]);
            if ($learner['risk'] >= insights::RISK && $old < insights::RISK) {
                $teacher = qa::assistant($course, $id);
                $new[$teacher] = ($new[$teacher] ?? 0) + 1;
            }
        }
        if ($new) {
            webhooks::send($course, 'learners.at_risk', ['count' => array_sum($new)]);
        }
        unset($new[0]);
        $url = new \moodle_url('/course/format/atlas/insights.php', ['id' => $course->id]);
        foreach ($new as $teacherid => $count) {
            notify::send('risk', $course, 0, $teacherid, 'message_risk', ['count' => $count], $url);
        }
    }
}
