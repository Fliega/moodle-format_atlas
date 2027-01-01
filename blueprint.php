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
 * Links between a master course and the courses that receive its sections.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\course_map;
use format_atlas\local\governance\blueprint;
use format_atlas\local\page;
use format_atlas\task\sync_blueprint;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');

require_login(required_param('id', PARAM_INT), false);

[$format] = page::open('blueprint', 'format/atlas:manageblueprint');
$courseid = (int) $format->get_courseid();
$success = \core\output\notification::NOTIFY_SUCCESS;
$action = optional_param('do', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $links = blueprint::children($courseid);
    if ($action === 'syncall') {
        array_map([sync_blueprint::class, 'queue'], array_map('intval', array_keys($links)));
        redirect($PAGE->url, get_string('blueprint_queued', 'format_atlas'), null, $success);
    }
    $linkid = required_param('link', PARAM_INT);
    if ($action === 'unlink' && isset($links[$linkid])) {
        blueprint::unlink($courseid, $linkid);
        redirect($PAGE->url, get_string('blueprint_unlinked', 'format_atlas'), null, $success);
    }
    redirect($PAGE->url);
}
$form = new \format_atlas\form\link_form($PAGE->url->out(false), ['id' => $courseid]);
$master = blueprint::master($courseid);
if (!$master && ($values = $form->get_data())) {
    sync_blueprint::queue(blueprint::link($courseid, (int) $values->child, (int) $USER->id));
    redirect($PAGE->url, get_string('blueprint_queued', 'format_atlas'), null, $success);
}
$sections = [];
foreach (course_map::get($courseid)['sections'] as $id => $section) {
    if ($section['locked']) {
        $sections[] = $format->get_plain_section_name(get_fast_modinfo($courseid)->get_section_info_by_id($id));
    }
}
$links = blueprint::export($courseid);
page::show('blueprint', [
    'master' => $master,
    'sections' => $sections,
    'hassections' => (bool) $sections,
    'links' => $links,
    'haslinks' => (bool) $links,
], $master ? '' : $form->render());
