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
use format_atlas\local\pulse;
use format_atlas\local\section_meta;
use format_atlas\local\text;

/**
 * Restores the data of the format.
 *
 * A backup file can come from anywhere, so every value is checked again, and rows whose section, activity or person was not
 * restored are left out.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_format_atlas_plugin extends restore_format_plugin {
    /** @var array Rows that wait until all sections and activities exist, by kind. */
    private array $waiting = [];

    /** @var array|null Test-out activity of the restored section, null without one. */
    private ?array $testout = null;

    /**
     * Paths by name of a row.
     *
     * @param array $names Path below the wrapper by name of a row.
     * @return restore_path_element[]
     */
    private function paths(array $names): array {
        $paths = [];
        foreach ($names as $name => $path) {
            $paths[] = new restore_path_element($this->get_namefor($name), $this->get_pathfor('/' . $path));
        }
        return $paths;
    }

    /**
     * Course.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        $names = ['edge' => 'atlas_edges/atlas_edge'];
        if ($this->get_setting_value('users')) {
            $names += [
                'thread' => 'atlas_threads/atlas_thread',
                'vote' => 'atlas_threads/atlas_thread/atlas_votes/atlas_vote',
                'signal' => 'atlas_signals/atlas_signal',
                'state' => 'atlas_states/atlas_state',
                'card' => 'atlas_cards/atlas_card',
                'entry' => 'atlas_entrys/atlas_entry',
            ];
        }
        return $this->paths($names);
    }

    /**
     * Section.
     *
     * @return restore_path_element[]
     */
    protected function define_section_plugin_structure() {
        return $this->paths(['meta' => 'atlas_metas/atlas_meta', 'live' => 'atlas_lives/atlas_live']);
    }

    /**
     * Activity.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return $this->paths(['cmmeta' => 'atlas_cmmetas/atlas_cmmeta']);
    }

    /**
     * Whether the course that receives the data uses this format.
     *
     * @return bool
     */
    private function is_ours(): bool {
        global $DB;
        return $DB->get_field('course', 'format', ['id' => $this->task->get_courseid()]) === 'atlas';
    }

    /**
     * Whether the person who restores may do something in the course.
     *
     * @param string $capability Capability.
     * @return bool
     */
    private function may(string $capability): bool {
        return has_capability($capability, context_course::instance($this->task->get_courseid()), $this->task->get_userid());
    }

    /**
     * Teaching details of a section.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_meta($data) {
        $data = (array) $data;
        if (!$this->is_ours()) {
            return;
        }
        $values = array_intersect_key($data, array_flip([
            'archetype_role', 'estimated_minutes', 'cognitive_load', 'credit_value', 'credit_framework', 'outcomes',
            'signoff_required',
        ]));
        foreach (['cover' => 'cover_media_json', 'labs' => 'lab_badge_json', 'skills' => 'skills_json'] as $key => $column) {
            $values[$key] = json_decode((string) ($data[$column] ?? ''), true);
        }
        $values['is_blueprint_locked'] = !empty($data['is_blueprint_locked']) && $this->may('format/atlas:manageblueprint');
        section_meta::save((int) $this->task->get_courseid(), (int) $this->task->get_sectionid(), $values);
        $this->testout = [(int) ($data['testout_cmid'] ?? 0), $data['testout_mingrade'] ?? null];
    }

    /**
     * Live session of a section.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_live($data) {
        $data = (object) $data;
        if ($this->is_ours()) {
            \format_atlas\local\live::save((int) $this->task->get_courseid(), (int) $this->task->get_sectionid(), [
                'joinurl' => (string) ($data->joinurl ?? ''),
                'recordingurl' => $this->get_setting_value('users') ? (string) ($data->recordingurl ?? '') : '',
                'timestart' => (int) $this->apply_date_offset((int) $data->timestart),
                'timeend' => (int) $this->apply_date_offset((int) $data->timeend),
            ]);
        }
    }

    /**
     * Teaching details of an activity.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_cmmeta($data) {
        if ($this->is_ours()) {
            section_meta::save_cm((int) $this->task->get_courseid(), (int) $this->task->get_moduleid(), (array) $data);
        }
    }

    /**
     * Rule between two sections.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_edge($data) {
        $this->waiting['edge'][] = (object) $data;
    }

    /**
     * Question of a learner.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_thread($data) {
        $data = (object) $data;
        $data->votes = [];
        $this->waiting['thread'][$data->id] = $data;
    }

    /**
     * Vote for a question. It follows its question in the file.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_vote($data) {
        $last = array_key_last($this->waiting['thread'] ?? []);
        if ($last !== null) {
            $this->waiting['thread'][$last]->votes[] = (object) $data;
        }
    }

    /**
     * Signal of a learner.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_signal($data) {
        $this->waiting['signal'][] = (object) $data;
    }

    /**
     * Study state of a person.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_state($data) {
        $this->waiting['state'][] = (object) $data;
    }

    /**
     * Memory state of a question.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_card($data) {
        $this->waiting['card'][] = (object) $data;
    }

    /**
     * Entry of the audit log.
     *
     * @param array|stdClass $data Row.
     */
    public function process_format_atlas_entry($data) {
        $this->waiting['entry'][] = (object) $data;
    }

    /**
     * Cover pictures. The section is known by now.
     */
    protected function after_execute_section() {
        if ($this->is_ours()) {
            $this->add_related_files('format_atlas', covers::FILEAREA, 'course_section');
        }
    }

    /**
     * Connects the test-out activity, which is restored after its section.
     */
    protected function after_restore_section() {
        [$cmid, $min] = $this->testout ?? [0, null];
        $newid = $cmid ? (int) $this->get_mappingid('course_module', $cmid) : 0;
        if ($newid) {
            section_meta::save((int) $this->task->get_courseid(), (int) $this->task->get_sectionid(), [
                'testout_cmid' => $newid, 'testout_mingrade' => $min,
            ]);
        }
    }

    /**
     * Writes everything that refers to sections, activities and people.
     */
    protected function after_restore_course() {
        if (!$this->is_ours()) {
            return;
        }
        $courseid = (int) $this->task->get_courseid();
        foreach ($this->waiting as $kind => $rows) {
            foreach ($rows as $row) {
                $this->{'add_' . $kind}($courseid, $row);
            }
        }
        $this->waiting = [];
        graph::changed($courseid);
        graph::reset();
    }

    /**
     * New id of a section.
     *
     * @param mixed $id Id in the backup.
     * @return int 0 if the section was not restored.
     */
    private function section($id): int {
        return $id ? (int) $this->get_mappingid('course_section', $id) : 0;
    }

    /**
     * New id of a person.
     *
     * @param mixed $id Id in the backup.
     * @return int 0 if the person was not restored.
     */
    private function person($id): int {
        return $id ? (int) $this->get_mappingid('user', $id) : 0;
    }

    /**
     * Adds a rule.
     *
     * A rule whose activity or cohort is not known here stays and is met by nobody: opening the section to everybody would be
     * the worse mistake. The preflight check of the course names such rules.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_edge(int $courseid, stdClass $row): void {
        global $DB;
        $source = $this->section($row->source_sectionid);
        $target = $this->section($row->target_sectionid);
        $key = ['source_sectionid' => $source, 'target_sectionid' => $target];
        if (!$source || !$target || $source === $target || !in_array($row->condition_type, graph::TYPES, true)) {
            return;
        }
        $edges = array_map(fn(stdClass $edge): array => [
            'source' => (int) $edge->source_sectionid, 'target' => (int) $edge->target_sectionid,
        ], $DB->get_records(graph::TABLE, ['courseid' => $courseid]));
        if ($DB->record_exists(graph::TABLE, $key) || graph::closes_loop($edges, $source, $target)) {
            return;
        }
        $condition = graph::clean_condition(json_decode((string) $row->condition_json, true));
        $condition = [
            graph::MASTERY => ['min' => $condition['min']],
            graph::DIAGNOSTIC => [
                'min' => $condition['min'], 'cmid' => (int) $this->get_mappingid('course_module', $condition['cmid']),
            ],
            graph::COHORT => ['cohortid' => $this->task->is_samesite() ? $condition['cohortid'] : 0],
        ][$row->condition_type] ?? [];
        $DB->insert_record(graph::TABLE, (object) ($key + [
            'courseid' => $courseid, 'condition_type' => $row->condition_type, 'condition_json' => json_encode((object) $condition),
            'timecreated' => time(), 'timemodified' => time(),
        ]));
    }

    /**
     * Adds a question with its votes.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_thread(int $courseid, stdClass $row): void {
        global $DB;
        $sectionid = $this->section($row->sectionid);
        $userid = $this->person($row->userid);
        $title = text::plain((string) $row->title, 255);
        if (!$sectionid || ($row->userid && !$userid) || $title === '') {
            return;
        }
        // The value -1 is seen by people with access to all groups only, 0 by everybody.
        $groupid = (int) $row->groupid > 0 ? (
            (int) $this->get_mappingid('group', $row->groupid) ?: \format_atlas\local\people::NO_GROUP
        ) : max(-1, (int) $row->groupid);
        $key = ['courseid' => $courseid, 'sectionid' => $sectionid, 'userid' => $userid, 'timecreated' => (int) $row->timecreated];
        if ($DB->record_exists('format_atlas_qa_threads', $key)) {
            return;
        }
        $answer = text::plain((string) $row->resolution_body, \format_atlas\local\qa::MAX_BODY);
        $threadid = $DB->insert_record('format_atlas_qa_threads', (object) ($key + [
            'groupid' => $groupid, 'assigned_taid' => $this->person($row->assigned_taid), 'title' => $title,
            'body' => text::plain((string) $row->body, \format_atlas\local\qa::MAX_BODY),
            'resolution_body' => $answer === '' ? null : $answer, 'resolved_by' => $this->person($row->resolved_by),
            'timeresolved' => $answer === '' ? 0 : (int) $row->timeresolved,
            'is_pinned' => (int) ($answer !== '' && $row->is_pinned),
            'timemodified' => (int) $row->timemodified,
        ]));
        $voters = [];
        foreach ($row->votes as $vote) {
            $voter = $this->person($vote->userid);
            if ($voter && !isset($voters[$voter])) {
                $voters[$voter] = (object) ['threadid' => $threadid, 'userid' => $voter, 'timecreated' => (int) $vote->timecreated];
            }
        }
        $DB->insert_records('format_atlas_qa_votes', $voters);
        $DB->set_field('format_atlas_qa_threads', 'upvotes', count($voters), ['id' => $threadid]);
    }

    /**
     * Adds a signal.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_signal(int $courseid, stdClass $row): void {
        global $DB;
        $key = [
            'courseid' => $courseid, 'sectionid' => $this->section($row->sectionid),
            'cmid' => $row->cmid ? (int) $this->get_mappingid('course_module', $row->cmid) : 0,
            'userid' => $this->person($row->userid),
        ];
        $isknown = in_array($row->signal_type, [...pulse::SIGNALS, pulse::MUDDIEST], true);
        if (!$isknown || !$key['sectionid'] || !$key['userid'] || ($row->cmid && !$key['cmid'])) {
            return;
        }
        if (!$DB->record_exists('format_atlas_pulse_signals', $key + ['signal_type' => $row->signal_type])) {
            $note = text::plain((string) $row->note, 255);
            $DB->insert_record('format_atlas_pulse_signals', (object) ($key + [
                'signal_type' => $row->signal_type, 'note' => $note === '' ? null : $note, 'timecreated' => (int) $row->timecreated,
            ]));
        }
    }

    /**
     * Adds the study state of a person who has none here yet.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_state(int $courseid, stdClass $row): void {
        global $DB;
        $userid = $this->person($row->userid);
        $key = ['courseid' => $courseid, 'userid' => $userid];
        if (!$userid || $DB->record_exists('format_atlas_user_state', $key)) {
            return;
        }
        $values = ['active_lens' => clean_param((string) $row->active_lens, PARAM_ALPHANUMEXT)];
        $numbers = [
            'streak_days', 'streak_longest', 'streak_shields', 'streak_lastday', 'shield_lastday', 'verified_seat_secs',
            'last_active',
        ];
        foreach ($numbers as $name) {
            $values[$name] = max(0, (int) ($row->$name ?? 0));
        }
        $values['study_hours_json'] = json_encode(\format_atlas\local\habits::times($row));
        \format_atlas\local\state::set($courseid, $userid, $values);
    }

    /**
     * Adds a card whose answer was restored with its quiz.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_card(int $courseid, stdClass $row): void {
        global $DB;
        $userid = $this->person($row->userid);
        $attemptid = (int) $this->get_mappingid('question_attempt', $row->questionattemptid);
        $cmid = (int) $this->get_mappingid('course_module', $row->cmid);
        $sectionid = $this->section($row->sectionid);
        $questionid = $attemptid ? (int) $DB->get_field('question_attempts', 'questionid', ['id' => $attemptid]) : 0;
        $key = ['userid' => $userid, 'courseid' => $courseid, 'questionid' => $questionid];
        if (!$userid || !$questionid || !$cmid || !$sectionid || $DB->record_exists('format_atlas_fsrs_cards', $key)) {
            return;
        }
        $DB->insert_record('format_atlas_fsrs_cards', (object) ($key + [
            'sectionid' => $sectionid, 'cmid' => $cmid, 'questionattemptid' => $attemptid,
            'stability' => max(0.01, min(36500, (float) $row->stability)),
            'difficulty' => max(1, min(10, (float) $row->difficulty)),
            'due_time' => (int) $row->due_time, 'last_review' => (int) $row->last_review, 'reps' => max(0, (int) $row->reps),
            'lapses' => max(0, (int) $row->lapses), 'timecreated' => (int) $row->timecreated,
        ]));
    }

    /**
     * Adds an entry of the audit log. It is marked as imported and never becomes part of the sealed chain of this site.
     *
     * @param int $courseid Course id.
     * @param stdClass $row Row.
     */
    private function add_entry(int $courseid, stdClass $row): void {
        global $DB;
        $userid = $this->person($row->userid);
        if (!in_array($row->event_key, audit_log::EVENTS, true) || ($row->userid && !$userid)) {
            return;
        }
        $iscm = in_array($row->event_key, ['completed', 'reopened'], true);
        $itemid = $row->itemid ? (int) $this->get_mappingid($iscm ? 'course_module' : 'course_section', $row->itemid) : 0;
        $metadata = json_decode((string) $row->metadata_json, true);
        $key = [
            'courseid' => $courseid, 'userid' => $userid, 'event_key' => $row->event_key, 'itemid' => $itemid,
            'timecreated' => (int) $row->timecreated,
        ];
        if (!$DB->record_exists(audit_log::TABLE, $key)) {
            $DB->insert_record(audit_log::TABLE, (object) ($key + [
                'subject_hash' => audit_log::subject($userid),
                'metadata_json' => json_encode((object) (is_array($metadata) ? $metadata : [])),
                'payload_hash' => substr(clean_param((string) $row->payload_hash, PARAM_ALPHANUM), 0, 64), 'is_imported' => 1,
            ]));
        }
    }
}
