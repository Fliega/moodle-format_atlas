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

namespace format_atlas\backup;

use format_atlas\local\governance\audit_log;
use format_atlas\local\graph;
use format_atlas\local\live;
use format_atlas\local\pulse;
use format_atlas\local\qa;
use format_atlas\local\section_meta;
use format_atlas\local\state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests of backup, restore and copies.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class backup_restore_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $generator->create_atlas_course(2, ['auditlog' => 1, 'archetype' => 'university']);
        $courseid = (int) $this->course->id;
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $quiz = $this->getDataGenerator()->create_module('assign', ['course' => $courseid, 'section' => 1, 'name' => 'Placement']);
        $generator->create_rule(
            ['course' => $courseid, 'source' => 1, 'target' => 2, 'type' => graph::DIAGNOSTIC, 'cmid' => $quiz->cmid]
        );
        $generator->create_section_detail([
            'course' => $courseid, 'section' => 2, 'outcomes' => 'Read & write', 'testout_cmid' => $quiz->cmid,
            'archetype_role' => 'lab', 'cover' => ['file' => 'cover.svg'],
        ]);
        section_meta::save_cm($courseid, (int) $quiz->cmid, ['estimated_minutes' => 33, 'is_mandatory' => 1]);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($courseid)->id, 'component' => 'format_atlas', 'filearea' => 'cover',
            'itemid' => $generator->section($this->course, 2), 'filepath' => '/', 'filename' => 'cover.svg',
        ], '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $generator->finish_section($this->course, 1, $student);
        state::set($courseid, (int) $student->id, ['streak_days' => 3]);
        pulse::set($courseid, $generator->section($this->course, 1), 0, (int) $student->id, 'dense');
        $id = $generator->create_question(['course' => $courseid, 'section' => 1, 'userid' => $student->id, 'title' => 'Why?']);
        qa::vote(qa::get($this->course, $id, 2), 2);
        live::save($courseid, $generator->section($this->course, 1), [
            'timestart' => time(), 'joinurl' => 'https://example.org/room', 'recordingurl' => 'https://example.org/film',
        ]);
    }

    /**
     * Copies the course.
     *
     * @param bool $users Whether people are copied as well.
     * @return int Id of the new course.
     */
    private function copy(bool $users): int {
        global $USER, $CFG;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $users ? \backup::MODE_SAMESITE : \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $file = $backup->get_results()['backup_destination'] ?? null;
        $backup->destroy();
        if ($file) {
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        }
        $newid = \restore_dbops::create_new_course('Copy', 'copy' . (int) $users, $this->course->category);
        $restore = new \restore_controller(
            $backupid,
            $newid,
            \backup::INTERACTIVE_NO,
            $users ? \backup::MODE_SAMESITE : \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $restore->execute_precheck();
        $restore->execute_plan();
        $restore->destroy();
        \format_atlas_generator::forget();
        return $newid;
    }

    /**
     * Rows by table.
     *
     * @param int $courseid Course.
     * @return int[]
     */
    private function rows(int $courseid): array {
        global $DB;
        $tables = [
            graph::TABLE, section_meta::TABLE, 'format_atlas_cm_meta', 'format_atlas_live_sessions', state::TABLE,
            'format_atlas_qa_threads', 'format_atlas_pulse_signals', audit_log::TABLE,
        ];
        return array_map(fn(string $table): int => $DB->count_records($table, ['courseid' => $courseid]), $tables);
    }

    /**
     * With people everything comes along and points to the new course.
     */
    public function test_with_users(): void {
        global $DB;
        $newid = $this->copy(true);
        $this->assertSame($this->rows((int) $this->course->id), $this->rows($newid));
        $this->assertNotContains(0, $this->rows($newid));
        $sections = array_keys(get_fast_modinfo($newid)->get_section_info_all());
        $ids = $DB->get_fieldset_select('course_sections', 'id', 'course = ?', [$newid]);
        [$edge] = array_values(graph::edges($newid));
        $this->assertContainsEquals($edge['source'], $ids);
        $this->assertContainsEquals($edge['target'], $ids);
        $this->assertCount(3, $sections);
        $meta = section_meta::get((int) $edge['target']);
        $this->assertSame(['Read & write', 'lab'], [$meta->outcomes, $meta->archetype_role]);
        $this->assertArrayHasKey((int) $meta->testout_cmid, get_fast_modinfo($newid)->cms);
        $files = get_file_storage()->get_area_files(
            \context_course::instance($newid)->id,
            'format_atlas',
            'cover',
            $edge['target'],
            'id',
            false
        );
        $this->assertCount(1, $files);
        $this->assertEquals(1, $DB->get_field('format_atlas_qa_threads', 'upvotes', ['courseid' => $newid]));
        // Entries of another course are shown as such and not as part of the own chain.
        $this->assertSame(0, $DB->count_records(audit_log::TABLE, ['courseid' => $newid, 'is_imported' => 0]));
        $this->assertSame('atlas', $DB->get_field('course', 'format', ['id' => $newid]));
    }

    /**
     * Without people only the teaching content is copied.
     */
    public function test_without_users(): void {
        global $DB;
        $newid = $this->copy(false);
        $this->assertSame([1, 1, 1, 1, 0, 0, 0, 0], array_map('min', $this->rows($newid), array_fill(0, 8, 1)));
        $this->assertSame('', (string) $DB->get_field('format_atlas_live_sessions', 'recordingurl', ['courseid' => $newid]));
    }
}
