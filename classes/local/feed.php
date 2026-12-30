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

use moodle_url;

/**
 * Dates of a course for calendars outside Moodle, protected by a private address.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class feed {
    /** @var string Kind of user key. */
    public const KEY = 'format_atlas_feed';

    /**
     * Page with the address of the feed.
     *
     * @param int $courseid Course id.
     * @return moodle_url
     */
    public static function page_url(int $courseid): moodle_url {
        return new moodle_url('/course/format/atlas/feed.php', ['id' => $courseid]);
    }

    /**
     * Private address of the feed of a person.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return moodle_url
     */
    public static function calendar_url(int $courseid, int $userid): moodle_url {
        global $CFG;
        require_once($CFG->libdir . '/moodlelib.php');
        return new moodle_url('/course/format/atlas/calendar.php', ['key' => get_user_key(self::KEY, $userid, $courseid)]);
    }

    /**
     * Makes the old address useless and creates a new one.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     */
    public static function renew(int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records('user_private_key', ['script' => self::KEY, 'userid' => $userid, 'instance' => $courseid]);
    }

    /**
     * The dates of a person in the iCalendar format.
     *
     * @param \format_atlas $format Course format.
     * @param int $userid Person.
     * @return string
     */
    public static function calendar(\format_atlas $format, int $userid): string {
        global $CFG;
        require_once($CFG->libdir . '/bennu/bennu.inc.php');
        $courseid = (int) $format->get_courseid();
        $host = (string) parse_url($CFG->wwwroot, PHP_URL_HOST);
        $learner = learner::for_user($courseid, $userid);
        $coursename = format_string($format->get_course()->fullname, true, ['escape' => false]);
        $calendar = new \iCalendar();
        $calendar->add_property('method', 'PUBLISH');
        $calendar->add_property('prodid', '-//Moodle//format_atlas//EN');
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            foreach ($learner->cms($sectionid) as $cm) {
                $due = $learner->due($cm);
                if (!$due || !$cm->uservisible) {
                    continue;
                }
                $event = new \iCalendar_event();
                $event->add_property('uid', "atlas-{$cm->id}@{$host}");
                $event->add_property('summary', $cm->get_formatted_name(['escape' => false]));
                $event->add_property('description', $coursename . ($cm->url ? "\n" . $cm->url->out(false) : ''));
                $event->add_property('class', 'PRIVATE');
                $event->add_property('dtstamp', \Bennu::timestamp_to_datetime());
                $event->add_property('last-modified', \Bennu::timestamp_to_datetime((int) $cm->added));
                $event->add_property('dtstart', \Bennu::timestamp_to_datetime($due - 900));
                $event->add_property('dtend', \Bennu::timestamp_to_datetime($due));
                $calendar->add_component($event);
            }
        }
        return (string) $calendar->serialize();
    }
}
