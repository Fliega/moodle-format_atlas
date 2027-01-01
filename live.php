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
 * Screen for the room during a live session of a section.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\live;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');

require_login(required_param('id', PARAM_INT), false);

$sectionid = required_param('section', PARAM_INT);
[$format, $context] = page::open('live', 'format/atlas:resolveqa', ['section' => $sectionid]);
$course = $format->get_course();
$section = get_fast_modinfo($course)->get_section_info_by_id($sectionid);
if (!$section || !$section->uservisible) {
    throw new moodle_exception('error_nosection', 'format_atlas');
}
$html = '';
if (has_capability('moodle/course:update', $context)) {
    $form = new \format_atlas\form\live_form($PAGE->url->out(false), ['id' => $course->id, 'section' => $sectionid]);
    $row = live::get((int) $course->id, $sectionid);
    if ($row) {
        $form->set_data(array_intersect_key((array) $row, array_flip(['timestart', 'timeend', 'joinurl', 'recordingurl'])));
    }
    if ($data = $form->get_data()) {
        live::save((int) $course->id, $sectionid, [
            'timestart' => (int) $data->timestart, 'timeend' => (int) $data->timeend, 'joinurl' => $data->joinurl,
            'recordingurl' => $data->recordingurl,
        ]);
        redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $html = $form->render();
}
$PAGE->requires->js_call_amd('format_atlas/live', 'initScreen', [(int) $course->id, $sectionid]);
page::show('live', [
    'name' => $format->get_plain_section_name($section),
    'sectionid' => $sectionid,
    'screen' => live::screen($course, $sectionid, (int) $USER->id),
    'backurl' => (new moodle_url('/course/section.php', ['id' => $sectionid]))->out(false),
], $html);
