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

use format_atlas\local\covers;
use format_atlas\local\governance\audit_log;
use format_atlas\local\graph;
use format_atlas\local\section_meta;

/**
 * Adds the data of the format to a course backup.
 *
 * Not included: records with a code, since the code belongs to this site, study pods, since they end after some days, links to
 * master courses, and everything the plugin can work out again.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_format_atlas_plugin extends backup_format_plugin {
    /** @var string[] Study state that makes sense in another course. Consent to be seen by others is not carried over. */
    private const STATE = [
        'userid', 'active_lens', 'streak_days', 'streak_longest', 'streak_shields', 'streak_lastday', 'shield_lastday',
        'verified_seat_secs', 'study_hours_json', 'last_active',
    ];

    /**
     * Element that holds everything of the format on one level.
     *
     * @return array Plugin element and wrapper.
     */
    private function open(): array {
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'atlas');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        return [$plugin, $wrapper];
    }

    /**
     * Adds a list of rows.
     *
     * @param backup_nested_element $parent Parent.
     * @param string $name Name of one row.
     * @param string[] $fields Columns.
     * @return backup_nested_element Element of one row.
     */
    private function rows(backup_nested_element $parent, string $name, array $fields): backup_nested_element {
        $list = new backup_nested_element($name . 's');
        $row = new backup_nested_element($name, ['id'], $fields);
        $parent->add_child($list);
        $list->add_child($row);
        return $row;
    }

    /**
     * Course: rules between sections and, with user data, questions, signals, study state, cards and the audit log.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        [$plugin, $wrapper] = $this->open();
        $course = ['courseid' => backup::VAR_COURSEID];
        $edge = $this->rows($wrapper, 'atlas_edge', ['source_sectionid', 'target_sectionid', 'condition_type', 'condition_json']);
        $edge->set_source_table(graph::TABLE, $course, 'id ASC');

        $thread = $this->rows($wrapper, 'atlas_thread', [
            'sectionid', 'userid', 'groupid', 'assigned_taid', 'title', 'body', 'resolution_body', 'resolved_by', 'timeresolved',
            'is_pinned', 'timecreated', 'timemodified',
        ]);
        $vote = $this->rows($thread, 'atlas_vote', ['userid', 'timecreated']);
        $signal = $this->rows($wrapper, 'atlas_signal', ['sectionid', 'cmid', 'userid', 'signal_type', 'note', 'timecreated']);
        $state = $this->rows($wrapper, 'atlas_state', self::STATE);
        $card = $this->rows($wrapper, 'atlas_card', [
            'userid', 'sectionid', 'cmid', 'questionattemptid', 'stability', 'difficulty', 'due_time', 'last_review', 'reps',
            'lapses', 'timecreated',
        ]);
        $entry = $this->rows($wrapper, 'atlas_entry', [
            'userid', 'event_key', 'itemid', 'metadata_json', 'payload_hash', 'timecreated',
        ]);
        if ($this->get_setting_value('users')) {
            $thread->set_source_table('format_atlas_qa_threads', $course, 'id ASC');
            $vote->set_source_table('format_atlas_qa_votes', ['threadid' => backup::VAR_PARENTID], 'id ASC');
            $signal->set_source_table('format_atlas_pulse_signals', $course, 'id ASC');
            $state->set_source_table('format_atlas_user_state', $course, 'id ASC');
            $card->set_source_table('format_atlas_fsrs_cards', $course, 'id ASC');
            $entry->set_source_table(audit_log::TABLE, $course, 'id ASC');
            foreach ([$thread, $vote, $signal, $state, $card, $entry] as $element) {
                $element->annotate_ids('user', 'userid');
            }
            $thread->annotate_ids('user', 'assigned_taid');
            $thread->annotate_ids('user', 'resolved_by');
            $thread->annotate_ids('group', 'groupid');
        }
        return $plugin;
    }

    /**
     * Section: teaching details with the cover picture, and the live session.
     *
     * @return backup_plugin_element
     */
    protected function define_section_plugin_structure() {
        [$plugin, $wrapper] = $this->open();
        $section = ['sectionid' => backup::VAR_SECTIONID];
        $meta = $this->rows($wrapper, 'atlas_meta', [
            'sectionid', 'archetype_role', 'estimated_minutes', 'cognitive_load', 'credit_value', 'credit_framework',
            'cover_media_json', 'lab_badge_json', 'skills_json', 'outcomes', 'testout_cmid', 'testout_mingrade',
            'signoff_required', 'is_blueprint_locked',
        ]);
        $meta->set_source_table(section_meta::TABLE, $section);
        $meta->annotate_files('format_atlas', covers::FILEAREA, 'sectionid');

        // A recording may show learners, so it needs the same setting as other user data.
        $fields = ['joinurl', 'timestart', 'timeend'];
        if ($this->get_setting_value('users')) {
            $fields[] = 'recordingurl';
        }
        $this->rows($wrapper, 'atlas_live', $fields)->set_source_table('format_atlas_live_sessions', $section);
        return $plugin;
    }

    /**
     * Activity: teaching details.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        [$plugin, $wrapper] = $this->open();
        $meta = $this->rows($wrapper, 'atlas_cmmeta', ['estimated_minutes', 'is_mandatory', 'in_corpus']);
        $meta->set_source_table(section_meta::CM_TABLE, ['cmid' => backup::VAR_MODID]);
        return $plugin;
    }
}
