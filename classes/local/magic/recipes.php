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

namespace format_atlas\local\magic;

use format_atlas\local\section_meta;
use stdClass;

/**
 * Ready-made sequences of activities for a section.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recipes {
    /** @var array Role of the section and activities as kind and minutes. Names and instructions are language strings. */
    private const RECIPES = [
        'flipped' => ['practice', [['page', 20], ['quiz', 10], ['forum', 15], ['assign', 45]]],
        'lecture' => ['lecture', [['page', 15], ['page', 45], ['quiz', 15], ['forum', 10]]],
        'seminar' => ['seminar', [['page', 40], ['forum', 30], ['assign', 60]]],
        'lab' => ['lab', [['page', 15], ['quiz', 10], ['assign', 90]]],
        'sop' => ['policy', [['page', 15], ['page', 10], ['quiz', 10]]],
    ];

    /**
     * Recipes with what they create.
     *
     * @return array List of key, name, hint and steps.
     */
    public static function all(): array {
        $result = [];
        foreach (self::RECIPES as $key => [, $steps]) {
            $names = [];
            foreach (array_keys($steps) as $i) {
                $names[] = get_string("recipe_{$key}_" . ($i + 1), 'format_atlas');
            }
            $result[$key] = ['key' => $key, 'name' => get_string('recipe_' . $key, 'format_atlas'), 'steps' => $names];
        }
        return $result;
    }

    /**
     * Adds the activities of a recipe to a section.
     *
     * @param stdClass $course Course.
     * @param \section_info $section Section.
     * @param string $key Recipe.
     * @return int[] Ids of the new course modules.
     */
    public static function apply(stdClass $course, \section_info $section, string $key): array {
        if (!isset(self::RECIPES[$key])) {
            throw new \invalid_parameter_exception('Unknown recipe');
        }
        [$role, $steps] = self::RECIPES[$key];
        $created = [];
        foreach ($steps as $i => [$modname, $minutes]) {
            $id = "recipe_{$key}_" . ($i + 1);
            $cmid = activity_factory::create(
                $course,
                (int) $section->section,
                $modname,
                get_string($id, 'format_atlas'),
                get_string($id . '_text', 'format_atlas')
            );
            if ($cmid) {
                section_meta::save_cm((int) $course->id, $cmid, ['estimated_minutes' => $minutes]);
                $created[] = $cmid;
            }
        }
        if (section_meta::get((int) $section->id)->archetype_role === '') {
            section_meta::save((int) $course->id, (int) $section->id, ['archetype_role' => $role]);
        }
        return $created;
    }
}
