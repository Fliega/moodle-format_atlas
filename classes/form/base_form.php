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

namespace format_atlas\form;

use context;
use context_course;
use core_form\dynamic_form;
use format_atlas\local\governance\locks;
use moodle_url;

/**
 * What the forms in windows of the format have in common.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_form extends dynamic_form {
    /**
     * Id of the course.
     *
     * @return int
     */
    protected function courseid(): int {
        return $this->optional_param('courseid', 0, PARAM_INT);
    }

    /**
     * The section the form is about, checked to belong to the course.
     *
     * @return \section_info
     */
    protected function section(): \section_info {
        $section = get_fast_modinfo($this->courseid())->get_section_info_by_id($this->optional_param('sectionid', 0, PARAM_INT));
        if (!$section || !(int) $section->section) {
            throw new \moodle_exception('error_nosection', 'format_atlas');
        }
        return $section;
    }

    /**
     * Context of the course.
     *
     * @return context
     */
    protected function get_context_for_dynamic_submission(): context {
        return context_course::instance($this->courseid());
    }

    /**
     * Only authors, only in courses of this format, and only in sections that no master course locks.
     */
    protected function check_access_for_dynamic_submission(): void {
        if (get_course($this->courseid())->format !== 'atlas') {
            throw new \moodle_exception('error_notatlas', 'format_atlas');
        }
        $context = $this->get_context_for_dynamic_submission();
        require_capability('format/atlas:usepowertools', $context);
        require_capability('moodle/course:update', $context);
        if ($this->optional_param('sectionid', 0, PARAM_INT)) {
            locks::require_section_change($this->courseid(), (int) $this->section()->id);
        }
    }

    /**
     * Page of the form.
     *
     * @return moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): moodle_url {
        return new moodle_url('/course/view.php', ['id' => $this->courseid()]);
    }

    /**
     * Adds the ids that every request needs.
     *
     * @param string[] $names Names.
     */
    protected function add_ids(array $names): void {
        foreach ($names as $name) {
            $this->_form->addElement('hidden', $name, $this->optional_param($name, 0, PARAM_INT));
            $this->_form->setType($name, PARAM_INT);
        }
    }

    /**
     * Label from the language file of the format.
     *
     * @param string $key Key.
     * @return string
     */
    protected function label(string $key): string {
        return get_string($key, 'format_atlas');
    }
}
