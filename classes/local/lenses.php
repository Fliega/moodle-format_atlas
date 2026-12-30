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

use format_atlas\hook\register_lenses;
use format_atlas\local\lens\lens;

/**
 * The views of a course.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lenses {
    /** @var string[] Views of this plugin. */
    private const OWN = ['bento', 'syllabus', 'timeline', 'focus', 'skilltree', 'concepts'];

    /** @var string[]|null Class names by key. */
    private static ?array $classes = null;

    /**
     * Class names of all views.
     *
     * @return string[] By key.
     */
    public static function all(): array {
        if (self::$classes === null) {
            self::$classes = [];
            foreach (self::OWN as $key) {
                self::$classes[$key] = "format_atlas\\local\\lens\\{$key}";
            }
            $hook = new register_lenses();
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$classes += $hook->get();
        }
        return self::$classes;
    }

    /**
     * Views with their names.
     *
     * @return string[]
     */
    public static function menu(): array {
        return array_map(fn(string $class): string => $class::title(), self::all());
    }

    /**
     * The view to show: the wanted one, the one used last, the one of the course or the one of the archetype.
     *
     * @param string $wanted View asked for.
     * @param string $last View used last.
     * @param array $options Course settings.
     * @return string
     */
    public static function pick(string $wanted, string $last, array $options): string {
        $all = self::all();
        foreach ([$wanted, $last, (string) ($options['defaultlens'] ?? '')] as $key) {
            if ($key !== '' && isset($all[$key])) {
                return $key;
            }
        }
        return archetype::default((string) ($options['archetype'] ?? ''), 'lens');
    }

    /**
     * Creates a view.
     *
     * @param string $key Key.
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner whose progress is shown.
     * @return lens
     */
    public static function create(string $key, \format_atlas $format, learner $learner): lens {
        $classes = self::all();
        if (!isset($classes[$key])) {
            throw new \invalid_parameter_exception('Unknown view');
        }
        return new $classes[$key]($format, $learner);
    }
}
