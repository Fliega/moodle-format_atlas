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

namespace format_atlas\local\magic;

use stdClass;

/**
 * Creates activities with the default settings of the site, as if a teacher had filled in the name only.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_factory {
    /** @var string[] Kinds that can be created. */
    public const KINDS = ['page', 'quiz', 'assign', 'forum', 'url'];

    /**
     * Whether the person may add a kind of activity to a course.
     *
     * @param stdClass $course Course.
     * @param string $modname Kind.
     * @return bool
     */
    public static function can_create(stdClass $course, string $modname): bool {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        return in_array($modname, self::KINDS, true)
            && \core_component::get_component_directory('mod_' . $modname)
            && course_allowed_module($course, $modname)
            && has_capability('moodle/course:manageactivities', \context_course::instance($course->id));
    }

    /**
     * Creates an activity.
     *
     * @param stdClass $course Course.
     * @param int $sectionnum Number of the section.
     * @param string $modname Kind; a kind that is not allowed becomes a page.
     * @param string $name Name as plain text.
     * @param string $text Instructions as plain text.
     * @param string $url Address for links.
     * @return int Course module id, 0 when nothing could be created.
     */
    public static function create(
        stdClass $course,
        int $sectionnum,
        string $modname,
        string $name,
        string $text = '',
        string $url = ''
    ): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        if ($modname === 'url' && $url === '') {
            $modname = 'page';
        }
        if (!self::can_create($course, $modname)) {
            if ($modname === 'page' || !self::can_create($course, 'page')) {
                return 0;
            }
            $modname = 'page';
        }
        [, , , , $data] = prepare_new_moduleinfo_data($course, $modname, $sectionnum);
        $html = text_to_html(s($text), false);
        $data->name = $name;
        $data->introeditor = ['text' => $modname === 'page' ? '' : $html, 'format' => FORMAT_HTML, 'itemid' => 0];
        $data->cmidnumber = '';
        $data->showdescription = 0;
        foreach (self::settings($modname, $html, $url) as $key => $value) {
            $data->$key = $value;
        }
        self::track($course, $data, $modname);
        return (int) add_moduleinfo($data, $course)->coursemodule;
    }

    /**
     * Turns completion on when the site has no default of its own: opened, or a grade for quizzes and assignments.
     *
     * @param stdClass $course Course.
     * @param stdClass $data Module data.
     * @param string $modname Kind.
     */
    private static function track(stdClass $course, stdClass $data, string $modname): void {
        if (empty($course->enablecompletion) || !empty($data->completion)) {
            return;
        }
        $data->completion = COMPLETION_TRACKING_AUTOMATIC;
        if ($modname === 'quiz') {
            $data->completionusegrade = 1;
            $data->completiongradeitemnumber = 0;
        } else if ($modname === 'assign') {
            $data->completionsubmit = 1;
        } else if ($modname === 'forum') {
            $data->completiondiscussionsenabled = 0;
            $data->completionrepliesenabled = 0;
            $data->completionpostsenabled = 1;
            $data->completionposts = 1;
        } else {
            $data->completionview = COMPLETION_VIEW_REQUIRED;
        }
    }

    /**
     * Settings that the form of a kind would fill in.
     *
     * @param string $modname Kind.
     * @param string $html Instructions.
     * @param string $url Address.
     * @return array
     */
    private static function settings(string $modname, string $html, string $url): array {
        $config = get_config($modname);
        switch ($modname) {
            case 'page':
                return [
                    'content' => $html, 'contentformat' => FORMAT_HTML, 'display' => (int) ($config->display ?? 5),
                    'printintro' => (int) ($config->printintro ?? 0),
                    'printlastmodified' => (int) ($config->printlastmodified ?? 1),
                    'popupwidth' => (int) ($config->popupwidth ?? 620), 'popupheight' => (int) ($config->popupheight ?? 450),
                ];
            case 'url':
                return [
                    'externalurl' => $url, 'display' => (int) ($config->display ?? 0),
                    'printintro' => (int) ($config->printintro ?? 1),
                    'popupwidth' => (int) ($config->popupwidth ?? 620), 'popupheight' => (int) ($config->popupheight ?? 450),
                ];
            case 'forum':
                return [
                    'type' => 'general', 'forcesubscribe' => (int) (get_config('core', 'forum_subscription') ?: 0),
                    'trackingtype' => (int) (get_config('core', 'forum_trackingtype') ?: 1), 'maxbytes' => 0,
                    'maxattachments' => (int) (get_config('core', 'forum_maxattachments') ?: 1), 'assessed' => 0, 'scale' => 100,
                    'grade_forum' => 0, 'duedate' => 0, 'cutoffdate' => 0,
                ];
            case 'quiz':
                return self::quiz($config);
            default:
                return self::assign($config);
        }
    }

    /**
     * Settings of a quiz.
     *
     * @param stdClass $config Defaults of the site.
     * @return array
     */
    private static function quiz(stdClass $config): array {
        $data = [
            'quizpassword' => '', 'timeopen' => 0, 'timeclose' => 0, 'timelimit' => (int) ($config->timelimit ?? 0),
            'overduehandling' => $config->overduehandling ?? 'autosubmit', 'graceperiod' => (int) ($config->graceperiod ?? 86400),
            'grade' => (float) ($config->maximumgrade ?? 10), 'gradepass' => 0, 'gradecat' => null,
            'attempts' => (int) ($config->attempts ?? 0),
            'attemptonlast' => (int) ($config->attemptonlast ?? 0), 'grademethod' => (int) ($config->grademethod ?? 1),
            'questionsperpage' => (int) ($config->questionsperpage ?? 1), 'navmethod' => $config->navmethod ?? 'free',
            'shuffleanswers' => (int) ($config->shuffleanswers ?? 1),
            'preferredbehaviour' => $config->preferredbehaviour ?? 'deferredfeedback',
            'canredoquestions' => (int) ($config->canredoquestions ?? 0), 'decimalpoints' => (int) ($config->decimalpoints ?? 2),
            'questiondecimalpoints' => (int) ($config->questiondecimalpoints ?? -1),
            'showuserpicture' => (int) ($config->showuserpicture ?? 0), 'showblocks' => (int) ($config->showblocks ?? 0),
            'browsersecurity' => $config->browsersecurity ?? '-', 'subnet' => '', 'delay1' => 0, 'delay2' => 0,
            'precreateattempts' => null,
        ];
        $times = ['during' => 0x10000, 'immediately' => 0x01000, 'open' => 0x00100, 'closed' => 0x00010];
        $items = [
            'attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback',
        ];
        foreach ($items as $item) {
            $default = (int) ($config->{'review' . $item} ?? 0x11110);
            foreach ($times as $when => $bit) {
                if ($default & $bit) {
                    $data[$item . $when] = 1;
                }
            }
        }
        return $data;
    }

    /**
     * Settings of an assignment.
     *
     * @param stdClass $config Defaults of the site.
     * @return array
     */
    private static function assign(stdClass $config): array {
        return [
            'alwaysshowdescription' => 1, 'submissiondrafts' => (int) ($config->submissiondrafts ?? 0),
            'requiresubmissionstatement' => (int) ($config->requiresubmissionstatement ?? 0),
            'sendnotifications' => (int) ($config->sendnotifications ?? 0),
            'sendlatenotifications' => (int) ($config->sendlatenotifications ?? 0),
            'sendstudentnotifications' => (int) ($config->sendstudentnotifications ?? 1),
            'duedate' => 0, 'cutoffdate' => 0, 'gradingduedate' => 0, 'allowsubmissionsfromdate' => 0, 'grade' => 100,
            'teamsubmission' => 0, 'requireallteammemberssubmit' => 0, 'teamsubmissiongroupingid' => 0,
            'blindmarking' => 0, 'hidegrader' => 0, 'markingworkflow' => 0, 'markingallocation' => 0,
            'attemptreopenmethod' => $config->attemptreopenmethod ?? 'untilpass',
            'maxattempts' => (int) ($config->maxattempts ?? 1), 'gradepenalty' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => (int) (get_config('assignsubmission_file', 'maxfiles') ?: 20),
            'assignsubmission_file_maxsizebytes' => 0, 'assignsubmission_file_filetypes' => '',
            'assignfeedback_comments_enabled' => 1,
        ];
    }
}
