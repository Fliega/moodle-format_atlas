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
use format_atlas\local\governance\locks;
use format_atlas\local\graph;

/**
 * Rule that opens a section after another one.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rule_form extends base_form {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $this->add_ids(['courseid']);
        $sections = $this->sections();
        $form->addElement('select', 'source', $this->label('rule_source'), $sections);
        $form->addElement('select', 'target', $this->label('rule_target'), $sections);
        $types = [];
        foreach (graph::TYPES as $type) {
            $types[$type] = get_string('ruletype_' . $type, 'format_atlas');
        }
        $cohorts = $this->cohorts();
        if (!$cohorts) {
            unset($types[graph::COHORT]);
        }
        $form->addElement('select', 'type', $this->label('rule_type'), $types);
        $form->addElement('select', 'cmid', $this->label('rule_cm'), $this->graded());
        $form->hideIf('cmid', 'type', 'neq', graph::DIAGNOSTIC);
        $form->addElement('text', 'min', $this->label('rule_min'), ['size' => 5]);
        $form->setType('min', PARAM_RAW_TRIMMED);
        $form->setDefault('min', 85);
        $form->hideIf('min', 'type', 'in', [graph::COMPLETION, graph::COHORT]);
        $form->addElement('select', 'cohortid', $this->label('rule_cohort'), $cohorts ?: [0 => '']);
        $form->hideIf('cohortid', 'type', 'neq', graph::COHORT);
    }

    /**
     * Sections of the course.
     *
     * @return string[] Escaped names by section id.
     */
    private function sections(): array {
        $format = \core_courseformat\base::instance($this->courseid());
        $modinfo = get_fast_modinfo($this->courseid());
        $menu = [];
        foreach (array_keys(course_map::get($this->courseid())['sections']) as $id) {
            $menu[$id] = $format->get_section_name($modinfo->get_section_info_by_id($id));
        }
        return $menu;
    }

    /**
     * Graded activities of the course.
     *
     * @return string[] Escaped names by course module id.
     */
    private function graded(): array {
        $modinfo = get_fast_modinfo($this->courseid());
        $cms = array_filter(course_map::get($this->courseid())['cms'], fn(array $cm): bool => $cm['graded']);
        return array_map(fn(array $cm): string => $modinfo->get_cm($cm['id'])->get_formatted_name(), $cms) ?: [0 => ''];
    }

    /**
     * Site cohorts that the person may use in this course.
     *
     * @return string[] Escaped names by cohort id.
     */
    private function cohorts(): array {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $cohorts = cohort_get_available_cohorts($this->get_context_for_dynamic_submission(), COHORT_ALL, 0, 200);
        return array_map(fn(\stdClass $cohort): string => format_string($cohort->name), $cohorts);
    }

    /**
     * Checks the rule.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $source = (int) $data['source'];
        $target = (int) $data['target'];
        if (!locks::can_change_section($this->courseid(), $target)) {
            $errors['target'] = $this->label('error_locked');
        }
        $others = array_filter(
            graph::edges($this->courseid()),
            fn(array $edge): bool => $edge['source'] !== $source || $edge['target'] !== $target
        );
        if ($source === $target || graph::closes_loop($others, $source, $target)) {
            $errors['target'] = $this->label('error_loop');
        }
        $needsmin = in_array($data['type'], [graph::MASTERY, graph::DIAGNOSTIC], true);
        $min = unformat_float($data['min'] ?? '', true);
        if ($needsmin && (!is_numeric($min) || $min <= 0 || $min > 100)) {
            $errors['min'] = $this->label('error_percent');
        }
        $cms = course_map::get($this->courseid())['sections'][$source]['cmids'] ?? [];
        if ($data['type'] === graph::DIAGNOSTIC && !in_array((int) ($data['cmid'] ?? 0), $cms, true)) {
            $errors['cmid'] = $this->label('error_rulecm');
        }
        if ($data['type'] === graph::COHORT && !isset($this->cohorts()[(int) ($data['cohortid'] ?? 0)])) {
            $errors['cohortid'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Fills the form with the sections that were chosen on the map.
     */
    public function set_data_for_dynamic_submission(): void {
        $source = $this->optional_param('source', 0, PARAM_INT);
        $target = $this->optional_param('target', 0, PARAM_INT);
        $data = ['courseid' => $this->courseid(), 'source' => $source, 'target' => $target];
        foreach (graph::edges($this->courseid()) as $edge) {
            if ($edge['source'] === $source && $edge['target'] === $target) {
                $data += array_intersect_key($edge, array_flip(['type', 'min', 'cmid', 'cohortid']));
            }
        }
        $this->set_data($data);
    }

    /**
     * Saves the rule.
     *
     * @return array
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        graph::save($this->courseid(), (int) $data->source, (int) $data->target, $data->type, [
            'min' => unformat_float($data->min ?? '') ?: null,
            'cmid' => $data->cmid ?? 0,
            'cohortid' => $data->cohortid ?? 0,
        ]);
        return ['reload' => true];
    }
}
