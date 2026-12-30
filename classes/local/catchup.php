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
 * What somebody missed while away from a course for more than five days.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class catchup {
    /** @var int Days away after which the summary appears. */
    public const DAYS = 5;

    /**
     * Summary for the banner.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner.
     * @return array|null Null when the person was not away.
     */
    public static function export(\format_atlas $format, learner $learner): ?array {
        $state = state::get($learner->courseid, $learner->userid);
        $since = (int) $state->previous_visit;
        if (!$since || (int) $state->last_active - $since < self::DAYS * DAYSECS || time() - (int) $state->last_active > DAYSECS) {
            return null;
        }
        $new = $overdue = $soon = [];
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            foreach ($learner->cms($sectionid) as $cmid => $cm) {
                if (!$cm->uservisible || $learner->is_done($cmid)) {
                    continue;
                }
                $name = $cm->get_formatted_name(['escape' => false]);
                $entry = ['name' => $name, 'url' => $cm->url ? $cm->url->out(false) : ''];
                $due = $learner->due($cm);
                if ($due && $due < time() && $learner->map['cms'][$cmid]['tracked']) {
                    $overdue[] = $entry;
                } else if ($due && $due < time() + WEEKSECS) {
                    $soon[] = $entry + ['due' => userdate($due, get_string('strftimedateshort', 'core_langconfig'))];
                } else if ((int) $cm->added > $since) {
                    $new[] = $entry;
                }
            }
        }
        return [
            'days' => intdiv((int) $state->last_active - $since, DAYSECS),
            'new' => count($new),
            'overdue' => array_slice($overdue, 0, 3),
            'soon' => array_slice($soon, 0, 3),
            'hasoverdue' => (bool) $overdue,
            'hassoon' => (bool) $soon,
            'nothing' => !$new && !$overdue && !$soon,
        ];
    }

    /**
     * The same as sentences, for the optional text by AI. Contains no name and nothing about others.
     *
     * @param array $data Summary.
     * @param string $next Name of the next activity.
     * @return string[]
     */
    public static function facts(array $data, string $next): array {
        $facts = ["Days away: {$data['days']}", "New activities: {$data['new']}"];
        foreach ($data['overdue'] as $entry) {
            $facts[] = 'Overdue: ' . $entry['name'];
        }
        foreach ($data['soon'] as $entry) {
            $facts[] = "Due on {$entry['due']}: {$entry['name']}";
        }
        if ($next !== '') {
            $facts[] = 'Next activity: ' . $next;
        }
        return $facts;
    }
}
