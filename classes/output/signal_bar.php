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

/**
 * Buttons for the short signals: clear, too dense, need an example.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signal_bar {
    /** @var string[] Signals with their icons. */
    public const SIGNALS = ['clear' => 'fa-check', 'dense' => 'fa-weight-hanging', 'need_example' => 'fa-lightbulb'];

    /**
     * Data for the template.
     *
     * @param int $sectionid Section id.
     * @param int $cmid Course module id, 0 for the whole section.
     * @param string $chosen Signal sent before.
     * @return array
     */
    public static function export(int $sectionid, int $cmid, string $chosen = ''): array {
        $buttons = [];
        foreach (self::SIGNALS as $signal => $icon) {
            $buttons[] = [
                'signal' => $signal,
                'icon' => $icon,
                'label' => get_string('signal_' . $signal, 'format_atlas'),
                'active' => $signal === $chosen,
            ];
        }
        return ['sectionid' => $sectionid, 'cmid' => $cmid, 'buttons' => $buttons];
    }
}
