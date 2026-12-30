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

use format_atlas\local\course_map;
use format_atlas\local\covers;
use format_atlas\local\credits;
use format_atlas\local\section_meta;

/**
 * Details of a section: cover, use, outcomes and, for those who want more, credits, equipment, skills and test-out.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class section_form extends base_form {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $this->add_ids(['courseid', 'sectionid']);
        $theme = (string) \core_courseformat\base::instance($this->courseid())->get_format_options()['covertheme'];
        $form->addElement('html', $this->picker(covers::clean_theme($theme)));
        $form->addElement('hidden', 'coverkey', '', ['data-atlas' => 'coverkey']);
        $form->setType('coverkey', PARAM_ALPHANUMEXT);
        $form->addElement('filemanager', 'cover_filemanager', $this->label('coverfile'), null, self::file_options());

        $roles = ['' => get_string('choosedots')];
        foreach (section_meta::ROLES as $role) {
            $roles[$role] = get_string('role_' . $role, 'format_atlas');
        }
        $form->addElement('select', 'archetype_role', $this->label('sectionrole'), $roles);
        $form->addElement('textarea', 'outcomes', $this->label('outcomes'), ['rows' => 3]);
        $form->setType('outcomes', PARAM_RAW);
        $form->addElement('text', 'estimated_minutes', $this->label('sectionminutes'), ['size' => 6, 'inputmode' => 'numeric']);
        $form->setType('estimated_minutes', PARAM_RAW_TRIMMED);
        $form->addHelpButton('estimated_minutes', 'sectionminutes', 'format_atlas');

        $form->addElement('header', 'more', $this->label('powertools'));
        $form->setExpanded('more', (bool) get_user_preferences('format_atlas_promode', 0));
        $form->addGroup([
            $form->createElement('text', 'credit_value', $this->label('credits'), ['size' => 6]),
            $form->createElement('select', 'credit_framework', $this->label('creditframework'), credits::menu()),
        ], 'creditgroup', $this->label('credits'), ' ', false);
        $form->setType('credit_value', PARAM_RAW_TRIMMED);
        $form->addHelpButton('creditgroup', 'sectioncredits', 'format_atlas');
        $form->addElement('textarea', 'labs', $this->label('labs'), ['rows' => 2]);
        $form->setType('labs', PARAM_RAW);
        $form->addHelpButton('labs', 'labs', 'format_atlas');
        $form->addElement('textarea', 'skills', $this->label('skills'), ['rows' => 3]);
        $form->setType('skills', PARAM_RAW);
        $form->addHelpButton('skills', 'skills', 'format_atlas');
        $form->addElement('select', 'testout_cmid', $this->label('testout'), $this->graded());
        $form->addHelpButton('testout_cmid', 'testout', 'format_atlas');
        $form->addElement('text', 'testout_mingrade', $this->label('testoutmin'), ['size' => 6]);
        $form->setType('testout_mingrade', PARAM_RAW_TRIMMED);
        $form->hideIf('testout_mingrade', 'testout_cmid', 'eq', 0);
        $form->addElement('advcheckbox', 'signoff_required', $this->label('signoff'), $this->label('signoff_label'));
        if (has_capability('format/atlas:manageblueprint', $this->get_context_for_dynamic_submission())) {
            $form->addElement(
                'advcheckbox',
                'is_blueprint_locked',
                $this->label('blueprintlock'),
                $this->label('blueprintlock_label')
            );
        }
    }

    /**
     * Settings of the file field.
     *
     * @return array
     */
    private static function file_options(): array {
        return [
            'subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => 2097152, 'accepted_types' => ['.jpg', '.jpeg', '.png', '.webp', '.gif'],
        ];
    }

    /**
     * Drawings to choose from.
     *
     * @param string $theme Theme of the course.
     * @return string HTML.
     */
    private function picker(string $theme): string {
        global $OUTPUT;
        $chosen = section_meta::get((int) $this->section()->id)->cover['key'] ?? '';
        $covers = [];
        foreach (covers::choices($theme) as $key => $name) {
            $covers[] = [
                'key' => $key,
                'name' => $name,
                'url' => $OUTPUT->image_url('covers/' . $key, 'format_atlas')->out(false),
                'active' => $key === $chosen,
            ];
        }
        return $OUTPUT->render_from_template('format_atlas/local/cover_picker', ['covers' => $covers]);
    }

    /**
     * Graded activities of the course, which can serve as a placement test.
     *
     * @return string[] Names by course module id.
     */
    private function graded(): array {
        $menu = [0 => $this->label('testout_none')];
        $modinfo = get_fast_modinfo($this->courseid());
        foreach (course_map::get($this->courseid())['cms'] as $cmid => $cm) {
            if ($cm['graded']) {
                $menu[$cmid] = $modinfo->get_cm($cmid)->get_formatted_name(['escape' => false]);
            }
        }
        return array_map('s', $menu);
    }

    /**
     * Checks the numbers.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $fields = [
            'estimated_minutes' => 'estimated_minutes', 'credit_value' => 'creditgroup', 'testout_mingrade' => 'testout_mingrade',
        ];
        foreach ($fields as $field => $element) {
            $value = $data[$field] ?? '';
            if ($value !== '' && (unformat_float($value, true) === false || unformat_float($value) < 0)) {
                $errors[$element] = get_string('err_numeric', 'form');
            }
        }
        if (!empty($data['testout_cmid'])) {
            if (!array_key_exists((int) $data['testout_cmid'], $this->graded())) {
                $errors['testout_cmid'] = get_string('invalidcoursemodule', 'error');
            } else if (unformat_float($data['testout_mingrade'] ?? '') <= 0 || unformat_float($data['testout_mingrade']) > 100) {
                $errors['testout_mingrade'] = $this->label('error_percent');
            }
        }
        return $errors;
    }

    /**
     * Fills the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $section = $this->section();
        $meta = section_meta::get((int) $section->id);
        $number = fn($value): string => $value === null ? '' : format_float((float) $value, 2, true, true);
        $data = (object) [
            'courseid' => $this->courseid(),
            'sectionid' => (int) $section->id,
            'coverkey' => $meta->cover['key'] ?? '',
            'archetype_role' => $meta->archetype_role,
            'outcomes' => $meta->outcomes,
            'estimated_minutes' => $meta->estimated_minutes,
            'credit_value' => $number($meta->credit_value),
            'credit_framework' => $meta->credit_framework,
            'labs' => implode("\n", $meta->labs),
            'skills' => implode("\n", array_map([self::class, 'skill_line'], $meta->skills)),
            'testout_cmid' => (int) $meta->testout_cmid,
            'testout_mingrade' => $number($meta->testout_mingrade),
            'signoff_required' => $meta->signoff_required,
            'is_blueprint_locked' => $meta->is_blueprint_locked,
        ];
        $context = $this->get_context_for_dynamic_submission();
        file_prepare_standard_filemanager(
            $data,
            'cover',
            self::file_options(),
            $context,
            'format_atlas',
            covers::FILEAREA,
            (int) $section->id
        );
        $this->set_data($data);
    }

    /**
     * Saves the details.
     *
     * @return array
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        $section = $this->section();
        $courseid = $this->courseid();
        $context = $this->get_context_for_dynamic_submission();
        file_postupdate_standard_filemanager(
            $data,
            'cover',
            self::file_options(),
            $context,
            'format_atlas',
            covers::FILEAREA,
            (int) $section->id
        );
        $number = fn(string $value) => $value === '' ? null : unformat_float($value);
        $values = [
            'cover' => covers::uploaded($courseid, (int) $section->id) ?: ['key' => $data->coverkey],
            'archetype_role' => $data->archetype_role,
            'outcomes' => $data->outcomes,
            'estimated_minutes' => $number($data->estimated_minutes),
            'credit_value' => $number($data->credit_value),
            'credit_framework' => $data->credit_framework,
            'labs' => preg_split('/\R/u', $data->labs),
            'skills' => array_map([self::class, 'read_skill'], preg_split('/\R/u', $data->skills)),
            'testout_cmid' => $data->testout_cmid,
            'testout_mingrade' => $data->testout_cmid ? $number($data->testout_mingrade ?? '') : null,
            'signoff_required' => $data->signoff_required,
        ];
        if (isset($data->is_blueprint_locked) && has_capability('format/atlas:manageblueprint', $context)) {
            $values['is_blueprint_locked'] = $data->is_blueprint_locked;
        }
        section_meta::save($courseid, (int) $section->id, $values);
        \format_atlas\local\graph::changed($courseid);
        return ['sectionid' => (int) $section->id];
    }

    /**
     * A skill as a line such as "sfia:PROG-3 Programming".
     *
     * @param array $skill Skill.
     * @return string
     */
    private static function skill_line(array $skill): string {
        $code = $skill['framework'] . ($skill['code'] === '' ? '' : ':' . $skill['code']);
        return $skill['framework'] === 'own' && $skill['code'] === '' ? $skill['label'] : "{$code} {$skill['label']}";
    }

    /**
     * Reads a line of the skills field.
     *
     * @param string $line Line.
     * @return array
     */
    private static function read_skill(string $line): array {
        if (preg_match('/^(esco|sfia|onet|own)(?::(\S+))?\s+(.+)$/iu', trim($line), $match)) {
            return ['framework' => strtolower($match[1]), 'code' => $match[2], 'label' => $match[3]];
        }
        return ['framework' => 'own', 'code' => '', 'label' => trim($line)];
    }
}
