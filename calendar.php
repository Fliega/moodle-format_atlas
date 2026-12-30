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
 * Calendar feed with the own study plan. Opened by calendar programs with a personal key instead of a sign-in.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\feed;
use format_atlas\local\people;

// Calendar programs have no session. The key belongs to one person and one course and opens nothing else.
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing
require_once($CFG->dirroot . '/course/lib.php');

$key = required_param('key', PARAM_ALPHANUM);
$row = $DB->get_record('user_private_key', ['script' => feed::KEY, 'value' => $key], 'id, instance');
if (!$row) {
    throw new moodle_exception('invalidkey');
}
require_user_key_login(feed::KEY, (int) $row->instance, $key);
$course = get_course((int) $row->instance);
require_login($course, false, null, false, true);
if ($course->format !== 'atlas' || !people::is_learner((int) $course->id)) {
    throw new moodle_exception('error_learnersonly', 'format_atlas');
}
$content = feed::calendar(core_courseformat\base::instance($course), (int) $USER->id);
send_file($content, 'atlas-' . $course->id . '.ics', 0, 0, true, false, 'text/calendar');
