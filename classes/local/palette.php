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

namespace format_atlas\local;

use context_course;
use format_atlas;
use moodle_url;

/**
 * Entries of the command search: sections, activities, topics, views, reading aids and the pages of the format.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class palette {
    /** @var array Entries. */
    private array $entries = [];

    /**
     * Entries for a person.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Person.
     * @param context_course $context Course context.
     * @return array
     */
    public static function entries(format_atlas $format, learner $learner, context_course $context): array {
        $self = new self();
        $self->content($format, $learner);
        foreach (lenses::menu() as $key => $title) {
            $self->add('views', $title, '', '', 'lens', $key);
        }
        foreach (comfort::export()['options'] as $aid) {
            $self->add('comfort', $aid['label'], $aid['hint'], '', 'comfort', $aid['key']);
        }
        foreach (pages::for_course($format->get_course(), $context) as $page) {
            $self->add('pages', $page['label'], '', $page['url']->out(false));
        }
        if (has_capability('format/atlas:usepowertools', $context)) {
            foreach (['kickstart', 'beautify'] as $tool) {
                $url = new moodle_url('/course/view.php', ['id' => $format->get_courseid(), 'atlastool' => $tool]);
                $self->add('tools', get_string('tool_' . $tool, 'format_atlas'), '', $url->out(false));
            }
        }
        return $self->entries;
    }

    /**
     * Adds sections, activities and topics that the person can see.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Person.
     */
    private function content(format_atlas $format, learner $learner): void {
        $topics = [];
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            $section = $learner->modinfo->get_section_info_by_id($sectionid);
            if (!$section || !$format->is_section_visible($section)) {
                continue;
            }
            $name = $format->get_plain_section_name($section);
            if ($section->uservisible) {
                $url = new moodle_url('/course/section.php', ['id' => $sectionid]);
                $this->add('sections', $name, '', $url->out(false));
            }
            foreach ($learner->cms($sectionid) as $cmid => $cm) {
                if (!$cm->uservisible || !$cm->url) {
                    continue;
                }
                $this->add('activities', $cm->get_formatted_name(['escape' => false]), $name, $cm->url->out(false));
                foreach ($learner->map['cms'][$cmid]['concepts'] as $topic) {
                    $topics[\core_text::strtolower($topic)] = $topic;
                }
            }
        }
        foreach ($topics as $topic) {
            $this->add('topics', $topic, '', '', 'lens', 'concepts');
        }
    }

    /**
     * Adds an entry.
     *
     * @param string $group Kind of entry.
     * @param string $label Text.
     * @param string $hint More text.
     * @param string $url Address.
     * @param string $action Action of the page.
     * @param string $value Value of the action.
     */
    private function add(string $group, string $label, string $hint, string $url, string $action = '', string $value = ''): void {
        $this->entries[] = [
            'label' => $label,
            'group' => get_string('palette_' . $group, 'format_atlas'),
            'hint' => $hint,
            'url' => $url,
            'action' => $action,
            'value' => $value,
        ];
    }
}
