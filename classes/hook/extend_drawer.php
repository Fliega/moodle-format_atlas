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

namespace format_atlas\hook;

/**
 * Lets other plugins add a part to the side panel of a section.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets plugins add a part to the side panel of a section in Atlas courses')]
#[\core\attribute\tags('course')]
final class extend_drawer {
    /** @var array Parts with title and html. */
    private array $widgets = [];

    /**
     * Describes the section whose panel opens.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param int $userid Person who looks.
     */
    public function __construct(
        /** @var int Course id. */
        public readonly int $courseid,
        /** @var int Section id. */
        public readonly int $sectionid,
        /** @var int Person who looks. */
        public readonly int $userid
    ) {
    }

    /**
     * Adds a part.
     *
     * @param string $title Title as plain text.
     * @param string $html Content; the plugin is responsible for escaping.
     */
    public function add(string $title, string $html): void {
        $this->widgets[] = ['title' => $title, 'html' => $html];
    }

    /**
     * Parts that were added.
     *
     * @return array
     */
    public function get(): array {
        return $this->widgets;
    }
}
