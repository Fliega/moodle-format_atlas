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

use cm_info;
use context_module;

/**
 * Shows the content of a page directly in the focus view, with the same rights and events as the page itself.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reader {
    /**
     * Content of an activity that can be read in place. Only pages can; everything else opens as usual.
     *
     * @param cm_info $cm Course module.
     * @return string HTML, empty when the activity has to be opened.
     */
    public static function content(cm_info $cm): string {
        global $DB;
        $context = context_module::instance($cm->id);
        if ($cm->modname !== 'page' || !$cm->uservisible || !has_capability('mod/page:view', $context)) {
            return '';
        }
        $page = $DB->get_record('page', ['id' => $cm->instance]);
        if (!$page) {
            return '';
        }
        $content = file_rewrite_pluginfile_urls(
            $page->content,
            'pluginfile.php',
            $context->id,
            'mod_page',
            'content',
            $page->revision
        );
        return format_text($content, $page->contentformat, ['noclean' => true, 'overflowdiv' => true, 'context' => $context]);
    }

    /**
     * Notes that a person has read a page in the focus view, as opening it would.
     *
     * @param \stdClass $course Course.
     * @param cm_info $cm Course module.
     */
    public static function viewed(\stdClass $course, cm_info $cm): void {
        global $CFG, $DB;
        if ($cm->modname !== 'page') {
            return;
        }
        require_once($CFG->dirroot . '/mod/page/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
        page_view($page, $course, $cm, context_module::instance($cm->id));
    }

    /**
     * Description of an activity, if its settings show it on the course page.
     *
     * @param cm_info $cm Course module.
     * @return string HTML.
     */
    public static function description(cm_info $cm): string {
        return $cm->showdescription ? (string) $cm->get_formatted_content(['overflowdiv' => true, 'noclean' => true]) : '';
    }
}
