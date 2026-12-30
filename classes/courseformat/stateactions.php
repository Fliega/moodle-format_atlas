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

namespace format_atlas\courseformat;

use core_courseformat\stateupdates;
use format_atlas\local\governance\locks;
use stdClass;

/**
 * Changes made in the course editor. Sections that come from a master course are left as they are.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stateactions extends \core_courseformat\stateactions {
    /**
     * Stops when one of the sections is locked.
     *
     * @param stdClass $course Course.
     * @param int[] $sectionids Section ids.
     */
    private function check_sections(stdClass $course, array $sectionids): void {
        foreach ($sectionids as $id) {
            locks::require_section_change((int) $course->id, (int) $id);
        }
    }

    /**
     * Moves activities, but neither into nor out of a locked section.
     *
     * @param stateupdates $updates Updates.
     * @param stdClass $course Course.
     * @param int[] $ids Activities.
     * @param int|null $targetsectionid Section.
     * @param int|null $targetcmid Activity.
     */
    public function cm_move(
        stateupdates $updates,
        stdClass $course,
        array $ids,
        ?int $targetsectionid = null,
        ?int $targetcmid = null
    ): void {
        $cms = get_fast_modinfo($course)->cms;
        foreach (array_merge($ids, [$targetcmid]) as $id) {
            if ($id && isset($cms[$id])) {
                $this->check_sections($course, [(int) $cms[$id]->get_section_info()->id]);
            }
        }
        $this->check_sections($course, array_filter([$targetsectionid]));
        parent::cm_move($updates, $course, $ids, $targetsectionid, $targetcmid);
    }

    /**
     * Hides sections.
     *
     * @param stateupdates $updates Updates.
     * @param stdClass $course Course.
     * @param int[] $ids Sections.
     * @param int|null $targetsectionid Not used.
     * @param int|null $targetcmid Not used.
     */
    public function section_hide(
        stateupdates $updates,
        stdClass $course,
        array $ids = [],
        ?int $targetsectionid = null,
        ?int $targetcmid = null
    ): void {
        $this->check_sections($course, $ids);
        parent::section_hide($updates, $course, $ids, $targetsectionid, $targetcmid);
    }

    /**
     * Shows sections.
     *
     * @param stateupdates $updates Updates.
     * @param stdClass $course Course.
     * @param int[] $ids Sections.
     * @param int|null $targetsectionid Not used.
     * @param int|null $targetcmid Not used.
     */
    public function section_show(
        stateupdates $updates,
        stdClass $course,
        array $ids = [],
        ?int $targetsectionid = null,
        ?int $targetcmid = null
    ): void {
        $this->check_sections($course, $ids);
        parent::section_show($updates, $course, $ids, $targetsectionid, $targetcmid);
    }

    /**
     * Creates an activity.
     *
     * @param stateupdates $updates Updates.
     * @param stdClass $course Course.
     * @param string $modname Kind.
     * @param int $targetsectionnum Number of the section.
     * @param int|null $targetcmid Activity.
     */
    public function create_module(
        stateupdates $updates,
        stdClass $course,
        string $modname,
        int $targetsectionnum,
        ?int $targetcmid = null
    ): void {
        $this->check_sections($course, [(int) get_fast_modinfo($course)->get_section_info($targetsectionnum, MUST_EXIST)->id]);
        parent::create_module($updates, $course, $modname, $targetsectionnum, $targetcmid);
    }

    /**
     * Creates an activity.
     *
     * @param stateupdates $updates Updates.
     * @param stdClass $course Course.
     * @param string $modname Kind.
     * @param int $targetsectionid Section.
     * @param int|null $targetcmid Activity.
     */
    public function new_module(
        stateupdates $updates,
        stdClass $course,
        string $modname,
        int $targetsectionid,
        ?int $targetcmid = null
    ): void {
        $this->check_sections($course, [$targetsectionid]);
        parent::new_module($updates, $course, $modname, $targetsectionid, $targetcmid);
    }
}
