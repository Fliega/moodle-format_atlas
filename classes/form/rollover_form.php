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

/**
 * New start of a course and what happens to the work of the last term.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rollover_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'id', $this->_customdata['id']);
        $form->setType('id', PARAM_INT);
        $form->addElement('date_selector', 'start', get_string('rollover_start', 'format_atlas'));
        $form->setDefault('start', $this->_customdata['start']);
        $form->addElement(
            'advcheckbox',
            'clear',
            get_string('rollover_clear', 'format_atlas'),
            get_string('rollover_clear_label', 'format_atlas')
        );
        $form->addElement('advcheckbox', 'sure', '', get_string('rollover_sure', 'format_atlas'));
        $form->hideIf('sure', 'clear', 'notchecked');
        $this->add_action_buttons(false, get_string('rollover_run', 'format_atlas'));
    }

    /**
     * Removing the work of learners needs a second tick.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['clear']) && empty($data['sure'])) {
            $errors['sure'] = get_string('required');
        }
        return $errors;
    }
}
