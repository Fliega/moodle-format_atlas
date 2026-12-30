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
 * Start of every page of the format: login, right and layout in one place.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /**
     * Opens a page of a course. Stops when the person may not see it or the course uses another format.
     *
     * @param string $key Page, which is also the name of the file.
     * @param string $capability Right that is needed, empty for learners of the course.
     * @param array $params Further parameters of the address.
     * @return array Course format and context.
     */
    public static function open(string $key, string $capability, array $params = []): array {
        global $PAGE;
        $course = get_course(required_param('id', PARAM_INT));
        require_login($course);
        $context = context_course::instance($course->id);
        $format = \core_courseformat\base::instance($course);
        if ($format->get_format() !== 'atlas') {
            throw new \moodle_exception('error_notatlas', 'format_atlas');
        }
        if ($capability !== '') {
            require_capability($capability, $context);
        } else if (!people::is_learner((int) $course->id)) {
            throw new \moodle_exception(
                'error_learnersonly',
                'format_atlas',
                new moodle_url('/course/view.php', ['id' => $course->id])
            );
        }
        $title = get_string('page_' . $key, 'format_atlas');
        $PAGE->set_url(new moodle_url("/course/format/atlas/{$key}.php", ['id' => $course->id] + $params));
        $PAGE->set_context($context);
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title($title . ' - ' . format_string($course->fullname));
        $PAGE->set_heading(format_string($course->fullname));
        $PAGE->navbar->add($title);
        $PAGE->add_body_class('limitedwidth');
        return [$format, $context];
    }

    /**
     * Prints a page from a template.
     *
     * @param string $key Page, which is also the name of the template.
     * @param array $data Data for the template.
     * @param string $before HTML above it, for example a form.
     */
    public static function show(string $key, array $data, string $before = ''): void {
        global $OUTPUT, $PAGE;
        $data += [
            'title' => get_string('page_' . $key, 'format_atlas'),
            'comfort' => comfort::export(),
            'sesskey' => sesskey(),
            'action' => $PAGE->url->out(false),
        ];
        echo $OUTPUT->header();
        echo $OUTPUT->render_from_template('format_atlas/pages/' . $key, $data + ['before' => $before]);
        echo $OUTPUT->footer();
    }
}
