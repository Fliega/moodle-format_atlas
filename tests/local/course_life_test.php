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

use format_atlas\local\engine\self_healer;
use format_atlas\local\magic\outline_parser;

#[\PHPUnit\Framework\Attributes\CoversClass(\format_atlas::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_map::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(graph::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(self_healer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(teams::class)]
/**
 * What happens to a course while it runs: subsections, hidden parts, other formats, many sections, people who come late.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas
 * @covers \format_atlas\local\course_map
 * @covers \format_atlas\local\graph
 * @covers \format_atlas\local\engine\self_healer
 * @covers \format_atlas\local\teams
 */
final class course_life_test extends \advanced_testcase {
    /** @var \format_atlas_generator Test data. */
    private $generator;

    /** @var \stdClass Course. */
    private $course;

    /** @var \stdClass Learner. */
    private $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $this->generator->create_atlas_course(3, ['showteams' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Adds a subsection with pages.
     *
     * @param int $number Section around it.
     * @param string[] $pages Names of the pages.
     * @return \cm_info The subsection.
     */
    private function add_subsection(int $number, array $pages): \cm_info {
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $module = $this->getDataGenerator()->create_module('subsection', [
            'course' => $this->course->id, 'section' => $number, 'name' => 'Extra',
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($module->cmid);
        $inner = get_fast_modinfo($this->course)->get_section_info_by_id($cm->customdata['sectionid']);
        foreach ($pages as $name) {
            $this->getDataGenerator()->create_module('page', [
                'course' => $this->course->id, 'section' => $inner->section, 'name' => $name, 'content' => 'word',
                'completion' => COMPLETION_TRACKING_MANUAL,
            ]);
        }
        \format_atlas_generator::forget();
        return get_fast_modinfo($this->course)->get_cm($module->cmid);
    }

    /**
     * Course as the learner sees it in a new request.
     *
     * @return \course_modinfo
     */
    private function seen(): \course_modinfo {
        \format_atlas_generator::forget();
        return get_fast_modinfo((int) $this->course->id, $this->student->id);
    }

    /**
     * Course module of a page.
     *
     * @param string $name Name.
     * @return int
     */
    private function cmid(string $name): int {
        foreach (get_fast_modinfo($this->course)->get_instances_of('page') as $cm) {
            if ($cm->name === $name) {
                return (int) $cm->id;
            }
        }
        throw new \coding_exception("No page {$name}");
    }

    /**
     * What lies in a subsection is closed and counted together with the section around it.
     */
    public function test_subsection_of_a_closed_section(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->add_subsection(2, ['Inner 1', 'Inner 2']);
        $inner = $this->cmid('Inner 1');
        $this->assertFalse($this->seen()->get_cm($inner)->uservisible);
        $this->setUser($this->student);
        $this->assertFalse($this->seen()->get_cm($inner)->get_section_info()->uservisible);
        $this->setAdminUser();
        $this->generator->finish_section($this->course, 1, $this->student);
        // Moodle 4.5 looks at the section around a subsection with the eyes of the person who is logged in.
        $this->setUser($this->student);
        $this->assertTrue($this->seen()->get_cm($inner)->uservisible);
        $section = $this->generator->section($this->course, 2);
        $learner = learner::for_user((int) $this->course->id, (int) $this->student->id);
        $this->assertSame(4, $learner->section_progress($section)['total']);
    }

    /**
     * A split keeps a subsection whole: it moves with everything in it or stays.
     */
    public function test_split_keeps_subsections(): void {
        $subsection = $this->add_subsection(1, ['Inner 1', 'Inner 2', 'Inner 3']);
        foreach (['Inner 1', 'Inner 2', 'Inner 3'] as $name) {
            section_meta::save_cm((int) $this->course->id, $this->cmid($name), ['estimated_minutes' => 30]);
        }
        $first = $this->generator->section($this->course, 1);
        $new = self_healer::split($this->course, $first);
        $modinfo = $this->seen();
        foreach (['Inner 1', 'Inner 2', 'Inner 3'] as $name) {
            $section = (int) $modinfo->get_cm($this->cmid($name))->section;
            $this->assertSame((int) $subsection->customdata['sectionid'], $section, $name);
        }
        $sections = course_map::get((int) $this->course->id)['sections'];
        $this->assertSame([2, 3], [count($sections[$first]['cmids']), count($sections[$new]['cmids'])]);
        $this->assertSame($new, (int) $modinfo->get_cm($subsection->id)->section);
    }

    /**
     * A section that holds nothing but one subsection has no second half.
     */
    public function test_split_of_a_single_subsection(): void {
        foreach (['Reading 1', 'Practice 1'] as $name) {
            core_actions::delete((int) $this->course->id, $this->cmid($name));
        }
        $this->add_subsection(1, ['Inner 1', 'Inner 2']);
        $this->expectExceptionMessage(get_string('error_split', 'format_atlas'));
        self_healer::split($this->course, $this->generator->section($this->course, 1));
    }

    /**
     * A section that a teacher hides blocks nobody, whatever the rule asks for.
     */
    public function test_hidden_source_of_every_rule(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'section' => 1]);
        $this->generator->create_rule([
            'course' => $this->course->id, 'source' => 1, 'target' => 2, 'type' => graph::MASTERY, 'min' => 80,
        ]);
        $this->generator->create_rule([
            'course' => $this->course->id, 'source' => 1, 'target' => 3, 'type' => graph::DIAGNOSTIC, 'cmid' => $assign->cmid,
        ]);
        $open = fn(int $number): bool => (bool) $this->seen()->get_section_info($number)->available;
        $this->assertSame([false, false], [$open(2), $open(3)]);
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        \core_courseformat\formatactions::section($this->course)->update($section, ['visible' => 0]);
        $this->assertSame([true, true], [$open(2), $open(3)]);
    }

    /**
     * When the activity of a rule is deleted, the section stays closed, and the readiness check names it.
     */
    public function test_deleted_test_of_a_rule(): void {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'section' => 1]);
        $this->generator->create_rule([
            'course' => $this->course->id, 'source' => 1, 'target' => 2, 'type' => graph::DIAGNOSTIC, 'cmid' => $assign->cmid,
        ]);
        core_actions::delete((int) $this->course->id, (int) $assign->cmid);
        $this->assertFalse((bool) $this->seen()->get_section_info(2)->available);
        $checks = array_column(
            governance\preflight::run(\core_courseformat\base::instance($this->course->id))['checks'],
            null,
            'key'
        );
        $name = course_get_format($this->course)->get_plain_section_name($this->seen()->get_section_info(2));
        $this->assertSame(['bad', [$name]], [$checks['rules']['state'], $checks['rules']['places']]);
    }

    /**
     * Groups that only serve for messages are no teams.
     */
    public function test_groups_for_messages_only(): void {
        $ids = [];
        foreach ([['Lab A', true], ['Chat B', false]] as [$name, $participation]) {
            $group = $this->getDataGenerator()->create_group([
                'courseid' => $this->course->id, 'name' => $name, 'participation' => $participation,
            ]);
            for ($i = 0; $i < people::MINIMUM; $i++) {
                $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
                groups_add_member($group->id, $student->id);
            }
            $ids[$name] = (int) $student->id;
        }
        foreach ($ids as $userid) {
            $this->assertSame(['Lab A'], array_column(teams::export($this->course, $userid), 'name'));
        }
    }

    /**
     * Somebody who leaves for another format and comes back finds everything again, and progress is never touched.
     */
    public function test_another_format_and_back(): void {
        global $DB;
        $courseid = (int) $this->course->id;
        $section = $this->generator->section($this->course, 1);
        $this->generator->create_section_detail(['course' => $courseid, 'section' => 1, 'outcomes' => 'Keep p<0.05']);
        $this->generator->create_rule(['course' => $courseid, 'source' => 1, 'target' => 2]);
        $this->generator->finish_section($this->course, 1, $this->student);
        $this->generator->create_question([
            'course' => $courseid, 'section' => 1, 'userid' => $this->student->id, 'title' => 'Why?',
        ]);
        foreach (['topics', 'weeks', 'atlas'] as $format) {
            update_course((object) ['id' => $courseid, 'format' => $format]);
            $this->assertSame($format, course_get_format($courseid)->get_format());
            $this->assertTrue((bool) $this->seen()->get_section_info(2)->available);
        }
        $this->assertSame('Keep p<0.05', section_meta::get($section)->outcomes);
        $this->assertCount(1, graph::edges($courseid));
        $this->assertSame(1, $DB->count_records('format_atlas_qa_threads', ['courseid' => $courseid]));
        $this->assertSame(2, $DB->count_records('course_modules_completion', ['userid' => $this->student->id]));
    }

    /**
     * Rules of a course that uses another format now close nothing there.
     */
    public function test_rules_rest_in_another_format(): void {
        $this->generator->create_rule(['course' => $this->course->id, 'source' => 1, 'target' => 2]);
        $this->assertFalse((bool) $this->seen()->get_section_info(2)->available);
        update_course((object) ['id' => $this->course->id, 'format' => 'topics']);
        $this->assertTrue((bool) $this->seen()->get_section_info(2)->available);
    }

    /**
     * A course page with 60 sections costs hardly more questions to the database than one with 20.
     */
    public function test_many_sections(): void {
        global $COURSE, $DB, $PAGE;
        $count = function (int $sections) use ($DB, $PAGE, &$COURSE): int {
            $course = $this->generator->create_atlas_course($sections);
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            foreach (range(1, $sections - 1) as $number) {
                $this->generator->create_rule(['course' => $course->id, 'source' => $number, 'target' => $number + 1]);
            }
            $this->setUser($student);
            // The first visitor after a change pays for the map of the course, the others do not.
            course_map::get((int) $course->id);
            \format_atlas_generator::forget();
            $COURSE = get_course($course->id);
            $PAGE->set_url('/course/view.php', ['id' => $course->id]);
            $before = $DB->perf_get_queries();
            $data = (new \format_atlas\output\cards(
                \core_courseformat\base::instance($course),
                learner::for_user((int) $course->id, (int) $student->id),
                $PAGE->get_renderer('core')
            ))->all(3);
            $this->assertCount($sections, $data);
            $this->assertSame(['open', 'locked'], [$data[0]['state'], $data[$sections - 1]['state']]);
            $this->setAdminUser();
            return $DB->perf_get_queries() - $before;
        };
        $small = $count(20);
        $this->assertLessThan($small + 25, $count(60));
    }

    /**
     * The address of a link survives when an outline is written out, as the help by AI does.
     */
    public function test_outline_keeps_links(): void {
        $outline = "# Statistics - 90 min\n- Video of the lecture https://example.org/v?a=1&b=2 - 12 min\n- https://example.org/x";
        $sections = outline_parser::parse($outline);
        $this->assertSame($sections, outline_parser::parse(outline_parser::write($sections)));
    }
}
