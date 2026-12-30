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
 * Which activities may be used by AI, and the download of their texts.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\corpus;
use format_atlas\local\learner;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

[$format] = page::open('corpus', '');
$learner = learner::for_user((int) $format->get_courseid(), (int) $USER->id);
if (optional_param('download', 0, PARAM_BOOL)) {
    $name = clean_filename($format->get_course()->shortname . '.md');
    send_file(corpus::markdown($format, $learner), $name, 0, 0, true, true, 'text/markdown');
}
$texts = array_values(array_map(fn(cm_info $cm): array => [
    'name' => $cm->get_formatted_name(['escape' => false]), 'type' => $cm->modfullname,
    'url' => $cm->url ? $cm->url->out(false) : '',
], corpus::cms($learner)));
page::show('corpus', [
    'texts' => $texts, 'hastexts' => (bool) $texts, 'downloadurl' => (new moodle_url($PAGE->url, ['download' => 1]))->out(false),
]);
