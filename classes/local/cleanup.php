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
 * Removes stored rows when something they belong to is gone.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cleanup {
    /** @var string[] Tables with a column courseid. */
    public const COURSE_TABLES = [
        'format_atlas_section_meta', 'format_atlas_cm_meta', 'format_atlas_branch_edges', 'format_atlas_user_state',
        'format_atlas_fsrs_cards', 'format_atlas_pulse_signals', 'format_atlas_live_sessions', 'format_atlas_portfolios',
        'format_atlas_audit_log',
    ];

    /**
     * Removes everything of a course.
     *
     * @param int $courseid Course id.
     */
    public static function course(int $courseid): void {
        global $DB;
        self::threads('courseid = :courseid', ['courseid' => $courseid]);
        self::pods('courseid = :courseid', ['courseid' => $courseid]);
        foreach (self::COURSE_TABLES as $table) {
            $DB->delete_records($table, ['courseid' => $courseid]);
        }
        $links = $DB->get_fieldset_select(
            'format_atlas_blueprint_links',
            'id',
            'mastercourseid = :master OR childcourseid = :child',
            ['master' => $courseid, 'child' => $courseid]
        );
        foreach ($links as $linkid) {
            $DB->delete_records('format_atlas_blueprint_map', ['linkid' => $linkid]);
            $DB->delete_records('format_atlas_blueprint_links', ['id' => $linkid]);
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, 'format_atlas');
        }
        course_map::purge($courseid);
    }

    /**
     * Removes everything of a section.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     */
    public static function section(int $courseid, int $sectionid): void {
        global $DB;
        self::threads('sectionid = :sectionid', ['sectionid' => $sectionid]);
        self::pods('sectionid = :sectionid', ['sectionid' => $sectionid]);
        $tables = ['section_meta', 'fsrs_cards', 'pulse_signals', 'live_sessions'];
        foreach ($tables as $table) {
            $DB->delete_records('format_atlas_' . $table, ['sectionid' => $sectionid]);
        }
        $DB->delete_records_select(
            graph::TABLE,
            'source_sectionid = :source OR target_sectionid = :target',
            ['source' => $sectionid, 'target' => $sectionid]
        );
        self::mapped('section', $sectionid);
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, 'format_atlas', covers::FILEAREA, $sectionid);
        }
        course_map::purge($courseid);
    }

    /**
     * Removes everything of an activity.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     */
    public static function cm(int $courseid, int $cmid): void {
        global $DB;
        foreach (['cm_meta', 'fsrs_cards', 'pulse_signals'] as $table) {
            $DB->delete_records('format_atlas_' . $table, ['cmid' => $cmid]);
        }
        $DB->set_field(section_meta::TABLE, 'testout_cmid', null, ['testout_cmid' => $cmid]);
        self::mapped('cm', $cmid);
        course_map::purge($courseid);
    }

    /**
     * Forgets that something was copied from or to another course.
     *
     * @param string $type section or cm.
     * @param int $id Id of the section or course module.
     */
    private static function mapped(string $type, int $id): void {
        global $DB;
        $DB->delete_records('format_atlas_blueprint_map', ['itemtype' => $type, 'targetid' => $id]);
    }

    /**
     * Removes questions with their votes.
     *
     * @param string $where Condition.
     * @param array $params Parameters.
     */
    public static function threads(string $where, array $params): void {
        global $DB;
        $DB->delete_records_select(
            'format_atlas_qa_votes',
            "threadid IN (SELECT id FROM {format_atlas_qa_threads} WHERE {$where})",
            $params
        );
        $DB->delete_records_select('format_atlas_qa_threads', $where, $params);
    }

    /**
     * Removes study pods with their members.
     *
     * @param string $where Condition.
     * @param array $params Parameters.
     */
    public static function pods(string $where, array $params): void {
        global $DB;
        $DB->delete_records_select(
            'format_atlas_pod_members',
            "podid IN (SELECT id FROM {format_atlas_study_pods} WHERE {$where})",
            $params
        );
        $DB->delete_records_select('format_atlas_study_pods', $where, $params);
    }
}
