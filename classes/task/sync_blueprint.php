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

namespace format_atlas\task;

use format_atlas\local\governance\blueprint;

/**
 * Brings the locked sections of a master course to one linked course.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync_blueprint extends \core\task\adhoc_task {
    /**
     * Plans the work for a link.
     *
     * @param int $linkid Link.
     */
    public static function queue(int $linkid): void {
        $task = new self();
        $task->set_custom_data(['linkid' => $linkid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Does the work, if the link still exists and its author still has the right in both courses.
     */
    public function execute(): void {
        global $DB;
        $link = $DB->get_record('format_atlas_blueprint_links', ['id' => (int) $this->get_custom_data()->linkid]);
        if (!$link) {
            return;
        }
        foreach ([$link->mastercourseid, $link->childcourseid] as $courseid) {
            $context = \context_course::instance($courseid, IGNORE_MISSING);
            if (!$context || !has_capability('format/atlas:manageblueprint', $context, $link->usermodified)) {
                mtrace("Link {$link->id}: the person who set it up has no right any more.");
                return;
            }
        }
        mtrace("Link {$link->id}: " . json_encode(blueprint::sync((int) $link->id)));
    }
}
