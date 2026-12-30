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

namespace format_atlas\local;

use core_courseformat\formatactions;

/**
 * Changes to activities that Moodle offers under different names in its versions.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class core_actions {
    /**
     * Moves an activity to the end of a section.
     *
     * @param int $courseid Course id.
     * @param int $cmid Activity.
     * @param int $sectionid Section of the same course.
     */
    public static function move_to_end(int $courseid, int $cmid, int $sectionid): void {
        global $CFG;
        $actions = formatactions::cm($courseid);
        if (method_exists($actions, 'move_end_section')) {
            $actions->move_end_section($cmid, $sectionid);
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        $modinfo = get_fast_modinfo($courseid);
        moveto_module($modinfo->get_cm($cmid), $modinfo->get_section_info_by_id($sectionid, MUST_EXIST));
    }

    /**
     * Deletes an activity.
     *
     * @param int $courseid Course id.
     * @param int $cmid Activity.
     */
    public static function delete(int $courseid, int $cmid): void {
        global $CFG;
        $actions = formatactions::cm($courseid);
        if (method_exists($actions, 'delete')) {
            $actions->delete($cmid);
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        course_delete_module($cmid);
    }
}
