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
 * Check of a course before it opens.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\governance\preflight;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

[$format, $context] = page::open('preflight', 'format/atlas:usepowertools');
$course = $format->get_course();
$canshow = has_capability('moodle/course:visibility', $context) && has_capability('moodle/course:viewhiddencourses', $context);
if (optional_param('do', '', PARAM_ALPHA) === 'show') {
    require_sesskey();
    require_capability('moodle/course:visibility', $context);
    require_once($CFG->dirroot . '/course/lib.php');
    course_change_visibility($course->id, true);
    redirect($PAGE->url, get_string('preflight_shown', 'format_atlas'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$result = preflight::run($format);
page::show('preflight', $result + [
    'statetext' => get_string('preflight_' . $result['state'], 'format_atlas'),
    'ishidden' => !$course->visible,
    'canshow' => $canshow && !$course->visible,
]);
