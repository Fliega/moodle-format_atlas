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

/**
 * Learner record with a code that others can check.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\record;
use format_atlas\local\learner;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

[$format] = page::open('record', '');
$courseid = (int) $format->get_courseid();
$action = optional_param('do', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    if ($action === 'withdraw') {
        record::withdraw($courseid, (int) $USER->id, required_param('record', PARAM_INT));
        redirect($PAGE->url, get_string('record_withdrawn', 'format_atlas'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $document = record::issue($format, $USER);
    $name = clean_filename($document['shortname'] . '-' . gmdate('Y-m-d'));
    if ($action === 'pdf') {
        send_file(record::pdf($document), $name . '.pdf', 0, 0, true, true, 'application/pdf');
    }
    $json = json_encode(
        $document,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
    );
    send_file($json, $name . '.json', 0, 0, true, true, 'application/json');
}
$document = record::collect($format, learner::for_user($courseid, (int) $USER->id));
page::show('record', record::export($document) + ['issued' => record::issued($courseid, (int) $USER->id)]);
