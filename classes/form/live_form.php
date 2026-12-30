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
 * Dates and links of a live session.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class live_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'id', $this->_customdata['id']);
        $form->setType('id', PARAM_INT);
        $form->addElement('hidden', 'section', $this->_customdata['section']);
        $form->setType('section', PARAM_INT);
        $form->addElement('date_time_selector', 'timestart', get_string('live_start', 'format_atlas'), ['optional' => true]);
        $form->addElement('date_time_selector', 'timeend', get_string('live_end', 'format_atlas'), ['optional' => true]);
        foreach (['joinurl', 'recordingurl'] as $field) {
            $form->addElement('text', $field, get_string('live_' . $field, 'format_atlas'), ['size' => 50]);
            $form->setType($field, PARAM_URL);
        }
        $form->addElement('static', 'note', '', get_string('live_note', 'format_atlas'));
        $this->add_action_buttons(false);
    }

    /**
     * Checks dates and links.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['timestart'] && $data['timeend'] <= $data['timestart']) {
            $errors['timeend'] = get_string('error_liveend', 'format_atlas');
        }
        foreach (['joinurl', 'recordingurl'] as $field) {
            if (trim($data[$field]) !== '' && !preg_match('~^https?://~i', $data[$field])) {
                $errors[$field] = get_string('invalidurl', 'url');
            }
        }
        return $errors;
    }
}
