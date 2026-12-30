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

use format_atlas\local\magic\file_reader;

/**
 * Reads a syllabus from a file and returns it as an outline that the teacher can still change.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class file_form extends base_form {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $this->add_ids(['courseid']);
        $form->addElement('filepicker', 'syllabus', $this->label('syllabusfile'), null, [
            'accepted_types' => file_reader::types(), 'maxbytes' => file_reader::MAX_BYTES,
        ]);
        $form->addRule('syllabus', null, 'required');
        if ($this->ai_ready()) {
            $form->addElement('advcheckbox', 'useai', '', $this->label('ai_outline'));
            $form->addElement('static', 'ainote', '', $this->label('ai_note'));
        }
    }

    /**
     * Whether help from AI can be offered.
     *
     * @return bool
     */
    private function ai_ready(): bool {
        global $USER;
        return \format_atlas\local\ai\copilot::is_ready($this->get_context_for_dynamic_submission(), (int) $USER->id);
    }

    /**
     * Fills the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $this->set_data(['courseid' => $this->courseid()]);
    }

    /**
     * Reads the file.
     *
     * @return array outline
     */
    public function process_dynamic_submission(): array {
        global $USER;
        $file = $this->save_stored_file(
            'syllabus',
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            file_get_unused_draft_itemid(),
            '/',
            null,
            true
        );
        $text = $file ? file_reader::read($file) : '';
        if ($file) {
            $file->delete();
        }
        if (trim($text) === '') {
            return ['outline' => '', 'message' => $this->label('error_filetext')];
        }
        if (!empty($this->get_data()->useai) && $this->ai_ready()) {
            $context = $this->get_context_for_dynamic_submission();
            $outline = \format_atlas\local\ai\copilot::outline($context, (int) $USER->id, $text);
            if ($outline !== '') {
                return ['outline' => $outline, 'message' => $this->label('ai_check')];
            }
        }
        return ['outline' => $text, 'message' => ''];
    }
}
