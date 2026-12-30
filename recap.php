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
 * Personal review of a course.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

[$format] = \format_atlas\local\page::open('recap', '');
\format_atlas\local\features::require($format->get_course(), 'showhabits');
$learner = \format_atlas\local\learner::for_user((int) $format->get_courseid(), (int) $USER->id);
$PAGE->requires->js_call_amd('format_atlas/recap', 'init');
\format_atlas\local\page::show('recap', \format_atlas\local\recap::export($format, $learner));
