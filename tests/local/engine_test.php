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

use format_atlas\local\engine\bkt_mastery;
use format_atlas\local\engine\fsrs_scheduler;
use format_atlas\local\engine\self_healer;
use format_atlas\local\engine\whatif_simulator;

#[\PHPUnit\Framework\Attributes\CoversClass(bkt_mastery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(fsrs_scheduler::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(self_healer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(whatif_simulator::class)]
/**
 * Tests of the models.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\engine\bkt_mastery
 * @covers \format_atlas\local\engine\fsrs_scheduler
 * @covers \format_atlas\local\engine\self_healer
 * @covers \format_atlas\local\engine\whatif_simulator
 */
final class engine_test extends \advanced_testcase {
    /**
     * The values are worked out by hand from the published formula.
     */
    public function test_mastery_follows_the_formula(): void {
        // Right: 0.2*0.9/(0.2*0.9+0.8*0.2) = 0.52941, then 0.52941+0.47059*0.15 = 0.6.
        $this->assertEqualsWithDelta(0.6, bkt_mastery::update(0.2, 1), 0.0001);
        // Wrong: 0.2*0.1/(0.2*0.1+0.8*0.8) = 0.030303, then +0.969697*0.15 = 0.175758.
        $this->assertEqualsWithDelta(0.175758, bkt_mastery::update(0.2, 0), 0.0001);
        $this->assertEqualsWithDelta((0.6 + 0.175758) / 2, bkt_mastery::update(0.2, 0.5), 0.0001);
    }

    /**
     * Rows of answers.
     */
    public function test_mastery_of_a_row(): void {
        $this->assertNull(bkt_mastery::trace([]));
        $this->assertLessThan(bkt_mastery::MASTERED, bkt_mastery::trace([1]));
        $this->assertGreaterThanOrEqual(bkt_mastery::MASTERED, bkt_mastery::trace([1, 1, 1]));
        $this->assertLessThan(bkt_mastery::trace([0, 1, 1]), bkt_mastery::trace([1, 1, 0]));
        $this->assertLessThanOrEqual(1, bkt_mastery::trace(array_fill(0, 200, 1)));
        $this->assertSame(bkt_mastery::trace([1]), bkt_mastery::trace([7]));
    }

    /**
     * The stability is the time in days until the chance to remember is 90 percent.
     */
    public function test_intervals(): void {
        $this->assertEqualsWithDelta(1, fsrs_scheduler::retrievability(0, 5), 0.0001);
        $this->assertEqualsWithDelta(0.9, fsrs_scheduler::retrievability(5, 5), 0.0001);
        $this->assertEqualsWithDelta(5, fsrs_scheduler::interval(5), 0.0001);
        $this->assertEquals(fsrs_scheduler::LONGEST, fsrs_scheduler::interval(5000));
        $this->assertSame(0.0, fsrs_scheduler::retrievability(3, 0));
    }

    /**
     * Better answers come back later, forgotten ones earlier.
     */
    public function test_reviews(): void {
        [$stability, $difficulty] = fsrs_scheduler::first(fsrs_scheduler::GOOD);
        $this->assertEqualsWithDelta(3.173, $stability, 0.0001);
        $next = [];
        foreach ([1, 2, 3, 4] as $rating) {
            [$next[$rating], $changed[$rating]] = fsrs_scheduler::review($stability, $difficulty, 3, $rating);
        }
        $this->assertLessThan($stability, $next[1]);
        $this->assertGreaterThan($stability, $next[2]);
        $this->assertGreaterThan($next[2], $next[3]);
        $this->assertGreaterThan($next[3], $next[4]);
        $this->assertGreaterThan($changed[4], $changed[1]);
        foreach (range(1, 60) as $round) {
            [$stability, $difficulty] = fsrs_scheduler::review($stability, $difficulty, 30 * $round, 1 + $round % 4);
            $this->assertTrue($stability >= 0.01 && $stability <= 36500 && $difficulty >= 1 && $difficulty <= 10);
        }
    }

    /**
     * Where a dense section is split.
     */
    public function test_middle(): void {
        $this->assertSame(1, self_healer::middle([30, 30]));
        $this->assertSame(1, self_healer::middle([60, 10, 10, 10]));
        $this->assertSame(3, self_healer::middle([10, 10, 10, 30]));
        $this->assertSame(1, self_healer::middle([5]));
    }

    /**
     * Splitting moves the second half and keeps the order of the rules.
     */
    public function test_split(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(3);
        $generator->create_rule(['course' => $course->id, 'source' => 1, 'target' => 2]);
        $generator->create_rule(['course' => $course->id, 'source' => 2, 'target' => 3]);
        $second = $generator->section($course, 2);
        $newid = self_healer::split($course, $second);
        $modinfo = get_fast_modinfo($course);
        $this->assertSame(3, (int) $modinfo->get_section_info_by_id($newid)->section);
        $this->assertCount(1, $modinfo->sections[2]);
        $this->assertCount(1, $modinfo->sections[3]);
        $last = $generator->section($course, 4);
        $rules = array_map(fn(array $edge): string => $edge['source'] . '-' . $edge['target'], graph::edges((int) $course->id));
        $this->assertContains("$newid-$last", $rules);
        $this->assertContains($generator->section($course, 1) . "-$newid", $rules);

        $this->expectException(\moodle_exception::class);
        self_healer::split($course, $second);
    }

    /**
     * Finishing date for a given effort.
     */
    public function test_finish(): void {
        $now = 1800000000;
        $this->assertSame($now + WEEKSECS, whatif_simulator::finish(120, 120, $now));
        $this->assertSame($now + 2 * WEEKSECS, whatif_simulator::finish(240, 120, $now));
    }
}
