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

namespace format_atlas\output;

use format_atlas;
use format_atlas\local\comfort;
use format_atlas\local\features;
use format_atlas\local\governance\signoff;
use format_atlas\local\learner;
use format_atlas\local\live;
use format_atlas\local\people;
use format_atlas\local\qa;
use renderable;
use renderer_base;
use templatable;

/**
 * Head of the page of one section: outcomes, workload, progress and the way to the side panel.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class section_page implements renderable, templatable {
    /**
     * Creates the head.
     *
     * @param format_atlas $format Course format.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $PAGE, $USER;
        $course = $this->format->get_course();
        $courseid = (int) $course->id;
        $sectionid = (int) $this->format->get_sectionid();
        $PAGE->requires->js_call_amd('format_atlas/shell', 'init', [$courseid]);
        $learner = learner::for_user($courseid, (int) $USER->id);
        $data = [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'comfort' => comfort::export(),
            'islearner' => people::is_learner($courseid),
            'pinned' => features::on($course, 'showqa')
                ? array_values(
                    array_filter(qa::export($course, $sectionid, (int) $USER->id), fn(array $one): bool => $one['pinned'])
                )
                : [],
            'live' => live::export($courseid, $sectionid, (int) $USER->id),
            'signoff' => people::is_learner($courseid) ? signoff::export($courseid, $sectionid, (int) $USER->id) : null,
        ];
        $section = $learner->modinfo->get_section_info_by_id($sectionid);
        if ($section && isset($learner->map['sections'][$sectionid])) {
            $data['card'] = (new cards($this->format, $learner, $output))->section($section, 1);
        }
        return $data;
    }
}
