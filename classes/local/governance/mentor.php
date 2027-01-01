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

namespace format_atlas\local\governance;

use context_user;

/**
 * Who may see the summary of a person: guardians, advisers and line managers with a role in the context of that person.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mentor {
    /** @var string Capability. */
    public const CAPABILITY = 'format/atlas:viewmentorportal';

    /** @var int People listed at most. */
    private const LIMIT = 200;

    /**
     * Whether the person who is signed in may see the summary of somebody.
     *
     * @param int $userid Person.
     * @return bool
     */
    public static function can_view(int $userid): bool {
        $context = context_user::instance($userid, IGNORE_MISSING);
        return $context && !isguestuser($userid) && has_capability(self::CAPABILITY, $context);
    }

    /**
     * People for whom somebody has a role of their own, for example a parent for a child.
     *
     * @param int $mentorid Guardian, adviser or manager.
     * @return \stdClass[] Users by id.
     */
    public static function supervised(int $mentorid): array {
        global $DB;
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT DISTINCT u.id, {$fields}
                  FROM {role_assignments} ra
                  JOIN {context} c ON c.id = ra.contextid AND c.contextlevel = :level
                  JOIN {user} u ON u.id = c.instanceid
                 WHERE ra.userid = :mentorid AND u.id <> :self AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";
        $params = ['level' => CONTEXT_USER, 'mentorid' => $mentorid, 'self' => $mentorid];
        return array_filter(
            $DB->get_records_sql($sql, $params, 0, self::LIMIT),
            fn(\stdClass $user): bool => has_capability(self::CAPABILITY, context_user::instance($user->id), $mentorid)
        );
    }

    /**
     * Whether somebody supervises anyone.
     *
     * @param int $mentorid Person.
     * @return bool
     */
    public static function supervises_anyone(int $mentorid): bool {
        return (bool) self::supervised($mentorid);
    }

    /**
     * Refuses the page to everybody who has no use for it.
     *
     * Without a learner it is the list of people in somebody's care. It opens for those who look after at least one person, and
     * for managers, whose right counts for everybody. An empty list would look like a fault to all others.
     *
     * @param int $userid Learner, 0 for the list.
     * @return void
     * @throws \required_capability_exception
     */
    public static function require_page(int $userid): void {
        global $USER;
        $system = \context_system::instance();
        $allowed = $userid
            ? self::can_view($userid)
            : has_capability(self::CAPABILITY, $system) || self::supervises_anyone((int) $USER->id);
        if (!$allowed) {
            throw new \required_capability_exception($system, self::CAPABILITY, 'nopermissions', '');
        }
    }
}
