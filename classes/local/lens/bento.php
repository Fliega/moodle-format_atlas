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

use renderer_base;

/**
 * Cards of the sections with cover, progress, workload and activities.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bento extends lens {
    /** @var int Activities shown on a card. */
    private const LIMIT = 5;

    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_bento', 'format_atlas');
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/bento';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $cards = $this->cards($output)->all(self::LIMIT);
        return ['cards' => $cards, 'hascards' => (bool) $cards];
    }
}
