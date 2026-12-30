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
use format_atlas\hook\extend_drawer;
use format_atlas\local\features;
use format_atlas\local\governance\signoff;
use format_atlas\local\learner;
use format_atlas\local\live;
use format_atlas\local\people;
use format_atlas\local\pods;
use format_atlas\local\presence;
use format_atlas\local\pulse;
use format_atlas\local\qa;
use format_atlas\local\refresh;
use section_info;

/**
 * Side panel of a section: questions, study pod, practice, credits and skills.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class drawer implements renderable, templatable {
    /**
     * Creates the panel.
     *
     * @param format_atlas $format Course format.
     * @param section_info $section Section.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var section_info Section. */
        private readonly section_info $section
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
        $courseid = (int) $course->id;
        $sectionid = (int) $this->section->id;
        $userid = (int) $USER->id;
        $learner = learner::for_user($courseid, $userid);
        $islearner = people::is_learner($courseid);
        $context = context_course::instance($courseid);
        $data = [
            'courseid' => $courseid,
            'sectionid' => $sectionid,
            'name' => $this->format->get_plain_section_name($this->section),
            'islearner' => $islearner,
            'hasqa' => features::on($course, 'showqa'),
            'haspods' => $islearner && features::on($course, 'showpods'),
            'widgets' => $this->widgets($userid),
        ];
        if (isset($learner->map['sections'][$sectionid])) {
            $data['card'] = (new cards($this->format, $learner, $output))->section($this->section, 1);
            $data['skills'] = array_map(fn(array $skill): array => $skill + [
                'frameworkname' => $skill['framework'] === 'own' ? '' : get_string('skill_' . $skill['framework'], 'format_atlas'),
            ], $learner->map['sections'][$sectionid]['skills']);
            $data['hasskills'] = (bool) $data['skills'];
        }
        if ($data['hasqa']) {
            $data['threads'] = qa::export($course, $sectionid, $userid);
            $data['hasthreads'] = (bool) $data['threads'];
            $data['canresolve'] = has_capability('format/atlas:resolveqa', $context);
        }
        if ($data['haspods']) {
            $data['pod'] = pods::export($course, $sectionid, $userid);
        }
        if ($islearner) {
            $data['live'] = live::export($courseid, $sectionid, $userid);
            $data['signoff'] = signoff::export($courseid, $sectionid, $userid);
            $data['presence'] = presence::export($course, $sectionid, $userid);
            if (features::on($course, 'showpulse')) {
                $data['signals'] = signal_bar::export($sectionid, 0, pulse::chosen($sectionid, 0, $userid));
            }
            if (features::on($course, 'showhabits')) {
                $data['due'] = count(refresh::due($courseid, $userid, refresh::ROUND, $sectionid));
            }
        }
        return $data;
    }

    /**
     * Parts that other plugins add.
     *
     * @param int $userid Person.
     * @return array
     */
    private function widgets(int $userid): array {
        $hook = new extend_drawer((int) $this->format->get_courseid(), (int) $this->section->id, $userid);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        return $hook->get();
    }
}
