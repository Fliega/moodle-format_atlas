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
use format_atlas;
use format_atlas\local\ai\copilot;
use format_atlas\local\archetype;
use format_atlas\local\comfort;
use format_atlas\local\learner;
use format_atlas\local\lens\focus;
use format_atlas\local\lenses;
use format_atlas\local\people;
use format_atlas\local\preview;
use format_atlas\local\state;
use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Everything around the view of a course: header, banner, choice of views and the dock for teachers.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_page implements renderable, templatable {
    /**
     * Creates the page.
     *
     * @param format_atlas $format Course format.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format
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
        $courseid = (int) $course->id;
        $context = context_course::instance($courseid);
        $options = $this->format->get_format_options();
        $editing = $this->format->show_editor();
        $canpreview = has_capability('format/atlas:viewanalytics', $context);
        $mode = $canpreview ? self::preview_mode(optional_param('atlaspreview', '', PARAM_ALPHA)) : '';
        $learner = $mode ? new preview($courseid, (int) $USER->id, $mode) : learner::for_user($courseid, (int) $USER->id);
        $islearner = people::is_learner($courseid);
        $state = $islearner ? state::visit($courseid, (int) $USER->id) : state::get($courseid, (int) $USER->id);
        $wanted = $mode === 'mobile' ? 'bento' : optional_param('atlaslens', '', PARAM_ALPHANUMEXT);
        $lens = lenses::pick($wanted, (string) $state->active_lens, $options);

        $data = [
            'courseid' => $courseid,
            'editing' => $editing,
            'islearner' => $islearner,
            'userid' => (int) $USER->id,
            'ai' => $islearner && !$editing && copilot::is_available($context),
            'archetype' => archetype::clean((string) $options['archetype']),
            'comfort' => comfort::export(),
            'canpreview' => $canpreview && !$editing,
            'previews' => $this->previews($mode, $lens),
            'preview' => $mode,
            'previewname' => $mode ? get_string('preview_' . $mode, 'format_atlas') : '',
            'previewoff' => $this->url(['atlaslens' => $lens]),
        ];
        $PAGE->requires->js_call_amd('format_atlas/shell', 'init', [$courseid]);
        if ($editing) {
            $data['dock'] = (new dock($this->format))->export_for_template($output);
            return $data;
        }
        return $data + [
            'hero' => (new hero($this->format, $learner, $islearner))->export_for_template($output),
            'today' => (new today($this->format, $learner, $islearner))->export_for_template($output),
            'lenses' => $this->lenses($lens, $options, $mode),
            'lens' => $lens,
            'isfocus' => $lens === 'focus',
            'lenshtml' => self::render_lens($this->format, $learner, $lens, optional_param('atlascm', 0, PARAM_INT), $output),
        ];
    }

    /**
     * HTML of a view.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Learner whose progress is shown.
     * @param string $key View.
     * @param int $cmid Activity for the focus view, 0 for the next one.
     * @param renderer_base $output Renderer.
     * @return string
     */
    public static function render_lens(
        format_atlas $format,
        learner $learner,
        string $key,
        int $cmid,
        renderer_base $output
    ): string {
        $lens = lenses::create($key, $format, $learner);
        if ($lens instanceof focus) {
            $lens->show($cmid);
        }
        return $output->render_from_template($lens->template(), $lens->export($output));
    }

    /**
     * A known kind of invented learner, or an empty text.
     *
     * @param string $mode Value from the address.
     * @return string
     */
    public static function preview_mode(string $mode): string {
        return in_array($mode, preview::MODES, true) ? $mode : '';
    }

    /**
     * Address of the course page.
     *
     * @param array $params Further parameters.
     * @return string
     */
    private function url(array $params): string {
        return (new moodle_url('/course/view.php', ['id' => $this->format->get_courseid()] + $params))->out(false);
    }

    /**
     * Buttons for the views, with those first that suit the kind of institution.
     *
     * @param string $active View that is shown.
     * @param array $options Course settings.
     * @param string $mode Preview, if any.
     * @return array
     */
    private function lenses(string $active, array $options, string $mode): array {
        $all = lenses::all();
        $first = array_flip(archetype::default((string) $options['archetype'], 'featured'));
        $result = [];
        foreach (array_intersect_key($all, $first) + $all as $key => $class) {
            $result[] = [
                'key' => $key,
                'title' => $class::title(),
                'icon' => $class::icon(),
                'active' => $key === $active,
                'url' => $this->url(['atlaslens' => $key] + ($mode ? ['atlaspreview' => $mode] : [])),
            ];
        }
        return $result;
    }

    /**
     * Links to the previews.
     *
     * @param string $active Preview that is shown.
     * @param string $lens View that is shown.
     * @return array
     */
    private function previews(string $active, string $lens): array {
        return array_map(fn(string $mode): array => [
            'label' => get_string('preview_' . $mode, 'format_atlas'),
            'url' => $this->url(['atlaslens' => $lens, 'atlaspreview' => $mode]),
            'active' => $mode === $active,
        ], preview::MODES);
    }
}
