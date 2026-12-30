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

use format_atlas;
use format_atlas\local\learner;
use renderable;
use renderer_base;
use templatable;

/**
 * Banner with the one thing that makes sense to do now.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hero implements renderable, templatable {
    /**
     * Creates the banner.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Learner whose progress is shown.
     * @param bool $islearner Whether the person who looks learns in this course.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var learner Learner whose progress is shown. */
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
        $progress = $this->learner->course_progress();
        $cards = new cards($this->format, $this->learner, $output);
        $next = $this->learner->next_activity();
        return [
            'percent' => $progress['percent'],
            'done' => $progress['done'],
            'total' => $progress['total'],
            'tracked' => $progress['total'] > 0,
            'finished' => $progress['total'] > 0 && $progress['done'] === $progress['total'],
            'started' => $progress['done'] > 0,
            'next' => $next ? $cards->activity($next) : null,
            'islearner' => $this->islearner,
        ];
    }
}
