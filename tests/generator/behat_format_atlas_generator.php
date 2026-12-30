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

/**
 * Test data for browser tests.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_atlas_generator extends behat_generator_base {
    /**
     * What can be created.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'rules' => [
                'singular' => 'rule', 'datagenerator' => 'rule', 'required' => ['course', 'source', 'target'],
                'switchids' => ['course' => 'course'],
            ],
            'section details' => [
                'singular' => 'section detail', 'datagenerator' => 'section_detail', 'required' => ['course', 'section'],
                'switchids' => ['course' => 'course'],
            ],
            'questions' => [
                'singular' => 'question', 'datagenerator' => 'question', 'required' => ['course', 'section', 'user', 'title'],
                'switchids' => ['course' => 'course', 'user' => 'userid'],
            ],
        ];
    }
}
