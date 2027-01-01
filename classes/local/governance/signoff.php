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

use format_atlas\local\course_map;

/**
 * Confirmations of learners that they have read and understood a section.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signoff {
    /** @var array Times by course, person and section, for this request. */
    private static array $times = [];

    /**
     * When a person confirmed a section. What was confirmed before the work of the last term was removed counts no more.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return int 0 when it is open.
     */
    public static function time(int $courseid, int $sectionid, int $userid): int {
        global $DB;
        $key = "$courseid-$userid";
        if (!isset(self::$times[$key])) {
            $rows = $DB->get_records_select(
                audit_log::TABLE,
                'courseid = :courseid AND userid = :userid AND event_key = :event AND id > :since',
                [
                    'courseid' => $courseid, 'userid' => $userid, 'event' => 'signoff',
                    'since' => audit_log::last_clearing($courseid),
                ],
                'id',
                'id, itemid, timecreated'
            );
            self::$times[$key] = array_map('intval', array_column($rows, 'timecreated', 'itemid'));
        }
        return self::$times[$key][$sectionid] ?? 0;
    }

    /**
     * Forgets what was read in this request.
     */
    public static function reset(): void {
        self::$times = [];
    }

    /**
     * Stores a confirmation. All tracked activities have to be done first.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     */
    public static function confirm(int $courseid, int $sectionid, int $userid): void {
        $map = course_map::get($courseid);
        if (empty($map['sections'][$sectionid]['signoff'])) {
            throw new \moodle_exception('error_nosignoff', 'format_atlas');
        }
        $progress = \format_atlas\local\learner::for_user($courseid, $userid)->section_progress($sectionid);
        if ($progress['done'] < $progress['total']) {
            throw new \moodle_exception('error_signoffearly', 'format_atlas');
        }
        if (self::time($courseid, $sectionid, $userid)) {
            return;
        }
        // The state of the texts at this moment belongs to the confirmation.
        $section = get_fast_modinfo($courseid)->get_section_info_by_id($sectionid);
        $version = hash('sha256', json_encode([$section->name, $section->summary, $map['sections'][$sectionid]['cmids']]));
        audit_log::write($courseid, $userid, 'signoff', $sectionid, ['version' => substr($version, 0, 16)]);
        self::reset();
    }

    /**
     * Data for the templates.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return array|null Null when the section needs no confirmation.
     */
    public static function export(int $courseid, int $sectionid, int $userid): ?array {
        if (empty(course_map::get($courseid)['sections'][$sectionid]['signoff'])) {
            return null;
        }
        $progress = \format_atlas\local\learner::for_user($courseid, $userid)->section_progress($sectionid);
        $time = self::time($courseid, $sectionid, $userid);
        return [
            'sectionid' => $sectionid,
            'confirmed' => $time ? userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')) : '',
            'ready' => $progress['done'] >= $progress['total'],
        ];
    }
}
