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

use format_atlas\local\magic\recipes;

/**
 * Choice of a ready-made sequence for a section.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recipe_form extends base_form {
    /**
     * One choice per recipe with the activities it creates.
     */
    protected function definition(): void {
        $form = $this->_form;
        $this->add_ids(['courseid', 'sectionid']);
        $choices = [];
        foreach (recipes::all() as $key => $recipe) {
            $text = \html_writer::tag('strong', s($recipe['name']))
                . \html_writer::tag('span', s(implode(' · ', $recipe['steps'])), ['class' => 'd-block small']);
            $choices[] = $form->createElement('radio', 'recipe', '', $text, $key);
        }
        $form->addGroup($choices, 'recipes', $this->label('recipe'), '<br>', false);
        $form->setType('recipe', PARAM_ALPHA);
        $form->addElement('static', 'note', '', $this->label('recipe_note'));
    }

    /**
     * Also needs the right to add activities.
     */
    protected function check_access_for_dynamic_submission(): void {
        parent::check_access_for_dynamic_submission();
        require_capability('moodle/course:manageactivities', $this->get_context_for_dynamic_submission());
    }

    /**
     * Checks that a recipe was chosen.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!isset(recipes::all()[$data['recipe'] ?? ''])) {
            $errors['recipes'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Fills the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $this->set_data(['courseid' => $this->courseid(), 'sectionid' => (int) $this->section()->id]);
    }

    /**
     * Creates the activities.
     *
     * @return array
     */
    public function process_dynamic_submission(): array {
        $created = recipes::apply(get_course($this->courseid()), $this->section(), $this->get_data()->recipe);
        return ['sectionid' => (int) $this->section()->id, 'created' => count($created), 'reload' => true];
    }
}
