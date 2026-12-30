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

namespace format_atlas\local\lens;

use cm_info;
use format_atlas\local\reader;
use format_atlas\local\text;
use renderer_base;

/**
 * One activity at a time, with the study timer and the next step.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class focus extends lens {
    /** @var int Activity to show, 0 for the next one. */
    private int $cmid = 0;

    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_focus', 'format_atlas');
    }

    /**
     * Icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-bullseye';
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/focus';
    }

    /**
     * Chooses the activity to show.
     *
     * @param int $cmid Course module id.
     */
    public function show(int $cmid): void {
        $this->cmid = $cmid;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $cm = $this->current();
        if (!$cm) {
            $progress = $this->learner->course_progress();
            return [
                'nothing' => true,
                'empty' => !$progress['total'],
                'alldone' => $progress['total'] > 0 && $progress['done'] === $progress['total'],
            ];
        }
        $cards = $this->cards($output);
        $sectionid = $this->learner->map['cms'][(int) $cm->id]['sectionid'];
        $steps = [];
        foreach ($cards->activities($sectionid) as $step) {
            $steps[] = $step + ['iscurrent' => $step['id'] === (int) $cm->id];
        }
        $next = $this->learner->next_activity((int) $cm->id);
        $section = $this->learner->modinfo->get_section_info_by_id($sectionid);
        $info = $this->learner->map['cms'][(int) $cm->id];
        $manual = (int) $cm->completion === COMPLETION_TRACKING_MANUAL;
        return [
            'current' => $cards->activity($cm),
            'sectionid' => $sectionid,
            'sectionname' => $section ? $this->format->get_plain_section_name($section) : '',
            'sectionurl' => (new \moodle_url('/course/section.php', ['id' => $sectionid]))->out(false),
            'steps' => $steps,
            'content' => reader::content($cm),
            'description' => reader::description($cm),
            'minutes' => text::minutes($info['minutes']),
            'canmark' => $manual && isloggedin() && !isguestuser(),
            'next' => $next ? $cards->activity($next) : null,
            'progress' => $this->learner->section_progress($sectionid),
        ];
    }

    /**
     * The activity to show.
     *
     * @return cm_info|null
     */
    private function current(): ?cm_info {
        $cm = $this->cmid ? ($this->learner->modinfo->cms[$this->cmid] ?? null) : null;
        $known = $cm && isset($this->learner->map['cms'][$this->cmid]);
        if ($known && $cm->uservisible && $cm->url && (int) $cm->sectionnum) {
            return $cm;
        }
        $next = $this->learner->next_activity();
        if ($next) {
            return $next;
        }
        foreach (array_keys($this->learner->map['sections']) as $sectionid) {
            foreach ($this->learner->cms($sectionid) as $candidate) {
                $progress = $this->learner->course_progress();
                if ($candidate->uservisible && $candidate->url && !$progress['total']) {
                    return $candidate;
                }
            }
        }
        return null;
    }
}
