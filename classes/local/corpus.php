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

/**
 * Study pack: the texts that teachers have released for it, as one Markdown document for learners and their own tools.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class corpus {
    /** @var string[] Kinds of activities whose texts can be part of it. */
    public const KINDS = ['page', 'book', 'label'];

    /**
     * Activities in the study pack that a person can open.
     *
     * @param learner $learner Person.
     * @return cm_info[] By course module id, in the order of the course.
     */
    public static function cms(learner $learner): array {
        $result = [];
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            foreach ($learner->cms($sectionid) as $cmid => $cm) {
                if ($learner->map['cms'][$cmid]['corpus'] && $cm->uservisible && in_array($cm->modname, self::KINDS, true)) {
                    $result[$cmid] = $cm;
                }
            }
        }
        return $result;
    }

    /**
     * The document.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Person.
     * @return string Markdown.
     */
    public static function markdown(\format_atlas $format, learner $learner): string {
        $course = $format->get_course();
        $lines = ['# ' . format_string($course->fullname, true, ['escape' => false]), ''];
        $lines[] = get_string('corpus_source', 'format_atlas', userdate(time(), get_string('strftimedate', 'langconfig')));
        $sectionid = 0;
        foreach (self::cms($learner) as $cmid => $cm) {
            $own = $learner->map['cms'][$cmid]['sectionid'];
            if ($own !== $sectionid) {
                $sectionid = $own;
                $section = $learner->modinfo->get_section_info_by_id($sectionid);
                array_push($lines, '', '## ' . $format->get_plain_section_name($section));
            }
            array_push($lines, '', '### ' . $cm->get_formatted_name(['escape' => false]));
            if ($cm->url) {
                $lines[] = get_string('corpus_link', 'format_atlas', $cm->url->out(false));
            }
            array_push($lines, '', self::content($cm));
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Text of an activity as Markdown.
     *
     * @param cm_info $cm Course module.
     * @return string
     */
    private static function content(cm_info $cm): string {
        global $DB;
        $parts = [];
        if ($cm->modname === 'book') {
            $chapters = $DB->get_records(
                'book_chapters',
                ['bookid' => $cm->instance, 'hidden' => 0],
                'pagenum',
                'id, title, content'
            );
            foreach ($chapters as $chapter) {
                $parts[] = '#### ' . format_string($chapter->title, true, ['context' => $cm->context, 'escape' => false]);
                $parts[] = self::to_markdown((string) $chapter->content);
            }
        } else {
            $column = $cm->modname === 'page' ? 'content' : 'intro';
            $parts[] = self::to_markdown((string) $DB->get_field($cm->modname, $column, ['id' => $cm->instance]));
        }
        return implode("\n\n", $parts);
    }

    /**
     * Simple HTML as Markdown: headings, lists, emphasis and links.
     *
     * @param string $html HTML.
     * @return string
     */
    public static function to_markdown(string $html): string {
        $html = clean_text($html, FORMAT_HTML);
        $rules = [
            '~<h[1-6]\b[^>]*>(.*?)</h[1-6]>~is' => "\n\n#### $1\n\n",
            '~<(?:strong|b)\b[^>]*>(.*?)</(?:strong|b)>~is' => '**$1**',
            '~<(?:em|i)\b[^>]*>(.*?)</(?:em|i)>~is' => '*$1*',
            '~<a\b[^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>~is' => '[$2]($1)',
            '~<li\b[^>]*>~i' => "\n- ",
            '~<br\b[^>]*>~i' => "\n",
            '~</(?:p|div|ul|ol|table|tr|blockquote|pre)>~i' => "\n\n",
            '~</t[dh]>~i' => ' | ',
        ];
        $html = preg_replace(array_keys($rules), array_values($rules), $html) ?? '';
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $plain = preg_replace(['/[ \t\x{a0}]+/u', '/ *\n */', '/\n{3,}/'], [' ', "\n", "\n\n"], $plain) ?? '';
        return trim($plain);
    }
}
