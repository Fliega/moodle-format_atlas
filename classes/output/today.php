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

use context_course;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use format_atlas;
use format_atlas\local\catchup;
use format_atlas\local\credits;
use format_atlas\local\engine\self_healer;
use format_atlas\local\habits;
use format_atlas\local\learner;
use format_atlas\local\refresh;
use format_atlas\local\remediation;
use format_atlas\local\teams;

/**
 * What matters today: a summary after an absence, the brain refresh, the streak, and hints for teachers.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class today implements renderable, templatable {
    /**
     * Creates the overview.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Learner.
     * @param bool $islearner Whether the person who looks learns in this course.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var learner Learner. */
        private readonly learner $learner,
        /** @var bool Whether the person who looks learns in this course. */
        private readonly bool $islearner
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $course = $this->format->get_course();
        $userid = (int) $USER->id;
        $data = $this->islearner ? [
            'catchup' => catchup::export($this->format, $this->learner),
            'due' => min(refresh::ROUND, refresh::due_count($course, $userid)),
            'habits' => habits::export($course, $userid),
            'credit' => $this->credit(),
            'repeat' => remediation::export($this->learner),
        ] : ['hints' => $this->hints($userid)];
        $data['teams'] = teams::export($course, $userid);
        $data['hasteams'] = (bool) $data['teams'];
        $data['haschips'] = $this->islearner && ($data['due'] || $data['credit'] || !empty($data['habits']['hasstreak'])
            || !empty($data['habits']['time']));
        return $data;
    }

    /**
     * Credits earned so far and the day by which they are needed.
     *
     * @return array|null
     */
    private function credit(): ?array {
        $options = $this->format->get_format_options();
        $target = (float) $options['credittarget'];
        if ($target <= 0) {
            return null;
        }
        $earned = 0.0;
        foreach ($this->learner->map['sections'] as $id => $section) {
            $progress = $this->learner->section_progress($id);
            if ($progress['total'] && $progress['done'] === $progress['total']) {
                $earned += $section['credits'];
            }
        }
        $deadline = (int) $options['creditdeadline'];
        $framework = $this->learner->map['framework'];
        return [
            'earned' => format_float($earned, 1, true, true),
            'target' => credits::format($target, $framework),
            'deadline' => $deadline ? userdate($deadline, get_string('strftimedate', 'core_langconfig')) : '',
            'late' => $deadline && $deadline < time() && $earned < $target,
        ];
    }

    /**
     * Sections that learners find too dense, for teachers.
     *
     * @param int $userid Teacher.
     * @return array
     */
    private function hints(int $userid): array {
        $course = $this->format->get_course();
        $context = context_course::instance($course->id);
        if (!has_capability('format/atlas:viewanalytics', $context)) {
            return [];
        }
        $cansplit = has_capability('format/atlas:usepowertools', $context) && has_capability('moodle/course:update', $context)
            && has_capability('moodle/course:manageactivities', $context);
        $hints = [];
        foreach (array_slice(self_healer::hints($course, $userid), 0, 2) as $hint) {
            $section = $this->learner->modinfo->get_section_info_by_id($hint['sectionid']);
            $hints[] = [
                'sectionid' => $hint['sectionid'],
                'text' => get_string('hint_dense', 'format_atlas', (object) [
                    'percent' => $hint['percent'], 'total' => $hint['total'],
                    'section' => $this->format->get_plain_section_name($section),
                ]),
                'cansplit' => $cansplit && $hint['cansplit'],
                'canpin' => $hint['threadid'] && has_capability('format/atlas:resolveqa', $context),
            ];
        }
        return $hints;
    }
}
