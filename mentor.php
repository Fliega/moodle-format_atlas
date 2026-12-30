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
 * Progress of learners for the people who look after them.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\mentor;

require(__DIR__ . '/../../../config.php');

require_login(null, false);
$userid = optional_param('userid', 0, PARAM_INT);
if ($userid && !mentor::can_view($userid)) {
    throw new required_capability_exception(context_system::instance(), mentor::CAPABILITY, 'nopermissions', '');
}
$title = get_string('mentorportal', 'format_atlas');
$PAGE->set_url(new moodle_url('/course/format/atlas/mentor.php', $userid ? ['userid' => $userid] : []));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->add_body_class('limitedwidth');
\format_atlas\local\page::show(
    'mentor',
    (new \format_atlas\output\mentor((int) $USER->id, $userid))->export_for_template($PAGE->get_renderer('core'))
);
