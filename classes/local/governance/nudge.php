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

namespace format_atlas\local\governance;

use format_atlas\local\learner;
use format_atlas\local\notify;
use format_atlas\local\people;
use format_atlas\local\state;
use format_atlas\local\text;
use stdClass;

/**
 * Friendly reminders of teachers to learners who have stopped.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class nudge {
    /** @var int Days between two reminders to the same person. */
    public const PAUSE = 3;

    /** @var int People per request. */
    public const MAX_PEOPLE = 200;

    /**
     * Sends a reminder. People who had one in the last days are left out.
     *
     * @param stdClass $course Course.
     * @param int $senderid Teacher.
     * @param int[] $userids Learners.
     * @param string $text Text; {name} and {activity} are filled in for each person.
     * @return int Number of reminders sent.
     */
    public static function send(stdClass $course, int $senderid, array $userids, string $text): int {
        $text = text::plain($text, 1000);
        if ($text === '') {
            throw new \moodle_exception('error_answer', 'format_atlas');
        }
        $allowed = array_intersect(array_unique($userids), people::learners($course, $senderid));
        $sent = 0;
        foreach (array_slice($allowed, 0, self::MAX_PEOPLE) as $userid) {
            $isdue = false;
            state::update((int) $course->id, $userid, function (stdClass $state) use (&$isdue): array {
                $isdue = (int) $state->last_nudged < time() - self::PAUSE * DAYSECS;
                return $isdue ? ['last_nudged' => time()] : [];
            });
            if (!$isdue) {
                continue;
            }
            $user = \core_user::get_user($userid);
            $next = learner::for_user((int) $course->id, $userid)->next_activity();
            learner::reset();
            $filled = strtr($text, [
                '{name}' => (string) $user->firstname,
                '{activity}' => $next ? $next->get_formatted_name(['escape' => false]) : '',
            ]);
            $url = $next && $next->url ? $next->url : new \moodle_url('/course/view.php', ['id' => $course->id]);
            notify::send('nudge', $course, $senderid, $userid, 'message_nudge', ['text' => $filled], $url);
            $sent++;
        }
        return $sent;
    }
}
