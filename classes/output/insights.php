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

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use format_atlas;
use format_atlas\local\governance\insights as figures;
use format_atlas\local\people;
use format_atlas\local\text;
use moodle_url;

/**
 * Page for teachers: where learners stop and who needs help.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class insights implements renderable, templatable {
    /** @var int Learners per page. */
    private const SIZE = 50;

    /**
     * Creates the page.
     *
     * @param format_atlas $format Course format.
     * @param int $groupid Only this group, 0 for all.
     * @param int $page Number of the page.
     * @param bool $cansend Whether the teacher may send reminders.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var int Only this group, 0 for all. */
        private readonly int $groupid,
        /** @var int Number of the page. */
        private readonly int $page,
        /** @var bool Whether the teacher may send reminders. */
        private readonly bool $cansend
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $PAGE, $USER;
        $course = $this->format->get_course();
        $data = figures::get($course, (int) $USER->id, $this->groupid);
        $learners = $data['learners'];
        uasort(
            $learners,
            fn(array $a, array $b): int => [$b['risk'], $a['percent'], $a['id']] <=> [$a['risk'], $b['percent'], $b['id']]
        );
        $shown = array_slice($learners, $this->page * self::SIZE, self::SIZE, true);
        return [
            'courseid' => (int) $course->id,
            'groups' => $this->groups((int) $USER->id),
            'sections' => $this->sections($data['sections'], count($learners)),
            'people' => $this->people($shown),
            'haspeople' => (bool) $learners,
            'total' => count($learners),
            'atrisk' => count(array_filter($learners, fn(array $one): bool => $one['risk'] >= figures::RISK)),
            'stalled' => count(array_filter($learners, fn(array $one): bool => $one['stalled'])),
            'days' => figures::STALLED_DAYS,
            'average' => $learners ? (int) round(array_sum(array_column($learners, 'percent')) / count($learners)) : 0,
            'cansend' => $this->cansend,
            'nudgetext' => get_string('nudge_default', 'format_atlas'),
            'paging' => $output->paging_bar(count($learners), $this->page, self::SIZE, $PAGE->url),
        ];
    }

    /**
     * Groups that the teacher may choose.
     *
     * @param int $userid Teacher.
     * @return array
     */
    private function groups(int $userid): array {
        $course = $this->format->get_course();
        $own = people::is_limited($course, $userid) ? people::own_groups((int) $course->id, $userid) : null;
        $result = [];
        foreach (groups_get_all_groups($course->id, 0, 0, 'g.*', false, true) as $group) {
            if ($own === null || in_array((int) $group->id, $own, true)) {
                $name = format_string($group->name, true, ['escape' => false]);
                $result[] = ['id' => (int) $group->id, 'name' => $name, 'active' => (int) $group->id === $this->groupid];
            }
        }
        return $result;
    }

    /**
     * Where the learners are.
     *
     * @param array $sections Figures by section.
     * @param int $total Number of learners.
     * @return array
     */
    private function sections(array $sections, int $total): array {
        $modinfo = $this->format->get_modinfo();
        $result = [];
        foreach ($sections as $id => $figures) {
            $section = $modinfo->get_section_info_by_id($id);
            if (!$section) {
                continue;
            }
            $signals = $figures['signals'];
            $stalled = count($figures['stalled']);
            $result[] = [
                'name' => $this->format->get_plain_section_name($section),
                'url' => (new moodle_url('/course/section.php', ['id' => $id]))->out(false),
                'here' => $figures['here'],
                'width' => $total ? (int) round(100 * $figures['here'] / $total) : 0,
                'stalled' => $stalled,
                'stalledwidth' => $figures['here'] ? (int) round(100 * $stalled / $figures['here']) : 0,
                'dense' => $signals && $signals['total'] ? (int) round(100 * $signals['dense'] / $signals['total']) . ' %' : '',
                'signals' => $signals['total'] ?? 0,
            ];
        }
        return $result;
    }

    /**
     * Rows of the table.
     *
     * @param array $learners Figures by learner.
     * @return array
     */
    private function people(array $learners): array {
        global $DB;
        $modinfo = $this->format->get_modinfo();
        $format = get_string('strftimedateshort', 'core_langconfig');
        $users = $learners ? $DB->get_records_list('user', 'id', array_keys($learners)) : [];
        $courseid = (int) $this->format->get_courseid();
        $rows = [];
        foreach ($learners as $id => $learner) {
            $section = $learner['section'] ? $modinfo->get_section_info_by_id($learner['section']) : null;
            $level = $learner['risk'] >= figures::RISK ? 'high' : ($learner['risk'] >= figures::RISK / 2 ? 'medium' : 'low');
            $rows[] = [
                'id' => $id,
                'name' => fullname($users[$id]),
                'url' => (new moodle_url('/user/view.php', ['id' => $id, 'course' => $courseid]))->out(false),
                'percent' => $learner['percent'],
                'section' => $section ? $this->format->get_plain_section_name($section) : get_string(
                    'insights_finished',
                    'format_atlas'
                ),
                'overdue' => $learner['overdue'],
                'grade' => $learner['grade'] === null ? '-' : text::percent($learner['grade']),
                'visit' => $learner['lastvisit'] ? userdate($learner['lastvisit'], $format) : get_string('never'),
                'stalled' => $learner['stalled'],
                'risk' => $learner['risk'],
                'level' => $level,
                'levellabel' => get_string('risk_' . $level, 'format_atlas'),
            ];
        }
        return $rows;
    }
}
