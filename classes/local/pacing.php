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

use format_atlas;

/**
 * Workload of the sections for the bar above the course while editing.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pacing {
    /**
     * Workload of all sections.
     *
     * @param format_atlas $format Course format.
     * @return array budget, sections, total, averages and the state of the whole course.
     */
    public static function export(format_atlas $format): array {
        $courseid = (int) $format->get_courseid();
        $map = course_map::get($courseid);
        $budget = max(1, (int) $format->get_format_options()['weeklybudget']);
        $modinfo = $format->get_modinfo();
        $highest = max([1.5 * $budget, ...array_column($map['sections'], 'minutes')]);
        $sections = [];
        foreach ($map['sections'] as $id => $data) {
            $section = $modinfo->get_section_info_by_id($id);
            $sections[] = [
                'id' => $id,
                'num' => $data['num'],
                'name' => $section ? $format->get_plain_section_name($section) : '',
                'minutes' => text::minutes($data['minutes']),
                'height' => (int) max(4, round(100 * $data['minutes'] / $highest)),
                'pace' => $data['pace'],
                'pacelabel' => get_string('pace_' . $data['pace'], 'format_atlas'),
                'load' => $data['load'],
            ];
        }
        $paces = array_column($map['sections'], 'pace');
        $state = in_array('overloaded', $paces, true) ? 'overloaded' : (in_array('heavy', $paces, true) ? 'heavy' : 'balanced');
        $heavy = count(array_filter($paces, fn(string $pace): bool => $pace !== 'balanced'));
        $average = $sections ? intdiv((int) $map['minutes'], count($sections)) : 0;
        return [
            'sections' => $sections,
            'hassections' => (bool) $sections,
            'state' => $state,
            'budgetheight' => (int) round(100 * $budget / $highest),
            'summary' => get_string($heavy ? 'pacing_heavy' : 'pacing_good', 'format_atlas', (object) [
                'average' => text::minutes($average), 'budget' => text::minutes($budget), 'heavy' => $heavy,
            ]),
        ];
    }
}
