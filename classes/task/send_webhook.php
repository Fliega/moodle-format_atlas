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

namespace format_atlas\task;

use format_atlas\local\webhooks;

/**
 * Sends one message to one receiver. Moodle repeats it later when it fails.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_webhook extends \core\task\adhoc_task {
    /** @var int Attempts before the message is dropped. */
    private const ATTEMPTS = 5;

    /**
     * Number of attempts.
     *
     * @return int
     */
    public function get_attempts_available(): int {
        return min(self::ATTEMPTS, parent::get_attempts_available());
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $data = json_decode(json_encode($this->get_custom_data()), true);
        foreach (webhooks::targets() as [$type, $url]) {
            if (sha1("$type|$url") !== $data['target']) {
                continue;
            }
            $body = webhooks::body($type, $data['payload'] + webhooks::person((int) $data['userid']));
            $headers = ['Content-Type: application/json'];
            $signature = $type === 'generic' ? webhooks::signature($body) : '';
            if ($signature !== '') {
                $headers[] = 'X-Atlas-Signature: ' . $signature;
            }
            // The curl class of Moodle refuses the addresses that the administrator has blocked.
            $curl = new \curl();
            $curl->setHeader($headers);
            $curl->post($url, $body, [
                'CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5, 'CURLOPT_FOLLOWLOCATION' => 0,
                // Without these two, the class accepts any certificate.
                'CURLOPT_SSL_VERIFYPEER' => 1, 'CURLOPT_SSL_VERIFYHOST' => 2,
            ]);
            $code = (int) ($curl->get_info()['http_code'] ?? 0);
            if ($curl->get_errno() || $code < 200 || $code >= 300) {
                // The address stays out of the log, since it often holds a key.
                throw new \moodle_exception('error_webhook', 'format_atlas', '', "$type, $code");
            }
            return;
        }
        mtrace('The receiver is not in the settings any more.');
    }
}
