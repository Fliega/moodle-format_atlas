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

namespace format_atlas\output\courseformat\content\section;

use context_course;
use core_courseformat\base as course_format;
use core_courseformat\output\local\content\section\summary as summary_base;
use format_atlas\local\course_map;
use format_atlas\local\governance\locks;
use format_atlas\local\text;
use section_info;

/**
 * Description of a section. While editing, three controls stand above it: cover, minutes and recipe.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary extends summary_base {
    /** @var section_info Section. */
    private $atlassection;

    /**
     * Creates the description.
     *
     * @param course_format $format Course format.
     * @param section_info $section Section.
     */
    public function __construct(course_format $format, section_info $section) {
        parent::__construct($format, $section);
        $this->atlassection = $section;
    }

    /**
     * Description with the controls above it.
     *
     * @return string HTML.
     */
    public function format_summary_text(): string {
        global $OUTPUT;
        $html = parent::format_summary_text();
        $courseid = (int) $this->format->get_courseid();
        $data = course_map::get($courseid)['sections'][(int) $this->atlassection->id] ?? null;
        if (!$data || !$this->format->show_editor()) {
            return $html;
        }
        $context = context_course::instance($courseid);
        $canuse = has_capability('format/atlas:usepowertools', $context) && has_capability('moodle/course:update', $context);
        $free = locks::can_change_section($courseid, $data['id']);
        return $OUTPUT->render_from_template('format_atlas/local/section_tools', [
            'id' => $data['id'],
            'name' => $this->format->get_plain_section_name($this->atlassection),
            'minutes' => text::minutes($data['minutes']),
            'pace' => $data['pace'],
            'pacelabel' => get_string('pace_' . $data['pace'], 'format_atlas'),
            'canuse' => $canuse && $free,
            'locked' => !$free,
            'liveurl' => $canuse && $free ? (new \moodle_url('/course/format/atlas/live.php', [
                'id' => $courseid, 'section' => $data['id'],
            ]))->out(false) : '',
        ]) . $html;
    }
}
