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
 * Audit log of a course.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\features;
use format_atlas\local\governance\audit_log;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

$page = max(0, optional_param('page', 0, PARAM_INT));
$download = optional_param('download', '', PARAM_ALPHA);
[$format] = page::open('audit', 'format/atlas:manageblueprint');
$course = $format->get_course();
features::require($course, 'auditlog');
$courseid = (int) $course->id;
$modinfo = get_fast_modinfo($courseid);
if ($download !== '') {
    require_sesskey();
    $columns = [];
    foreach (['id', 'time', 'person', 'event', 'item', 'details', 'fingerprint', 'seal'] as $column) {
        $columns[$column] = get_string('auditcolumn_' . $column, 'format_atlas');
    }
    $name = clean_filename($course->shortname . '-audit-' . gmdate('Y-m-d'));
    \core\session\manager::write_close();
    $rows = audit_log::rows($courseid);
    \core\dataformat::download_data($name, 'csv', $columns, $rows, function ($row) use ($modinfo, $columns): array {
        $entry = array_intersect_key(audit_log::describe($row, $modinfo), $columns);
        return array_map(fn($value) => \core\dataformat::escape_spreadsheet_formula($value), $entry);
    });
    die();
}
$size = 50;
$check = audit_log::verify($courseid);
$entries = [];
$rows = audit_log::rows($courseid, $page * $size, $size);
foreach ($rows as $row) {
    $entries[] = audit_log::describe($row, $modinfo);
}
$rows->close();
page::show('audit', [
    'entries' => $entries,
    'hasentries' => (bool) $entries,
    'isintact' => !$check['broken'],
    'waiting' => $check['total'] - $check['sealed'] - $check['imported'],
    'paging' => $OUTPUT->paging_bar($check['total'], $page, $size, $PAGE->url),
    'csvurl' => (new moodle_url($PAGE->url, ['download' => 'csv', 'sesskey' => sesskey()]))->out(false),
] + $check);
