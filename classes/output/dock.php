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

use context_course;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use format_atlas;
use format_atlas\local\ai\copilot;
use format_atlas\local\archetype;
use format_atlas\local\covers;
use format_atlas\local\graph;
use format_atlas\local\learner;
use format_atlas\local\lens\skilltree;
use format_atlas\local\pacing;
use format_atlas\local\pages;
use format_atlas\local\text;

/**
 * Tools of authors above the sections: set up, fill in, workload, and more on request.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dock implements renderable, templatable {
    /**
     * Creates the tools.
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
        $context = context_course::instance($course->id);
        $canuse = has_capability('format/atlas:usepowertools', $context) && has_capability('moodle/course:update', $context);
        $pacing = pacing::export($this->format);
        $data = ['canuse' => $canuse, 'pacing' => $pacing, 'pages' => []];
        foreach (pages::for_course($course, $context) as $page) {
            $data['pages'][] = ['label' => $page['label'], 'url' => $page['url']->out(false)];
        }
        if (!$canuse) {
            return $data;
        }
        $options = $this->format->get_format_options();
        $learner = learner::for_user((int) $course->id, (int) $USER->id);
        $PAGE->requires->js_call_amd('format_atlas/dock', 'init', [(int) $course->id]);
        return $data + [
            'userid' => (int) $USER->id,
            'ai' => copilot::is_available($context),
            'pro' => (bool) get_user_preferences('format_atlas_promode', 0),
            'isempty' => !array_filter(
                $learner->map['cms'],
                fn(array $cm): bool => isset($learner->map['sections'][$cm['sectionid']])
            ),
            'archetypes' => self::choices(archetype::menu(), (string) $options['archetype']),
            'themes' => array_map(fn(array $theme): array => $theme + [
                'image' => $output->image_url('covers/' . covers::key($theme['value'], 1), 'format_atlas')->out(false),
            ], self::choices(covers::theme_menu(), covers::clean_theme((string) $options['covertheme']))),
            'rules' => $this->rules(),
            'map' => (new skilltree($this->format, $learner))->export($output),
        ];
    }

    /**
     * Choices with the present one marked.
     *
     * @param array $menu Names by value.
     * @param string $active Present value.
     * @return array
     */
    private static function choices(array $menu, string $active): array {
        $result = [];
        foreach ($menu as $value => $name) {
            $result[] = ['value' => $value, 'name' => $name, 'active' => (string) $value === $active];
        }
        return $result;
    }

    /**
     * Rules of the course as sentences.
     *
     * @return array
     */
    private function rules(): array {
        $modinfo = $this->format->get_modinfo();
        $rules = [];
        foreach (graph::edges((int) $this->format->get_courseid()) as $edge) {
            $source = $modinfo->get_section_info_by_id($edge['source']);
            $target = $modinfo->get_section_info_by_id($edge['target']);
            if ($source && $target) {
                $rules[] = [
                    'id' => $edge['id'],
                    'source' => $edge['source'],
                    'target' => $edge['target'],
                    'sourcename' => $this->format->get_plain_section_name($source),
                    'targetname' => $this->format->get_plain_section_name($target),
                    'type' => get_string('ruletype_' . $edge['type'], 'format_atlas'),
                    'min' => in_array($edge['type'], [graph::MASTERY, graph::DIAGNOSTIC], true) ? text::percent($edge['min']) : '',
                ];
            }
        }
        return $rules;
    }
}
