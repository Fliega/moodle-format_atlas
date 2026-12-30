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

use cm_info;
use format_atlas;
use format_atlas\local\features;
use format_atlas\local\learner;
use format_atlas\local\people;
use format_atlas\local\pulse;
use moodle_page;
use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Bar below an activity: the way back to the section, the next step and the signals.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class step_bar implements renderable, templatable {
    /** @var string[] Pages on which nothing may distract. */
    private const QUIET = ['mod-quiz-attempt', 'mod-quiz-summary'];

    /** @var int Seconds after which something no longer counts as just done. */
    private const JUST = 120;

    /**
     * Creates the bar.
     *
     * @param format_atlas $format Course format.
     * @param cm_info $cm Activity.
     */
    private function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var cm_info Activity. */
        private readonly cm_info $cm
    ) {
    }

    /**
     * The bar for a page, or null where it does not belong.
     *
     * @param format_atlas $format Course format.
     * @param moodle_page $page Page.
     * @return self|null
     */
    public static function for_page(format_atlas $format, moodle_page $page): ?self {
        $quiet = in_array($page->pagetype, self::QUIET, true)
            || in_array($page->pagelayout, ['secure', 'popup', 'embedded', 'print', 'maintenance'], true);
        $ispath = $page->has_set_url() && preg_match('~^/mod/[a-z0-9]+/view\.php$~', $page->url->get_path(false));
        if ($quiet || !$page->cm || !$ispath || !isloggedin() || isguestuser()) {
            return null;
        }
        $modinfo = $format->get_modinfo();
        $cm = $modinfo->cms[$page->cm->id] ?? null;
        $map = learner::for_user((int) $format->get_courseid(), (int) $modinfo->get_user_id())->map;
        return $cm && isset($map['sections'][$map['cms'][(int) $cm->id]['sectionid'] ?? 0]) ? new self($format, $cm) : null;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $PAGE, $USER;
        $courseid = (int) $this->format->get_courseid();
        $learner = learner::for_user($courseid, (int) $USER->id);
        $cmid = (int) $this->cm->id;
        $sectionid = $learner->map['cms'][$cmid]['sectionid'];
        $section = $learner->modinfo->get_section_info_by_id($sectionid);
        $islearner = people::is_learner($courseid);
        $next = $learner->next_activity($cmid);
        $PAGE->requires->js_call_amd('format_atlas/shell', 'init', [$courseid]);
        return [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'sectionid' => $sectionid,
            'islearner' => $islearner,
            'sectionname' => $this->format->get_plain_section_name($section),
            'sectionurl' => (new moodle_url('/course/section.php', ['id' => $sectionid]))->out(false),
            'next' => $next ? (new cards($this->format, $learner, $output))->activity($next) : null,
            'justdone' => $islearner && $learner->done_time($cmid) > time() - self::JUST,
            'signals' => $islearner && features::on($courseid, 'showpulse')
                ? signal_bar::export($sectionid, $cmid, pulse::chosen($sectionid, $cmid, (int) $USER->id))
                : null,
        ];
    }
}
