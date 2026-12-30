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
 * Check of a learner record by its code. Open to everybody who has the code.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\record;

// Open to people without an account, because employers and universities check records here. The code is the key.
require(__DIR__ . '/../../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing

if (!empty($CFG->forcelogin)) {
    require_login();
}
$code = optional_param('code', '', PARAM_ALPHANUM);
$PAGE->set_url(new moodle_url('/course/format/atlas/verify.php', $code === '' ? [] : ['code' => $code]));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('page_verify', 'format_atlas'));
$PAGE->set_heading(get_string('page_verify', 'format_atlas'));
// The address holds the code, so search engines must not keep it.
$CFG->additionalhtmlhead .= '<meta name="robots" content="noindex, nofollow">';
$data = ['code' => $code, 'asked' => $code !== ''];
$document = $code === '' ? null : record::find($code);
if ($document) {
    $data['record'] = record::export($document) + [
        'learner' => $document['learner'],
        'issuer' => $document['issuer']['name'],
        'date' => userdate(strtotime($document['issued']), get_string('strftimedate', 'core_langconfig')),
        'fingerprint' => $document['fingerprint'],
    ];
}
\format_atlas\local\page::show('verify', $data);
