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

use context_course;
use moodle_url;

/**
 * The pages of the format and who may open them. Used by the navigation, the dock and the command search.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages {
    /** @var array Capability and icon by page. An empty capability means that learners open it. */
    private const PAGES = [
        'recap' => ['', 'i/star'],
        'record' => ['', 'i/badge'],
        'feed' => ['', 'i/calendar'],
        'corpus' => ['', 'i/files'],
        'insights' => ['format/atlas:viewanalytics', 'i/stats'],
        'preflight' => ['format/atlas:usepowertools', 'i/checked'],
        'rollover' => ['format/atlas:usepowertools', 'i/reload'],
        'blueprint' => ['format/atlas:manageblueprint', 'i/lock'],
        'audit' => ['format/atlas:manageblueprint', 'i/report'],
    ];

    /**
     * Pages of a course that the person who is signed in may open.
     *
     * @param \stdClass $course Course.
     * @param context_course $context Course context.
     * @return array label, url and icon by page.
     */
    public static function for_course(\stdClass $course, context_course $context): array {
        $result = [];
        $islearner = people::is_learner((int) $course->id);
        foreach (self::PAGES as $key => [$capability, $icon]) {
            if ($capability === '' ? !$islearner : !has_capability($capability, $context)) {
                continue;
            }
            if (!self::is_useful($key, $course)) {
                continue;
            }
            $result[$key] = [
                'key' => $key,
                'label' => get_string('page_' . $key, 'format_atlas'),
                'url' => new moodle_url("/course/format/atlas/{$key}.php", ['id' => $course->id]),
                'icon' => $icon,
            ];
        }
        return $result;
    }

    /**
     * Whether a page has something to show in a course.
     *
     * @param string $key Page.
     * @param \stdClass $course Course.
     * @return bool
     */
    private static function is_useful(string $key, \stdClass $course): bool {
        if ($key === 'audit') {
            return features::on($course, 'auditlog');
        }
        if ($key === 'recap') {
            return features::on($course, 'showhabits');
        }
        if ($key === 'corpus') {
            return in_array(true, array_column(course_map::get((int) $course->id)['cms'], 'corpus'), true);
        }
        return true;
    }
}
