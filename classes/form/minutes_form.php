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
use format_atlas\local\section_meta;

/**
 * Minutes of the activities of a section, with the choice of mandatory ones and those for the study pack.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class minutes_form extends base_form {
    /**
     * One row per activity.
     */
    protected function definition(): void {
        $form = $this->_form;
        $this->add_ids(['courseid', 'sectionid']);
        $rows = $this->rows();
        $form->addElement('static', 'intro', '', $this->label($rows ? 'minutes_intro' : 'minutes_empty'));
        $corpus = \format_atlas\local\corpus::KINDS;
        foreach ($rows as $cmid => $cm) {
            $name = $cm->get_formatted_name(['escape' => false]);
            $group = [
                $form->createElement(
                    'text',
                    "minutes_{$cmid}",
                    $this->label('minutes_of'),
                    ['size' => 5, 'inputmode' => 'numeric']
                ),
                $form->createElement('advcheckbox', "mandatory_{$cmid}", '', $this->label('mandatory')),
            ];
            if (in_array($cm->modname, $corpus, true)) {
                $group[] = $form->createElement('advcheckbox', "corpus_{$cmid}", '', $this->label('incorpus'));
            }
            $form->addGroup($group, "group_{$cmid}", s($name), ' ', false);
            $form->setType("minutes_{$cmid}", PARAM_RAW_TRIMMED);
        }
    }

    /**
     * Activities of the section.
     *
     * @return \cm_info[] By course module id.
     */
    private function rows(): array {
        $modinfo = get_fast_modinfo($this->courseid());
        $rows = [];
        foreach (course_map::get($this->courseid())['sections'][(int) $this->section()->id]['cmids'] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if ($cm->modname !== 'label' && !$cm->deletioninprogress) {
                $rows[$cmid] = $cm;
            }
        }
        return $rows;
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
        foreach (array_keys($this->rows()) as $cmid) {
            if (!preg_match('/^\d{0,4}$/', $data["minutes_{$cmid}"] ?? '')) {
                $errors["group_{$cmid}"] = get_string('err_numeric', 'form');
            }
        }
        return $errors;
    }

    /**
     * Fills the form. Estimated values are shown as such by leaving the field with the estimate.
     */
    public function set_data_for_dynamic_submission(): void {
        $map = course_map::get($this->courseid())['cms'];
        $data = ['courseid' => $this->courseid(), 'sectionid' => (int) $this->section()->id];
        foreach (array_keys($this->rows()) as $cmid) {
            $data["minutes_{$cmid}"] = $map[$cmid]['minutes'];
            $data["mandatory_{$cmid}"] = $map[$cmid]['mandatory'];
            $data["corpus_{$cmid}"] = $map[$cmid]['corpus'];
        }
        $this->set_data($data);
    }

    /**
     * Saves the rows that changed.
     *
     * @return array
     */
    public function process_dynamic_submission(): array {
        $data = (array) $this->get_data();
        $map = course_map::get($this->courseid())['cms'];
        foreach (array_keys($this->rows()) as $cmid) {
            $values = [];
            $minutes = $data["minutes_{$cmid}"];
            if ($minutes === '') {
                $values['estimated_minutes'] = null;
            } else if ((int) $minutes !== $map[$cmid]['minutes']) {
                $values['estimated_minutes'] = (int) $minutes;
            }
            if ((bool) $data["mandatory_{$cmid}"] !== $map[$cmid]['mandatory']) {
                $values['is_mandatory'] = $data["mandatory_{$cmid}"];
            }
            if (isset($data["corpus_{$cmid}"]) && (bool) $data["corpus_{$cmid}"] !== $map[$cmid]['corpus']) {
                $values['in_corpus'] = $data["corpus_{$cmid}"];
            }
            if ($values) {
                section_meta::save_cm($this->courseid(), $cmid, $values);
            }
        }
        return ['sectionid' => (int) $this->section()->id];
    }
}
