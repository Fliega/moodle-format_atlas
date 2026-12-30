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

/**
 * Decides whose data a person may see. With separate groups, only people of the own groups.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class people {
    /** @var int Smallest group for which figures are shown. */
    public const MINIMUM = 5;

    /** @var int Filed under this by people in no group, while groups are separate. Only the author and teachers read it. */
    public const NO_GROUP = -1;

    /** @var int Matches no stored group, not even the one above. */
    private const NOBODY = -2;

    /**
     * Whether a person is limited to the own groups.
     *
     * @param \stdClass $course Course.
     * @param int $userid Person.
     * @return bool
     */
    public static function is_limited(\stdClass $course, int $userid): bool {
        return groups_get_course_groupmode($course) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', context_course::instance($course->id), $userid);
    }

    /**
     * Groups of a person that count for sharing.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return int[]
     */
    public static function own_groups(int $courseid, int $userid): array {
        $groups = groups_get_all_groups($courseid, $userid, 0, 'g.*', false, true);
        return array_map('intval', array_keys($groups ?: []));
    }

    /**
     * Learners of a course that a person may see: active enrolment and the right to take part.
     *
     * @param \stdClass $course Course.
     * @param int $viewerid Person who looks.
     * @param int $groupid Only this group, 0 for all.
     * @return int[]
     */
    public static function learners(\stdClass $course, int $viewerid, int $groupid = 0): array {
        global $DB;
        $context = context_course::instance($course->id);
        $groups = $groupid ? [$groupid] : [];
        if (self::is_limited($course, $viewerid)) {
            $own = self::own_groups((int) $course->id, $viewerid);
            $groups = $groups ? array_values(array_intersect($groups, $own)) : $own;
            if (!$groups) {
                // In no group means nobody.
                return [];
            }
        }
        [$sql, $params] = get_enrolled_sql($context, 'format/atlas:participate', $groups, true);
        return array_map('intval', $DB->get_fieldset_sql("SELECT u.id FROM ({$sql}) u ORDER BY u.id", $params));
    }

    /**
     * Whether a person may see the data of a learner in a course.
     *
     * @param \stdClass $course Course.
     * @param int $viewerid Person who looks.
     * @param int $learnerid Learner.
     * @return bool
     */
    public static function can_see(\stdClass $course, int $viewerid, int $learnerid): bool {
        return in_array($learnerid, self::learners($course, $viewerid), true);
    }

    /**
     * Condition for rows that carry a group: everything, or the own groups and rows for all.
     *
     * @param \stdClass $course Course.
     * @param int $userid Person.
     * @param string $column Column with the group id.
     * @return array SQL and named parameters.
     */
    public static function group_condition(\stdClass $course, int $userid, string $column): array {
        global $DB;
        if (!self::is_limited($course, $userid)) {
            return ['1 = 1', []];
        }
        $own = self::own_groups((int) $course->id, $userid);
        return $DB->get_in_or_equal($own ?: [self::NOBODY], SQL_PARAMS_NAMED, 'grp');
    }

    /**
     * Group under which something new of a person is filed: 0 unless groups are separate.
     *
     * @param \stdClass $course Course.
     * @param int $userid Person.
     * @return int
     */
    public static function filing_group(\stdClass $course, int $userid): int {
        if (groups_get_course_groupmode($course) != SEPARATEGROUPS) {
            return 0;
        }
        $own = self::own_groups((int) $course->id, $userid);
        return $own ? min($own) : self::NO_GROUP;
    }

    /**
     * Whether a person takes part as a learner: enrolled at present and with the right.
     *
     * @param int $courseid Course id.
     * @param int $userid Person, 0 for the one signed in.
     * @return bool
     */
    public static function is_learner(int $courseid, int $userid = 0): bool {
        global $USER;
        $context = context_course::instance($courseid);
        return is_enrolled($context, $userid ?: (int) $USER->id, 'format/atlas:participate', true);
    }
}
