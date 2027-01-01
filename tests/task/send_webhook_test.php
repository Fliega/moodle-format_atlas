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

#[\PHPUnit\Framework\Attributes\CoversClass(send_webhook::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(webhooks::class)]
/**
 * Messages to a receiver on this computer whose certificate nobody vouches for.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\task\send_webhook
 * @covers \format_atlas\local\webhooks
 */
final class send_webhook_test extends \advanced_testcase {
    /** @var resource|null The receiver. */
    private $process = null;

    /** @var array Its input and output. */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filelib.php');
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        global $CFG;
        @unlink("$CFG->dataroot/moodleorgca.crt");
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Starts a receiver with a certificate that it has signed itself.
     *
     * @return string Host and port.
     */
    private function start(): string {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($this->certificate(), $certificate . $private);
        $command = [PHP_BINARY, __DIR__ . '/../fixtures/stub_server.php', $this->certificate(), 'ok'];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return '127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * File with the certificate of the receiver.
     *
     * @return string
     */
    private function certificate(): string {
        return make_temp_directory('format_atlas') . '/receiver.pem';
    }

    /**
     * Names and questions of learners go only to a receiver with a certificate that the server trusts.
     */
    public function test_certificate(): void {
        global $CFG;
        $url = 'https://' . $this->start() . '/very-secret-key';
        set_config('webhooks', "generic|$url", 'format_atlas');
        webhooks::send(get_course(SITEID), 'question.asked', ['question' => 'Why is p<0.05?']);
        [$task] = array_values(\core\task\manager::get_adhoc_tasks(send_webhook::class));
        try {
            $task->execute();
            $this->fail('The certificate was not checked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_webhook', $e->errorcode);
            $this->assertStringNotContainsString('very-secret-key', $e->getMessage() . $e->debuginfo);
        }
        // Moodle looks for more authorities in this file.
        copy($this->certificate(), "$CFG->dataroot/moodleorgca.crt");
        $task->execute();
    }

    /**
     * A receiver that was taken out of the settings gets nothing any more.
     */
    public function test_receiver_removed(): void {
        set_config('webhooks', 'generic|https://127.0.0.1:1/x', 'format_atlas');
        webhooks::send(get_course(SITEID), 'question.asked', ['question' => 'Why?']);
        [$task] = array_values(\core\task\manager::get_adhoc_tasks(send_webhook::class));
        set_config('webhooks', '', 'format_atlas');
        $this->expectOutputRegex('/not in the settings any more/');
        $task->execute();
    }
}
