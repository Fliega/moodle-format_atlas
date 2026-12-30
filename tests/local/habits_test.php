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

#[\PHPUnit\Framework\Attributes\CoversClass(habits::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(teams::class)]
/**
 * Tests of study days, study time and teams.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\habits
 * @covers \format_atlas\local\state
 * @covers \format_atlas\local\teams
 */
final class habits_test extends \advanced_testcase {
    /**
     * Study days with and without a gap.
     *
     * @return array
     */
    public static function days(): array {
        return [
            'first day' => [0, 0, 0, 20270301, 1, 0],
            'same day' => [20270301, 4, 1, 20270301, 4, 1],
            'next day' => [20270301, 4, 0, 20270302, 5, 0],
            'over the end of a month' => [20270228, 4, 0, 20270301, 5, 0],
            'over the end of a year' => [20261231, 4, 0, 20270101, 5, 0],
            'one day missed, one shield' => [20270301, 4, 1, 20270303, 5, 0],
            'one day missed, no shield' => [20270301, 4, 0, 20270303, 1, 0],
            'three days missed, two shields' => [20270301, 4, 2, 20270305, 1, 2],
            'clock turned back' => [20270302, 4, 1, 20270301, 4, 1],
        ];
    }

    /**
     * Rows of study days.
     *
     * @dataProvider days
     * @param int $last Last study day.
     * @param int $days Length so far.
     * @param int $shields Shields so far.
     * @param int $today Today.
     * @param int $newdays Expected length.
     * @param int $newshields Expected shields.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('days')]
    public function test_streak(int $last, int $days, int $shields, int $today, int $newdays, int $newshields): void {
        $state = (object) [
            'streak_lastday' => $last, 'streak_days' => $days, 'streak_shields' => $shields, 'streak_longest' => 9,
        ];
        $next = habits::next($state, $today) + (array) $state;
        $this->assertSame([$newdays, $newshields, 9], [$next['streak_days'], $next['streak_shields'], $next['streak_longest']]);
    }

    /**
     * Study time grows only with regular signs of life.
     */
    public function test_beats(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(1);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $section = $generator->section($course, 1);
        $beat = function (int $ago) use ($course, $student, $section, $DB): int {
            $DB->set_field(state::TABLE, 'last_beat', time() - $ago, ['userid' => $student->id]);
            state::reset();
            return (int) habits::beat($course, (int) $student->id, $section)->verified_seat_secs;
        };
        $this->assertEquals(0, habits::beat($course, (int) $student->id, $section)->verified_seat_secs);
        $this->assertEqualsWithDelta(60, $beat(60), 1);
        // Two requests at the same moment count once, a long break not at all.
        $this->assertEqualsWithDelta(60, $beat(0), 1);
        $this->assertEqualsWithDelta(60, $beat(3600), 1);
        $this->assertEqualsWithDelta(150, $beat(170), 1);
        $beat(90);
        $beat(90);
        $this->assertSame(1, habits::export($course, (int) $student->id)['streak']);
        // Nothing is counted when the course has switched it off.
        course_get_format($course)->update_course_format_options(['showhabits' => 0]);
        $this->assertNull(habits::export($course, (int) $student->id));
        $this->assertEqualsWithDelta(330, $beat(60), 2);
    }

    /**
     * A name without letters or with markup does no harm in a list of teams.
     */
    public function test_teams(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $course = $generator->create_atlas_course(1, ['showteams' => 1]);
        $student = null;
        foreach (['A & B', '<b>Red</b>'] as $name) {
            $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => $name]);
            for ($i = 0; $i < people::MINIMUM; $i++) {
                $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
                groups_add_member($group->id, $student->id);
            }
        }
        $teams = json_encode(teams::export($course, (int) $student->id), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('A & B', $teams);
        $this->assertStringNotContainsString('&amp;amp;', $teams);
    }
}
