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

/**
 * Web services of the Atlas course format.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [];
$list = [
    // Name, kind, description.
    ['get_lens', 'write', 'Returns a view of a course and remembers it as the one used last.'],
    ['get_palette', 'read', 'Returns what the command search of a course can find.'],
    ['get_pacing', 'read', 'Returns the workload of the sections for authors.'],
    ['kickstart', 'write', 'Sets a course up from an outline or fills in missing details.'],
    ['delete_rule', 'write', 'Removes a rule between two sections.'],
    ['confirm_section', 'write', 'Confirms that a learner has read and understood a section.'],
    ['write_catchup', 'write', 'Writes a summary of what a learner missed.'],
    ['explain_card', 'write', 'Explains a question of the brain refresh.'],
    ['get_live', 'read', 'Returns the screen of a live session.'],
    ['set_timer', 'write', 'Starts or stops the timer of a live session.'],
    ['set_muddiest', 'write', 'Stores what is still unclear before a live session.'],
    ['heartbeat', 'write', 'Adds study time while somebody studies.'],
    ['set_signal', 'write', 'Stores a short signal about a section or an activity.'],
    ['get_drawer', 'read', 'Returns the side panel of a section.'],
    ['ask_question', 'write', 'Asks a question about a section.'],
    ['vote_question', 'write', 'Adds or takes back the vote for a question.'],
    ['resolve_question', 'write', 'Stores the official answer to a question.'],
    ['delete_question', 'write', 'Deletes a question.'],
    ['set_pod', 'write', 'Joins or leaves the study pod of a section.'],
    ['set_presence', 'write', 'Agrees to be counted among those who study now, or takes it back.'],
    ['get_cards', 'write', 'Returns questions for a brain refresh.'],
    ['review_card', 'write', 'Stores how well a question was remembered.'],
    ['finish_refresh', 'write', 'Counts a finished brain refresh as a study day.'],
    ['heal_section', 'write', 'Splits a dense section or pins the best answer.'],
    ['page_viewed', 'write', 'Notes that a page was read in the focus view.'],
];
foreach ($list as [$name, $type, $description]) {
    $functions['format_atlas_' . $name] = [
        'classname' => 'format_atlas\\external\\' . $name,
        'description' => $description,
        'type' => $type,
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ];
}
unset($list);
