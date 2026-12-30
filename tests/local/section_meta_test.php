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

#[\PHPUnit\Framework\Attributes\CoversClass(section_meta::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_map::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(credits::class)]
/**
 * Tests of the teaching details of sections.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\section_meta
 * @covers \format_atlas\local\course_map
 * @covers \format_atlas\local\text
 * @covers \format_atlas\local\credits
 */
final class section_meta_test extends \advanced_testcase {
    /**
     * Wrong values are refused or brought into range.
     */
    public function test_clean(): void {
        $clean = section_meta::clean([
            'archetype_role' => 'hacker', 'estimated_minutes' => '99999999', 'cognitive_load' => -5, 'credit_value' => 'abc',
            'credit_framework' => 'xyz', 'testout_mingrade' => 140, 'signoff_required' => 'yes',
            'outcomes' => "Read <script>alert(1)</script>\nWrite", 'cover' => ['file' => '../../config.php'],
            'labs' => ['Lab', 'Lab', ['x'], ''], 'skills' => [['label' => 'Read', 'framework' => 'nope'], 'x', ['code' => 'A']],
            'unknown' => 1,
        ]);
        $this->assertSame('', $clean['archetype_role']);
        $this->assertSame(10000, $clean['estimated_minutes']);
        $this->assertSame(0, $clean['cognitive_load']);
        $this->assertNull($clean['credit_value']);
        $this->assertSame('', $clean['credit_framework']);
        $this->assertEquals(100, $clean['testout_mingrade']);
        $this->assertSame(1, $clean['signoff_required']);
        $this->assertStringNotContainsString('<', $clean['outcomes']);
        $this->assertStringNotContainsString('/', json_decode($clean['cover_media_json'], true)['file']);
        $this->assertSame(['Lab'], json_decode($clean['lab_badge_json'], true));
        $this->assertSame([['framework' => 'own', 'code' => '', 'label' => 'Read']], json_decode($clean['skills_json'], true));
        $this->assertArrayNotHasKey('unknown', $clean);
    }

    /**
     * The map of the course is renewed when details change.
     */
    public function test_map(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(2);
        $first = $generator->section($course, 1);
        $map = course_map::get((int) $course->id);
        $this->assertCount(2, $map['sections'][$first]['cmids']);
        $this->assertGreaterThan(0, $map['sections'][$first]['minutes']);
        $generator->create_section_detail(['course' => $course->id, 'section' => 1, 'estimated_minutes' => 77]);
        $this->assertSame(77, course_map::get((int) $course->id)['sections'][$first]['minutes']);
    }

    /**
     * Nothing stays behind when a section, an activity or the course is deleted.
     */
    public function test_deletion(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(3);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([1, 2, 3] as $number) {
            $generator->create_section_detail(['course' => $course->id, 'section' => $number, 'outcomes' => 'Read']);
            $generator->create_question([
                'course' => $course->id, 'section' => $number, 'userid' => $student->id, 'title' => 'Why?',
            ]);
        }
        $generator->create_rule(['course' => $course->id, 'source' => 1, 'target' => 2]);
        $generator->create_rule(['course' => $course->id, 'source' => 2, 'target' => 3]);
        course_delete_section($course, 2, true);
        $this->assertSame(0, $DB->count_records(graph::TABLE, ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records('format_atlas_qa_threads', ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records(section_meta::TABLE, ['courseid' => $course->id]));
        delete_course($course, false);
        foreach (array_merge(cleanup::COURSE_TABLES, ['format_atlas_qa_threads', 'format_atlas_study_pods']) as $table) {
            $this->assertSame(0, $DB->count_records($table, ['courseid' => $course->id]), $table);
        }
    }

    /**
     * Texts and links.
     */
    public function test_text(): void {
        $this->assertSame('p<0.05 & A', text::plain("  p<0.05 &  A ", 50));
        $this->assertSame('', text::url('javascript:alert(1)'));
        $this->assertSame('', text::url('ftp://example.org/x'));
        $this->assertSame('https://example.org/x?a=1&b=2', text::url(' https://example.org/x?a=1&b=2 '));
        $this->assertSame(3, \core_text::strlen(text::plain('äöüß', 3)));
    }

    /**
     * A copied section keeps its details but is not sent by the master course.
     */
    public function test_duplicate(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(1);
        $generator->create_section_detail([
            'course' => $course->id, 'section' => 1, 'outcomes' => 'Read', 'is_blueprint_locked' => 1, 'archetype_role' => 'lab',
        ]);
        $format = \core_courseformat\base::instance($course);
        $copy = $format->duplicate_section(get_fast_modinfo($course)->get_section_info(1));
        $meta = section_meta::get((int) $copy->id);
        $this->assertSame(['Read', 'lab', 0], [$meta->outcomes, $meta->archetype_role, (int) $meta->is_blueprint_locked]);
    }
}
