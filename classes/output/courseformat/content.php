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

namespace format_atlas\output\courseformat;

use core_courseformat\output\local\content as content_base;
use format_atlas\output\course_page;
use format_atlas\output\section_page;
use renderer_base;

/**
 * Course page: the views for learners, the authoring dock above all sections while editing.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content extends content_base {
    /**
     * Template of the page.
     *
     * @param renderer_base $renderer Renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'format_atlas/local/content';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return \stdClass
     */
    public function export_for_template(renderer_base $output) {
        $data = parent::export_for_template($output);
        if ($this->format->get_sectionid()) {
            $data->atlassection = (new section_page($this->format))->export_for_template($output);
            return $data;
        }
        $data->collapsemenu = $this->format->show_editor();
        $data->atlas = (new course_page($this->format))->export_for_template($output);
        return $data;
    }

    /**
     * Sections in the usual form. Learners see the others as part of a view, so only the top section is prepared.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    protected function export_sections(renderer_base $output): array {
        if ($this->format->get_sectionid() || $this->format->show_editor()) {
            return parent::export_sections($output);
        }
        $top = $this->format->get_modinfo()->get_section_info(0);
        if (!$top || !$this->format->is_section_visible($top)) {
            return [];
        }
        $hascontent = trim(strip_tags((string) $top->summary, '<img><video><audio><iframe>')) !== '';
        if (!$hascontent && !$this->has_visible_activity()) {
            return [];
        }
        return [(new $this->sectionclass($this->format, $top))->export_for_template($output)];
    }

    /**
     * Whether the top section holds an activity that appears on the course page. Question banks, for example, do not.
     *
     * @return bool
     */
    private function has_visible_activity(): bool {
        $modinfo = $this->format->get_modinfo();
        foreach ($modinfo->sections[0] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            // The method exists since Moodle 5.0.
            $canshow = !method_exists($cm, 'is_of_type_that_can_display') || $cm->is_of_type_that_can_display();
            if ($canshow && $cm->is_visible_on_course_page()) {
                return true;
            }
        }
        return false;
    }
}
