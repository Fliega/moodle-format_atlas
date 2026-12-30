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
use stdClass;

/**
 * Messages about events of a course to addresses that an administrator has set.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class webhooks {
    /** @var string[] Kinds of receivers. */
    public const TYPES = ['generic', 'slack', 'teams'];

    /**
     * Receivers from the settings. Wrong lines are left out.
     *
     * @return array Lists of type and address.
     */
    public static function targets(): array {
        $targets = [];
        foreach (preg_split('/\R/', (string) get_config('format_atlas', 'webhooks')) as $line) {
            [$type, $url] = array_map('trim', explode('|', $line, 2)) + ['', ''];
            if (in_array($type, self::TYPES, true) && preg_match('~^https://~i', $url) && clean_param($url, PARAM_URL) !== '') {
                $targets[] = [$type, $url];
            }
        }
        return $targets;
    }

    /**
     * Plans a message for every receiver.
     *
     * @param stdClass $course Course.
     * @param string $event Event, for example question.asked.
     * @param array $data Details without personal data.
     * @param int $userid Learner. Name and ID number are added only if the administrator allows it.
     */
    public static function send(stdClass $course, string $event, array $data, int $userid = 0): void {
        $targets = self::targets();
        if (!$targets) {
            return;
        }
        $payload = [
            'event' => $event,
            'time' => time(),
            'course' => ['id' => (int) $course->id, 'name' => format_string($course->fullname, true, [
                'context' => \context_course::instance($course->id), 'escape' => false,
            ])],
            'data' => $data,
        ];
        foreach (array_keys($targets) as $index) {
            $task = new send_webhook();
            // Only the person's id is stored, so that nothing personal stays in the queue after an erasure.
            $task->set_custom_data(['target' => sha1(implode('|', $targets[$index])), 'payload' => $payload, 'userid' => $userid]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Name and ID number of a person, if the administrator allows to send them.
     *
     * @param int $userid Person.
     * @return array
     */
    public static function person(int $userid): array {
        if (!$userid || !get_config('format_atlas', 'webhookpersonal')) {
            return [];
        }
        $user = \core_user::get_user($userid);
        return $user && !$user->deleted ? ['learner' => ['name' => fullname($user), 'idnumber' => $user->idnumber]] : [];
    }

    /**
     * Body of a message.
     *
     * @param string $type Kind of receiver.
     * @param array $payload Message.
     * @return string JSON.
     */
    public static function body(string $type, array $payload): string {
        if ($type === 'generic') {
            return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $line = get_string('hook_' . str_replace('.', '_', $payload['event']), 'format_atlas', (object) ($payload['data'] + [
            'course' => $payload['course']['name'],
            'learner' => $payload['learner']['name'] ?? get_string('hook_somebody', 'format_atlas'),
        ]));
        $url = (new \moodle_url('/course/view.php', ['id' => $payload['course']['id']]))->out(false);
        if ($type === 'slack') {
            // Slack reads these three characters as markup.
            return json_encode(['text' => strtr($line, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;']) . "\n" . $url]);
        }
        return json_encode(['type' => 'message', 'attachments' => [[
            'contentType' => 'application/vnd.microsoft.card.adaptive',
            'content' => [
                '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json', 'type' => 'AdaptiveCard', 'version' => '1.4',
                'body' => [['type' => 'TextBlock', 'wrap' => true, 'text' => addcslashes($line, "\\*_[]()#\x60~")]],
                'actions' => [['type' => 'Action.OpenUrl', 'title' => get_string('hook_open', 'format_atlas'), 'url' => $url]],
            ],
        ]]]);
    }

    /**
     * Signature of a message.
     *
     * @param string $body Body.
     * @return string Empty without a secret.
     */
    public static function signature(string $body): string {
        $secret = (string) get_config('format_atlas', 'webhooksecret');
        return $secret === '' ? '' : 'sha256=' . hash_hmac('sha256', $body, $secret);
    }
}
