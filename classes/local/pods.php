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

use stdClass;

/**
 * Study pods: three to five learners who work on a section together for a week.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pods {
    /** @var int People from which a pod is complete enough to start. */
    public const SMALLEST = 3;

    /** @var int People in a pod at most. */
    public const LARGEST = 5;

    /** @var int Days that a pod lasts. */
    public const DAYS = 7;

    /**
     * Pod of a person in a section.
     *
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return stdClass|null
     */
    private static function mine(int $sectionid, int $userid): ?stdClass {
        global $DB;
        $sql = "SELECT p.*
                  FROM {format_atlas_study_pods} p
                  JOIN {format_atlas_pod_members} m ON m.podid = p.id
                 WHERE p.sectionid = :sectionid AND m.userid = :userid AND p.expires_at > :now
              ORDER BY p.id DESC";
        $rows = $DB->get_records_sql($sql, ['sectionid' => $sectionid, 'userid' => $userid, 'now' => time()], 0, 1);
        return $rows ? reset($rows) : null;
    }

    /**
     * Joins the pod that is nearest to being complete, or starts one.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     */
    public static function join(stdClass $course, int $sectionid, int $userid): void {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('format_atlas')->get_lock("pods-{$sectionid}", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if (self::mine($sectionid, $userid)) {
                return;
            }
            $groupid = people::filing_group($course, $userid);
            if ($groupid === people::NO_GROUP) {
                throw new \moodle_exception('pod_nogroup', 'format_atlas');
            }
            $sql = "SELECT p.id, COUNT(m.id) AS members
                      FROM {format_atlas_study_pods} p
                      JOIN {format_atlas_pod_members} m ON m.podid = p.id
                     WHERE p.sectionid = :sectionid AND p.groupid = :groupid AND p.expires_at > :soon
                  GROUP BY p.id
                    HAVING COUNT(m.id) < :largest
                  ORDER BY COUNT(m.id) DESC, p.id";
            // A pod that ends tomorrow is no help to somebody new.
            $params = ['sectionid' => $sectionid, 'groupid' => $groupid, 'soon' => time() + DAYSECS, 'largest' => self::LARGEST];
            $open = $DB->get_records_sql($sql, $params, 0, 1);
            $podid = $open ? (int) reset($open)->id : self::start((int) $course->id, $sectionid, $groupid);
            $DB->insert_record(
                'format_atlas_pod_members',
                (object) ['podid' => $podid, 'userid' => $userid, 'timecreated' => time()]
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Starts a pod.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $groupid Group.
     * @return int Id.
     */
    private static function start(int $courseid, int $sectionid, int $groupid): int {
        global $DB;
        $number = $DB->count_records('format_atlas_study_pods', ['sectionid' => $sectionid]) + 1;
        return (int) $DB->insert_record('format_atlas_study_pods', (object) [
            'courseid' => $courseid, 'sectionid' => $sectionid, 'groupid' => $groupid, 'pod_name' => (string) $number,
            'expires_at' => time() + self::DAYS * DAYSECS, 'timecreated' => time(),
        ]);
    }

    /**
     * Leaves the pod. An empty pod is removed.
     *
     * @param int $sectionid Section id.
     * @param int $userid Person.
     */
    public static function leave(int $sectionid, int $userid): void {
        global $DB;
        $pod = self::mine($sectionid, $userid);
        if (!$pod) {
            return;
        }
        $DB->delete_records('format_atlas_pod_members', ['podid' => $pod->id, 'userid' => $userid]);
        if (!$DB->record_exists('format_atlas_pod_members', ['podid' => $pod->id])) {
            $DB->delete_records('format_atlas_study_pods', ['id' => $pod->id]);
        }
    }

    /**
     * Data for the side panel.
     *
     * @param stdClass $course Course.
     * @param int $sectionid Section id.
     * @param int $userid Person.
     * @return array
     */
    public static function export(stdClass $course, int $sectionid, int $userid): array {
        global $CFG, $DB;
        $pod = self::mine($sectionid, $userid);
        if (!$pod) {
            return ['joined' => false, 'nogroup' => people::filing_group($course, $userid) === people::NO_GROUP];
        }
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT u.id, {$fields}
                  FROM {format_atlas_pod_members} m
                  JOIN {user} u ON u.id = m.userid AND u.deleted = 0
                 WHERE m.podid = :podid
              ORDER BY m.id";
        $members = $DB->get_records_sql($sql, ['podid' => $pod->id]);
        $list = [];
        foreach ($members as $member) {
            $url = $CFG->messaging && (int) $member->id !== $userid
                ? (new \moodle_url('/message/index.php', ['id' => $member->id]))->out(false) : '';
            $list[] = ['name' => fullname($member), 'url' => $url, 'me' => (int) $member->id === $userid];
        }
        return [
            'joined' => true,
            'name' => get_string('pod_name', 'format_atlas', $pod->pod_name),
            'members' => $list,
            'waiting' => max(0, self::SMALLEST - count($list)),
            'ends' => userdate($pod->expires_at, get_string('strftimedateshort', 'core_langconfig')),
        ];
    }

    /**
     * Removes pods whose week is over.
     */
    public static function expire(): void {
        cleanup::pods('expires_at < :now', ['now' => time()]);
    }
}
