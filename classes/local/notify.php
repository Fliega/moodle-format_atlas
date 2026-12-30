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

use core\message\message;
use moodle_url;
use stdClass;

/**
 * Notifications of the format. People choose in their Moodle settings how they receive them.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notify {
    /**
     * Sends a notification. Subject and text are written in the language of the person who receives it.
     *
     * @param string $name Kind of notification.
     * @param stdClass $course Course.
     * @param int $fromid Sender, 0 for the system.
     * @param int $toid Recipient.
     * @param string $key Beginning of the language strings.
     * @param array $a Values for the strings as plain text.
     * @param moodle_url $url Page.
     */
    public static function send(
        string $name,
        stdClass $course,
        int $fromid,
        int $toid,
        string $key,
        array $a,
        moodle_url $url
    ): void {
        $to = \core_user::get_user($toid);
        if (!$to || $to->deleted || $to->suspended) {
            return;
        }
        $a['course'] = format_string($course->fullname, true, [
            'context' => \context_course::instance($course->id), 'escape' => false,
        ]);
        $manager = get_string_manager();
        $language = $to->lang ?: null;
        $text = $manager->get_string($key . '_text', 'format_atlas', (object) $a, $language);
        $message = new message();
        $message->component = 'format_atlas';
        $message->name = $name;
        $message->courseid = $course->id;
        $message->userfrom = $fromid ? \core_user::get_user($fromid) : \core_user::get_noreply_user();
        $message->userto = $to;
        $message->subject = $manager->get_string($key . '_subject', 'format_atlas', (object) $a, $language);
        $message->fullmessage = $text . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false) . \html_writer::tag(
            'p',
            \html_writer::link($url, s($a['course']))
        );
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $a['course'];
        message_send($message);
    }

    /**
     * Tells a teacher about a new question.
     *
     * @param stdClass $course Course.
     * @param \section_info $section Section.
     * @param stdClass $thread Question.
     */
    public static function question(stdClass $course, \section_info $section, stdClass $thread): void {
        $url = new moodle_url('/course/view.php', ['id' => $course->id, 'atlasdrawer' => $section->id]);
        self::send('question', $course, (int) $thread->userid, (int) $thread->assigned_taid, 'message_question', [
            'section' => \core_courseformat\base::instance($course)->get_plain_section_name($section), 'question' => $thread->title,
        ], $url);
    }

    /**
     * Tells a learner about the answer.
     *
     * @param stdClass $course Course.
     * @param stdClass $thread Question.
     * @param int $fromid Teacher.
     */
    public static function answer(stdClass $course, stdClass $thread, int $fromid): void {
        $url = new moodle_url('/course/view.php', ['id' => $course->id, 'atlasdrawer' => $thread->sectionid]);
        self::send('answer', $course, $fromid, (int) $thread->userid, 'message_answer', ['question' => $thread->title], $url);
    }
}
