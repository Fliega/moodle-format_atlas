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
 * Progress and risk of the learners of a course.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\nudge;
use format_atlas\local\page;
use format_atlas\local\people;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

$groupid = max(0, optional_param('group', 0, PARAM_INT));
[$format, $context] = page::open('insights', 'format/atlas:viewanalytics', $groupid ? ['group' => $groupid] : []);
$course = $format->get_course();
$cansend = has_capability('moodle/course:bulkmessaging', $context) && !empty($CFG->messaging);
if (optional_param('do', '', PARAM_ALPHA) === 'nudge') {
    require_sesskey();
    require_capability('moodle/course:bulkmessaging', $context);
    $people = optional_param_array('people', [], PARAM_INT);
    if (!$people) {
        redirect($PAGE->url, get_string('nudge_nobody', 'format_atlas'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $sent = nudge::send($course, (int) $USER->id, $people, required_param('text', PARAM_RAW));
    $a = (object) ['sent' => $sent, 'left' => count(array_unique($people)) - $sent, 'days' => nudge::PAUSE];
    redirect($PAGE->url, get_string('nudge_sent', 'format_atlas', $a), null, \core\output\notification::NOTIFY_SUCCESS);
}
$page = max(0, optional_param('page', 0, PARAM_INT));
$PAGE->requires->js_call_amd('format_atlas/insights', 'init');
page::show(
    'insights',
    (new \format_atlas\output\insights($format, $groupid, $page, $cansend))->export_for_template($PAGE->get_renderer('core'))
);
