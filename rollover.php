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
 * Moves a course to the next term.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\rollover;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');

require_login(required_param('id', PARAM_INT), false);

[$format, $context] = page::open('rollover', 'format/atlas:usepowertools');
$course = $format->get_course();
$canreset = has_capability('moodle/course:reset', $context) && has_capability('moodle/course:update', $context);
$brief = rollover::brief($format, (int) $USER->id);
if (optional_param('download', 0, PARAM_BOOL)) {
    $name = clean_filename($course->shortname . '-' . gmdate('Y-m-d') . '.md');
    send_file(rollover::markdown($format, $brief), $name, 0, 0, true, true, 'text/markdown');
}
$data = [
    'brief' => $brief,
    'hassections' => (bool) $brief['sections'],
    'hasquestions' => (bool) $brief['questions'],
    'canreset' => $canreset,
    'downloadurl' => (new moodle_url($PAGE->url, ['download' => 1]))->out(false),
];
$html = '';
if ($canreset) {
    $form = new \format_atlas\form\rollover_form($PAGE->url->out(false), [
        'id' => $course->id, 'start' => max((int) $course->startdate + YEARSECS, usergetmidnight(time())),
    ]);
    if ($values = $form->get_data()) {
        $errors = [];
        foreach (rollover::run($course, (int) $values->start, !empty($values->clear), (int) $USER->id) as $row) {
            if ($row['error']) {
                $errors[] = $row['component'] . ': ' . $row['item'] . ' (' . (is_string($row['error']) ? $row['error'] : '-') . ')';
            }
        }
        if (!$errors) {
            $url = new moodle_url('/course/view.php', ['id' => $course->id]);
            redirect($url, get_string('rollover_done', 'format_atlas'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $data['errors'] = $errors;
        $data['haserrors'] = true;
    }
    $html = $form->render();
}
page::show('rollover', $data, $html);
