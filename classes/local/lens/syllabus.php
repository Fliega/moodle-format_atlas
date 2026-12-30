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

namespace format_atlas\local\lens;

use format_atlas\local\credits;
use format_atlas\local\engine\whatif_simulator;
use format_atlas\local\text;
use renderer_base;

/**
 * Table with outcomes, credits, weights and dates, and the grade calculator.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class syllabus extends lens {
    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_syllabus', 'format_atlas');
    }

    /**
     * Icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-table-list';
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/syllabus';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $map = $this->learner->map;
        $rows = $this->cards($output)->all(0);
        foreach ($rows as &$row) {
            $row['works'] = array_values(array_filter($row['cms'], fn(array $cm): bool => $cm['hasshare'] || $cm['hasdue']));
            $row['haswork'] = $row['works'] || $row['hasshare'];
        }
        unset($row);
        $simulator = whatif_simulator::for_learner($this->learner);
        return [
            'rows' => $rows,
            'hascards' => (bool) $rows,
            'totalminutes' => text::minutes((int) $map['minutes']),
            'totalcredits' => credits::format((float) $map['credits'], $map['framework']),
            'whatif' => $simulator->export(),
            'pace' => $simulator->pace(),
        ];
    }
}
