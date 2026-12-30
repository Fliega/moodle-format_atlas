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

namespace format_atlas;

use core\event\base;
use format_atlas\local\cleanup;
use format_atlas\local\course_map;
use format_atlas\local\engine\mastery;
use format_atlas\local\features;
use format_atlas\local\governance\audit_log;
use format_atlas\local\webhooks;
use format_atlas\local\habits;
use format_atlas\local\people;

/**
 * Reacts to what happens in courses of this format.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Whether an event belongs to a course of this format.
     *
     * @param base $event Event.
     * @return bool
     */
    private static function is_ours(base $event): bool {
        return (int) $event->courseid > SITEID
            && \core_courseformat\base::instance((int) $event->courseid)->get_format() === 'atlas';
    }

    /**
     * An activity was completed or reset.
     *
     * @param \core\event\course_module_completion_updated $event Event.
     */
    public static function completed(\core\event\course_module_completion_updated $event): void {
        if (!self::is_ours($event)) {
            return;
        }
        $userid = (int) $event->relateduserid;
        $courseid = (int) $event->courseid;
        local\learner::reset();
        $state = (int) ($event->other['completionstate'] ?? 0);
        $isdone = in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
        if ($isdone || self::is_withdrawn($event)) {
            audit_log::add($courseid, $userid, $isdone ? 'completed' : 'reopened', (int) $event->contextinstanceid, [
                'state' => $state, 'byother' => $userid !== (int) $event->userid,
            ]);
        }
        // Somebody else, for example a teacher who overrides completion, does not make a study day.
        if ($isdone) {
            self::announce($courseid, $userid, (int) $event->contextinstanceid);
        }
        if ($isdone && $userid === (int) $event->userid && people::is_learner($courseid, $userid)) {
            habits::studied(get_course($courseid), $userid);
        }
    }

    /**
     * Whether a completion was taken back. Moodle also reports "not complete" when an activity with several conditions is opened
     * for the first time.
     *
     * @param \core\event\course_module_completion_updated $event Event with a state other than complete.
     * @return bool
     */
    private static function is_withdrawn(\core\event\course_module_completion_updated $event): bool {
        $cm = get_fast_modinfo($event->courseid)->cms[$event->contextinstanceid] ?? null;
        if (!empty($event->other['overrideby']) || ($cm && (int) $cm->completion === COMPLETION_TRACKING_MANUAL)) {
            return true;
        }
        return audit_log::last_completion((int) $event->courseid, (int) $event->relateduserid, (int) $event->contextinstanceid)
            === 'completed';
    }

    /**
     * New results of a person: the mastery has to be worked out again.
     *
     * @param base $event Event.
     */
    public static function graded(base $event): void {
        if ($event->relateduserid && self::is_ours($event)) {
            mastery::outdate((int) $event->courseid, (int) $event->relateduserid);
            local\learner::reset();
            self::note_testouts((int) $event->courseid, (int) $event->relateduserid);
        }
    }

    /**
     * Tells other systems when a learner has finished the last activity of a section.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @param int $cmid Activity that was completed.
     */
    private static function announce(int $courseid, int $userid, int $cmid): void {
        if (!webhooks::targets()) {
            return;
        }
        $sectionid = course_map::get($courseid)['cms'][$cmid]['sectionid'] ?? 0;
        $learner = local\learner::for_user($courseid, $userid);
        if (!isset($learner->map['sections'][$sectionid])) {
            return;
        }
        $progress = $learner->section_progress($sectionid);
        if ($progress['total'] && $progress['done'] === $progress['total']) {
            $name = \core_courseformat\base::instance($courseid)->get_plain_section_name(
                $learner->modinfo->get_section_info_by_id($sectionid)
            );
            webhooks::send(get_course($courseid), 'section.completed', ['section' => $name], $userid);
        }
    }

    /**
     * Writes sections that a person may skip after a placement test into the audit log, once each.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     */
    private static function note_testouts(int $courseid, int $userid): void {
        global $DB;
        $sections = array_filter(course_map::get($courseid)['sections'], fn(array $one): bool => $one['testoutcmid'] > 0);
        if (!$sections || !features::on($courseid, 'auditlog')) {
            return;
        }
        $learner = local\learner::for_user($courseid, $userid);
        foreach (array_keys($sections) as $id) {
            $key = ['courseid' => $courseid, 'userid' => $userid, 'event_key' => 'testout', 'itemid' => $id];
            if ($learner->is_exempt($id) && !$DB->record_exists(audit_log::TABLE, $key)) {
                audit_log::add($courseid, $userid, 'testout', $id, ['cmid' => $sections[$id]['testoutcmid']]);
            }
        }
    }

    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event Event.
     */
    public static function cm_deleted(\core\event\course_module_deleted $event): void {
        cleanup::cm((int) $event->courseid, (int) $event->objectid);
    }

    /**
     * A section was deleted.
     *
     * @param \core\event\course_section_deleted $event Event.
     */
    public static function section_deleted(\core\event\course_section_deleted $event): void {
        cleanup::section((int) $event->courseid, (int) $event->objectid);
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        cleanup::course((int) $event->objectid);
    }

    /**
     * Somebody has left a course: pods and presence end. The rest stays until the course is reset, as in Moodle itself.
     *
     * @param \core\event\user_enrolment_deleted $event Event.
     */
    public static function unenrolled(\core\event\user_enrolment_deleted $event): void {
        global $DB;
        if (empty($event->other['userenrolment']['lastenrol'])) {
            return;
        }
        $params = ['courseid' => $event->courseid, 'userid' => $event->relateduserid];
        $where = 'userid = :userid AND podid IN (SELECT id FROM {format_atlas_study_pods} WHERE courseid = :courseid)';
        $DB->delete_records_select('format_atlas_pod_members', $where, $params);
        $DB->set_field('format_atlas_user_state', 'presence_sectionid', 0, $params);
    }
}
