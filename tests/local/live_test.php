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

use format_atlas\task\send_webhook;

#[\PHPUnit\Framework\Attributes\CoversClass(live::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(webhooks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(send_webhook::class)]
/**
 * Tests of live sessions and of messages to other systems.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\live
 * @covers \format_atlas\local\webhooks
 * @covers \format_atlas\task\send_webhook
 */
final class live_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;

    /** @var int Section. */
    private int $section;

    /** @var int Learner. */
    private int $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('format_atlas');
        $this->course = $generator->create_atlas_course(1);
        $this->section = $generator->section($this->course, 1);
        $this->student = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
    }

    /**
     * Stores a session and shows it to the learner.
     *
     * @param array $values Values.
     * @return array|null
     */
    private function session(array $values): ?array {
        live::save((int) $this->course->id, $this->section, $values + [
            'joinurl' => 'https://example.org/room', 'recordingurl' => '',
        ]);
        return live::export((int) $this->course->id, $this->section, $this->student);
    }

    /**
     * The link to the room appears a quarter of an hour before, the recording after the end.
     */
    public function test_times(): void {
        $now = time();
        $this->assertSame('', $this->session(['timestart' => $now + HOURSECS, 'timeend' => $now + 2 * HOURSECS])['joinurl']);
        $soon = $this->session(['timestart' => $now + 10 * MINSECS, 'timeend' => $now + 2 * HOURSECS]);
        $this->assertSame(['https://example.org/room', false], [$soon['joinurl'], $soon['isnow']]);
        $this->assertTrue($this->session(['timestart' => $now - 60, 'timeend' => $now + 60])['isnow']);
        $this->assertNull($this->session(['timestart' => $now - 120, 'timeend' => $now - 60]));
        $over = $this->session([
            'timestart' => $now - 120, 'timeend' => $now - 60, 'recordingurl' => 'https://example.org/film',
        ]);
        $this->assertSame(['', 'https://example.org/film'], [$over['joinurl'], $over['recordingurl']]);
        $bad = $this->session(['timestart' => $now, 'timeend' => $now + 60, 'joinurl' => 'javascript:alert(1)']);
        $this->assertSame('', $bad['joinurl']);
    }

    /**
     * The timer has limits.
     */
    public function test_timer(): void {
        live::set_timer((int) $this->course->id, $this->section, 9999, 'Read <b>this</b>');
        $timer = live::timer(live::get((int) $this->course->id, $this->section));
        $this->assertEqualsWithDelta(live::MAX_TIMER * MINSECS, $timer['left'], 2);
        $this->assertStringNotContainsString('<b>', $timer['timerlabel']);
        live::set_timer((int) $this->course->id, $this->section, 0, '');
        $this->assertFalse(live::timer(live::get((int) $this->course->id, $this->section))['hastimer']);
    }

    /**
     * Only complete lines with a known type and https are used.
     */
    public function test_targets(): void {
        set_config('webhooks', "generic|https://example.org/a\nslack | https://example.org/b \nteams|http://example.org/c\n"
            . "other|https://example.org/d\nhttps://example.org/e\n\n", 'format_atlas');
        $this->assertSame([['generic', 'https://example.org/a'], ['slack', 'https://example.org/b']], webhooks::targets());
    }

    /**
     * Messages name nobody unless the administrator wants it, and the queue holds no name.
     */
    public function test_messages(): void {
        global $DB;
        webhooks::send($this->course, 'section.completed', ['section' => 'A'], $this->student);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\\' . send_webhook::class]));
        set_config('webhooks', "generic|https://example.org/a\nslack|https://example.org/b", 'format_atlas');
        webhooks::send($this->course, 'section.completed', ['section' => 'A < B'], $this->student);
        $tasks = \core\task\manager::get_adhoc_tasks(send_webhook::class);
        $this->assertCount(2, $tasks);
        $user = \core_user::get_user($this->student);
        $this->assertStringNotContainsString(
            $user->lastname,
            json_encode(array_map(fn($task) => $task->get_custom_data(), $tasks))
        );
        $this->assertSame([], webhooks::person($this->student));
        set_config('webhookpersonal', 1, 'format_atlas');
        $this->assertSame(fullname($user), webhooks::person($this->student)['learner']['name']);
        $payload = json_decode(json_encode(reset($tasks)->get_custom_data()->payload), true);
        $this->assertSame('A < B', json_decode(webhooks::body('generic', $payload), true)['data']['section']);
        $this->assertStringContainsString('A &lt; B', json_decode(webhooks::body('slack', $payload), true)['text']);
        $this->assertSame('message', json_decode(webhooks::body('teams', $payload), true)['type']);
        $this->assertSame('', webhooks::signature('x'));
        set_config('webhooksecret', 'test', 'format_atlas');
        $this->assertSame('sha256=' . hash_hmac('sha256', 'x', 'test'), webhooks::signature('x'));
    }
}
