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

use format_atlas\local\lens\lens;

/**
 * Lets other plugins add views to Atlas courses.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets plugins add views to courses that use the Atlas format')]
#[\core\attribute\tags('course')]
final class register_lenses {
    /** @var string[] Class names by key. */
    private array $lenses = [];

    /**
     * Adds a view.
     *
     * @param string $key Short key that starts with the component name of the plugin.
     * @param string $classname Class that extends \format_atlas\local\lens\lens.
     */
    public function add(string $key, string $classname): void {
        if (preg_match('/^[a-z][a-z0-9_]{2,29}$/', $key) && is_subclass_of($classname, lens::class)) {
            $this->lenses[$key] = $classname;
        } else {
            debugging("format_atlas: view '{$key}' was not added, check its key and class.", DEBUG_DEVELOPER);
        }
    }

    /**
     * Views that were added.
     *
     * @return string[]
     */
    public function get(): array {
        return $this->lenses;
    }
}
