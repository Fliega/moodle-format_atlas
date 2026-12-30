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
 * Address of the own calendar feed.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use format_atlas\local\feed;
use format_atlas\local\page;

require(__DIR__ . '/../../../config.php');

require_login(required_param('id', PARAM_INT), false);

[$format] = page::open('feed', '');
$courseid = (int) $format->get_courseid();
if (optional_param('do', '', PARAM_ALPHA) === 'renew') {
    require_sesskey();
    feed::renew($courseid, (int) $USER->id);
    redirect($PAGE->url, get_string('feed_renewed', 'format_atlas'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$url = feed::calendar_url($courseid, (int) $USER->id)->out(false);
$PAGE->requires->js_call_amd('format_atlas/copy', 'init');
page::show('feed', ['url' => $url, 'webcal' => preg_replace('~^https?~', 'webcal', $url)]);
