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

use backup;
use backup_controller;
use context_course;
use context_module;
use format_atlas\local\core_actions;
use format_atlas\local\course_map;
use format_atlas\local\section_meta;
use restore_controller;
use restore_dbops;
use stdClass;

/**
 * Master courses: locked sections and their activities are copied to linked courses and kept the same there.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class blueprint {
    /** @var string Links between courses. */
    private const LINKS = 'format_atlas_blueprint_links';

    /** @var string What was copied to where. */
    private const MAP = 'format_atlas_blueprint_map';

    /** @var string[] Activities without work of learners. A changed one replaces its copy. */
    private const CONTENT = ['page', 'label', 'url', 'book', 'resource', 'folder', 'imscp'];

    /** @var string[] Rights that authors of a linked course lose for copied activities. */
    private const RIGHTS = ['moodle/course:manageactivities', 'moodle/course:activityvisibility'];

    /**
     * Courses linked to a master course.
     *
     * @param int $courseid Master course.
     * @return stdClass[] Links with the full name of the course.
     */
    public static function children(int $courseid): array {
        global $DB;
        $sql = "SELECT l.*, c.fullname
                  FROM {format_atlas_blueprint_links} l
                  JOIN {course} c ON c.id = l.childcourseid
                 WHERE l.mastercourseid = :courseid
              ORDER BY c.fullname, l.id";
        return $DB->get_records_sql($sql, ['courseid' => $courseid]);
    }

    /**
     * The links for the page.
     *
     * @param int $courseid Master course.
     * @return array
     */
    public static function export(int $courseid): array {
        return array_values(array_map(function (stdClass $link): array {
            $counts = json_decode((string) $link->laststatus);
            return [
                'id' => (int) $link->id,
                'name' => format_string(
                    $link->fullname,
                    true,
                    ['context' => context_course::instance($link->childcourseid), 'escape' => false]
                ),
                'url' => (new \moodle_url('/course/view.php', ['id' => $link->childcourseid]))->out(false),
                'synced' => $link->lastsync
                    ? userdate($link->lastsync, get_string('strftimedatetimeshort', 'core_langconfig'))
                    : get_string('blueprint_never', 'format_atlas'),
                'status' => $counts ? get_string('blueprint_status', 'format_atlas', $counts) : '',
            ];
        }, self::children($courseid)));
    }

    /**
     * The master course that a course belongs to.
     *
     * @param int $courseid Linked course.
     * @return array|null Its name.
     */
    public static function master(int $courseid): ?array {
        global $DB;
        $id = $DB->get_field(self::LINKS, 'mastercourseid', ['childcourseid' => $courseid]);
        $course = $id ? $DB->get_record('course', ['id' => $id], 'id, fullname') : null;
        return $course ? ['name' => format_string($course->fullname, true, [
            'context' => context_course::instance($course->id), 'escape' => false,
        ])] : null;
    }

    /**
     * Links a course. It must use this format, and neither course may be on both sides.
     *
     * @param int $masterid Master course.
     * @param int $childid Course that receives the sections.
     * @param int $userid Person who does it.
     * @return int Id of the link.
     */
    public static function link(int $masterid, int $childid, int $userid): int {
        global $DB;
        foreach ([$masterid, $childid] as $courseid) {
            require_capability('format/atlas:manageblueprint', context_course::instance($courseid), $userid);
        }
        $isused = $DB->record_exists(self::LINKS, ['childcourseid' => $masterid])
            || $DB->record_exists(self::LINKS, ['mastercourseid' => $childid])
            || $DB->record_exists(self::LINKS, ['childcourseid' => $childid]);
        if ($masterid === $childid || $isused || get_course($childid)->format !== 'atlas') {
            throw new \moodle_exception('error_link', 'format_atlas');
        }
        return (int) $DB->insert_record(self::LINKS, (object) [
            'mastercourseid' => $masterid, 'childcourseid' => $childid, 'usermodified' => $userid, 'lastsync' => 0,
            'laststatus' => '', 'timecreated' => time(),
        ]);
    }

    /**
     * Removes a link. The copies stay in the course and can be changed again.
     *
     * @param int $masterid Master course.
     * @param int $linkid Link.
     */
    public static function unlink(int $masterid, int $linkid): void {
        global $DB;
        $link = $DB->get_record(self::LINKS, ['id' => $linkid, 'mastercourseid' => $masterid], '*', MUST_EXIST);
        foreach ($DB->get_records(self::MAP, ['linkid' => $linkid, 'itemtype' => 'cm']) as $row) {
            self::protect((int) $row->targetid, false);
        }
        $DB->delete_records(self::MAP, ['linkid' => $linkid]);
        $DB->delete_records(self::LINKS, ['id' => $linkid]);
        locks::reset();
        course_map::purge((int) $link->childcourseid);
        rebuild_course_cache((int) $link->childcourseid, true);
    }

    /**
     * Brings the locked sections of the master course to a linked course.
     *
     * @param int $linkid Link.
     * @return array Counts: sections, created, replaced and changed (activities with work of learners that differ now).
     */
    public static function sync(int $linkid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $link = $DB->get_record(self::LINKS, ['id' => $linkid], '*', MUST_EXIST);
        $counts = ['sections' => 0, 'created' => 0, 'replaced' => 0, 'changed' => 0];
        $masterid = (int) $link->mastercourseid;
        locks::while_syncing(function () use ($link, $masterid, &$counts): void {
            foreach (course_map::get($masterid)['sections'] as $id => $data) {
                if ($data['locked']) {
                    $target = self::copy_section($link, $id);
                    self::copy_activities($link, $data['cmids'], $target, $counts);
                    $counts['sections']++;
                }
            }
            self::release_unlocked($link);
        });
        $DB->update_record(self::LINKS, (object) ['id' => $linkid, 'lastsync' => time(), 'laststatus' => json_encode($counts)]);
        course_map::purge((int) $link->childcourseid);
        rebuild_course_cache((int) $link->childcourseid, true);
        audit_log::add((int) $link->childcourseid, (int) $link->usermodified, 'synced', 0, $counts);
        return $counts;
    }

    /**
     * Where something was copied to.
     *
     * @param int $linkid Link.
     * @param string $type section or cm.
     * @param int $sourceid Id in the master course.
     * @return stdClass|null
     */
    private static function mapped(int $linkid, string $type, int $sourceid): ?stdClass {
        global $DB;
        return $DB->get_record(self::MAP, ['linkid' => $linkid, 'itemtype' => $type, 'sourceid' => $sourceid]) ?: null;
    }

    /**
     * Remembers where something was copied to.
     *
     * @param int $linkid Link.
     * @param string $type section or cm.
     * @param int $sourceid Id in the master course.
     * @param int $targetid Id in the linked course.
     * @param string $hash Fingerprint of the content.
     */
    private static function remember(int $linkid, string $type, int $sourceid, int $targetid, string $hash): void {
        global $DB;
        $row = self::mapped($linkid, $type, $sourceid) ?? (object) [
            'linkid' => $linkid, 'itemtype' => $type, 'sourceid' => $sourceid,
        ];
        $row->targetid = $targetid;
        $row->sourcehash = $hash;
        $row->timemodified = time();
        isset($row->id) ? $DB->update_record(self::MAP, $row) : $DB->insert_record(self::MAP, $row);
    }

    /**
     * Copies name, description and details of a section.
     *
     * @param stdClass $link Link.
     * @param int $sourceid Section of the master course.
     * @return int Section of the linked course.
     */
    private static function copy_section(stdClass $link, int $sourceid): int {
        global $DB;
        $childid = (int) $link->childcourseid;
        $source = get_fast_modinfo($link->mastercourseid)->get_section_info_by_id($sourceid);
        $map = self::mapped((int) $link->id, 'section', $sourceid);
        $actions = \core_courseformat\formatactions::section($childid);
        $targetid = $map && $DB->record_exists(
            'course_sections',
            ['id' => $map->targetid, 'course' => $childid]
        ) ? (int) $map->targetid : 0;
        $targetid = $targetid ?: (int) $actions->create()->id;
        $target = get_fast_modinfo($childid)->get_section_info_by_id($targetid);
        self::copy_files((int) $link->mastercourseid, $childid, 'course', 'section', $sourceid, $targetid);
        self::copy_files(
            (int) $link->mastercourseid,
            $childid,
            'format_atlas',
            \format_atlas\local\covers::FILEAREA,
            $sourceid,
            $targetid
        );
        $format = \core_courseformat\base::instance($link->mastercourseid);
        $actions->update($target, [
            'name' => (string) $source->name !== '' ? $source->name : $format->get_plain_section_name($source),
            'summary' => $source->summary, 'summaryformat' => $source->summaryformat, 'visible' => (int) $source->visible,
        ]);
        $meta = (array) section_meta::get($sourceid);
        $keep = [
            'archetype_role', 'estimated_minutes', 'credit_value', 'credit_framework', 'cover', 'labs', 'skills', 'outcomes',
            'signoff_required',
        ];
        section_meta::save($childid, $targetid, array_intersect_key($meta, array_flip($keep)));
        self::remember((int) $link->id, 'section', $sourceid, $targetid, sha1((string) $source->summary));
        locks::reset();
        return $targetid;
    }

    /**
     * Replaces the files of an area.
     *
     * @param int $masterid Master course.
     * @param int $childid Linked course.
     * @param string $component Component.
     * @param string $area File area.
     * @param int $sourceid Section of the master course.
     * @param int $targetid Section of the linked course.
     */
    private static function copy_files(
        int $masterid,
        int $childid,
        string $component,
        string $area,
        int $sourceid,
        int $targetid
    ): void {
        $storage = get_file_storage();
        $to = context_course::instance($childid)->id;
        $storage->delete_area_files($to, $component, $area, $targetid);
        foreach (
            $storage->get_area_files(context_course::instance($masterid)->id, $component, $area, $sourceid, 'id', false) as $file
        ) {
            $storage->create_file_from_storedfile(['contextid' => $to, 'itemid' => $targetid], $file);
        }
    }

    /**
     * Copies the activities of a section in their order.
     *
     * @param stdClass $link Link.
     * @param int[] $cmids Activities of the master course.
     * @param int $sectionid Section of the linked course.
     * @param array $counts Counts.
     */
    private static function copy_activities(stdClass $link, array $cmids, int $sectionid, array &$counts): void {
        global $DB;
        $modinfo = get_fast_modinfo($link->mastercourseid);
        $childid = (int) $link->childcourseid;
        foreach ($cmids as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $hash = self::hash_activity($cm);
            $map = self::mapped((int) $link->id, 'cm', $cmid);
            $old = $map && $DB->record_exists(
                'course_modules',
                ['id' => $map->targetid, 'course' => $childid, 'deletioninprogress' => 0]
            )
                ? (int) $map->targetid : 0;
            $iscontent = in_array($cm->modname, self::CONTENT, true);
            if ($old && ($map->sourcehash === $hash || !$iscontent)) {
                $counts['changed'] += (int) ($map->sourcehash !== $hash);
                $newid = $old;
            } else {
                $newid = self::copy_activity($cmid, $childid, (int) $link->usermodified);
                if (!$newid) {
                    continue;
                }
                self::remember((int) $link->id, 'cm', $cmid, $newid, $hash);
                self::protect($newid, true);
                $counts[$old ? 'replaced' : 'created']++;
            }
            // Moving everything once more to the end keeps the order of the master course.
            core_actions::move_to_end($childid, $newid, $sectionid);
            if ($old && $old !== $newid) {
                self::protect($old, false);
                core_actions::delete($childid, $old);
            }
            $meta = course_map::get((int) $link->mastercourseid)['cms'][$cmid];
            section_meta::save_cm(
                $childid,
                $newid,
                [
                    // An estimate is made anew in the other course, only minutes set by hand travel.
                    'estimated_minutes' => $meta['ownminutes'] ? $meta['minutes'] : null,
                    'is_mandatory' => $meta['mandatory'],
                ]
            );
        }
    }

    /**
     * Fingerprint of the settings and texts of an activity.
     *
     * @param \cm_info $cm Course module.
     * @return string
     */
    private static function hash_activity(\cm_info $cm): string {
        global $DB;
        $row = (array) $DB->get_record($cm->modname, ['id' => $cm->instance]);
        unset($row['timemodified'], $row['timecreated'], $row['revision']);
        $files = $DB->get_fieldset_select(
            'files',
            'contenthash',
            'contextid = :id AND filesize > 0 ORDER BY contenthash',
            ['id' => $cm->context->id]
        );
        $parts = [$row, (int) $cm->visible, $files];
        if ($cm->modname === 'book') {
            $parts[] = array_values(
                $DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum', 'pagenum, title, content, hidden')
            );
        }
        return sha1(json_encode($parts));
    }

    /**
     * Copies an activity without any data of people.
     *
     * @param int $cmid Activity.
     * @param int $courseid Course that receives it.
     * @param int $userid Person who has linked the courses.
     * @return int Course module id, 0 when it could not be copied.
     */
    private static function copy_activity(int $cmid, int $courseid, int $userid): int {
        global $CFG;
        $backup = new backup_controller(
            backup::TYPE_1ACTIVITY,
            $cmid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $userid
        );
        $backupid = $backup->get_backupid();
        $path = $backup->get_plan()->get_basepath();
        $backup->execute_plan();
        $backup->destroy();
        $restore = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $userid,
            backup::TARGET_CURRENT_ADDING
        );
        $newid = 0;
        try {
            if ($restore->execute_precheck() || empty($restore->get_precheck_results()['errors'])) {
                $restore->execute_plan();
                foreach ($restore->get_plan()->get_tasks() as $task) {
                    if ($task instanceof \restore_activity_task && (int) $task->get_old_moduleid() === $cmid) {
                        $newid = (int) $task->get_moduleid();
                    }
                }
            }
        } finally {
            $restore->destroy();
            if (empty($CFG->keeptempdirectoriesonbackup)) {
                fulldelete($path);
            }
        }
        return $newid;
    }

    /**
     * Takes the right to change a copied activity from everybody who does not manage master courses, or gives it back.
     *
     * @param int $cmid Activity of the linked course.
     * @param bool $isprotected Whether it is protected.
     */
    private static function protect(int $cmid, bool $isprotected): void {
        $context = context_module::instance($cmid, IGNORE_MISSING);
        if (!$context) {
            return;
        }
        $managers = array_keys(get_roles_with_capability('format/atlas:manageblueprint', CAP_ALLOW, $context));
        foreach (self::RIGHTS as $right) {
            foreach (array_keys(get_roles_with_capability($right, null, $context)) as $roleid) {
                if (!$isprotected) {
                    unassign_capability($right, $roleid, $context->id);
                } else if (!in_array($roleid, $managers)) {
                    assign_capability($right, CAP_PREVENT, $roleid, $context->id, true);
                }
            }
        }
    }

    /**
     * Releases copies of sections that the master course does not lock any more.
     *
     * @param stdClass $link Link.
     */
    private static function release_unlocked(stdClass $link): void {
        global $DB;
        $map = course_map::get((int) $link->mastercourseid);
        foreach ($DB->get_records(self::MAP, ['linkid' => $link->id]) as $row) {
            $sectionid = $row->itemtype === 'section' ? (int) $row->sourceid : ($map['cms'][$row->sourceid]['sectionid'] ?? 0);
            if (empty($map['sections'][$sectionid]['locked'])) {
                if ($row->itemtype === 'cm') {
                    self::protect((int) $row->targetid, false);
                }
                $DB->delete_records(self::MAP, ['id' => $row->id]);
            }
        }
    }
}
