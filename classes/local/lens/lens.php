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

use context_course;
use format_atlas;
use format_atlas\local\learner;
use format_atlas\output\cards;
use renderer_base;

/**
 * A view of a course. Other plugins add their own through the hook register_lenses.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class lens {
    /** @var context_course Course context. */
    protected readonly context_course $context;

    /**
     * Creates the view.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Learner whose progress is shown.
     */
    final public function __construct(
        /** @var format_atlas Course format. */
        protected readonly format_atlas $format,
        /** @var learner Learner whose progress is shown. */
        protected readonly learner $learner
    ) {
        $this->context = context_course::instance($format->get_courseid());
    }

    /**
     * Name of the view.
     *
     * @return string
     */
    abstract public static function title(): string;

    /**
     * Template of the view.
     *
     * @return string
     */
    abstract public function template(): string;

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    abstract public function export(renderer_base $output): array;

    /**
     * Font Awesome icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-table-cells-large';
    }

    /**
     * Prepares cards of the sections.
     *
     * @param renderer_base $output Renderer.
     * @return cards
     */
    protected function cards(renderer_base $output): cards {
        return new cards($this->format, $this->learner, $output);
    }
}
