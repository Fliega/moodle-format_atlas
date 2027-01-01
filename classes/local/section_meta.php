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

/**
 * Reads and writes the teaching details of sections and activities.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class section_meta {
    /** @var string Table of sections. */
    public const TABLE = 'format_atlas_section_meta';

    /** @var string Table of activities. */
    public const CM_TABLE = 'format_atlas_cm_meta';

    /** @var string[] What a section is for. */
    public const ROLES = ['lecture', 'seminar', 'lab', 'practice', 'assessment', 'project', 'policy'];

    /** @var string[] Skill frameworks. */
    public const SKILL_FRAMEWORKS = ['esco', 'sfia', 'onet', 'own'];

    /** @var int Longest text for learning outcomes. */
    public const MAX_OUTCOMES = 2000;

    /**
     * Details of all sections of a course.
     *
     * @param int $courseid Course id.
     * @return \stdClass[] By section id.
     */
    public static function for_course(int $courseid): array {
        global $DB;
        $result = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $courseid]) as $record) {
            $result[(int) $record->sectionid] = self::decode($record);
        }
        return $result;
    }

    /**
     * Details of one section.
     *
     * @param int $sectionid Section id.
     * @return \stdClass
     */
    public static function get(int $sectionid): \stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['sectionid' => $sectionid]);
        return $record ? self::decode($record) : self::blank($sectionid);
    }

    /**
     * Details of a section nobody has described yet.
     *
     * @param int $sectionid Section id.
     * @return \stdClass
     */
    public static function blank(int $sectionid): \stdClass {
        return self::decode((object) [
            'sectionid' => $sectionid, 'archetype_role' => '', 'estimated_minutes' => null, 'cognitive_load' => null,
            'credit_value' => null, 'credit_framework' => '', 'cover_media_json' => null, 'lab_badge_json' => null,
            'skills_json' => null, 'outcomes' => null, 'testout_cmid' => null, 'testout_mingrade' => null, 'signoff_required' => 0,
            'is_blueprint_locked' => 0,
        ]);
    }

    /**
     * Adds the lists kept as JSON to a record.
     *
     * @param \stdClass $record Record.
     * @return \stdClass
     */
    private static function decode(\stdClass $record): \stdClass {
        $record->cover = self::clean_cover(json_decode((string) $record->cover_media_json, true));
        $record->labs = self::clean_labs(json_decode((string) $record->lab_badge_json, true));
        $record->skills = self::clean_skills(json_decode((string) $record->skills_json, true));
        return $record;
    }

    /**
     * Saves details of a section. Fields that are not given stay as they are.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @param array $values Column names and values; cover, labs and skills as arrays.
     */
    public static function save(int $courseid, int $sectionid, array $values): void {
        global $DB;
        $record = (object) (self::clean($values) + ['timemodified' => time()]);
        $id = $DB->get_field(self::TABLE, 'id', ['sectionid' => $sectionid]);
        if ($id) {
            $record->id = $id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $record->courseid = $courseid;
            $record->sectionid = $sectionid;
            $DB->insert_record(self::TABLE, $record);
        }
        course_map::purge($courseid);
    }

    /**
     * Brings values into the allowed range. Used for the form, for imports and for restored courses.
     *
     * @param array $values Column names and values.
     * @return array Columns ready to be stored.
     */
    public static function clean(array $values): array {
        $clean = [];
        $number = fn($value, float $max): ?float => is_numeric($value) ? max(0, min($max, (float) $value)) : null;
        foreach ($values as $name => $value) {
            switch ($name) {
                case 'archetype_role':
                    $clean[$name] = in_array($value, self::ROLES, true) ? $value : '';
                    break;
                case 'estimated_minutes':
                case 'cognitive_load':
                    $value = $number($value, $name === 'cognitive_load' ? 100 : 10000);
                    $clean[$name] = $value === null ? null : (int) $value;
                    break;
                case 'credit_value':
                    $clean[$name] = $number($value, 9999);
                    break;
                case 'testout_mingrade':
                    $clean[$name] = $number($value, 100);
                    break;
                case 'testout_cmid':
                    $clean[$name] = (int) $value ?: null;
                    break;
                case 'credit_framework':
                    $clean[$name] = isset(credits::HOURS[$value]) ? $value : '';
                    break;
                case 'signoff_required':
                case 'is_blueprint_locked':
                    $clean[$name] = (int) !empty($value);
                    break;
                case 'outcomes':
                    $clean[$name] = text::plain((string) $value, self::MAX_OUTCOMES);
                    break;
                case 'cover':
                    $clean['cover_media_json'] = json_encode(self::clean_cover($value));
                    break;
                case 'labs':
                    $clean['lab_badge_json'] = json_encode(self::clean_labs($value));
                    break;
                case 'skills':
                    $clean['skills_json'] = json_encode(self::clean_skills($value));
                    break;
            }
        }
        return $clean;
    }

    /**
     * Cover data that is safe to use.
     *
     * @param mixed $cover Decoded data.
     * @return array
     */
    private static function clean_cover($cover): array {
        if (is_array($cover) && is_string($cover['file'] ?? null) && $cover['file'] !== '') {
            return ['file' => clean_param($cover['file'], PARAM_FILE), 'rev' => (int) ($cover['rev'] ?? 0)];
        }
        $key = is_array($cover) && is_string($cover['key'] ?? null) ? $cover['key'] : '';
        return covers::is_key($key) ? ['key' => $key] : [];
    }

    /**
     * Names of equipment.
     *
     * @param mixed $labs Decoded data.
     * @return string[]
     */
    private static function clean_labs($labs): array {
        $labs = is_array($labs) ? array_filter($labs, 'is_string') : [];
        $labs = array_filter(array_map(fn(string $lab): string => text::plain($lab, 60), $labs), fn($lab) => $lab !== '');
        return array_values(array_slice(array_unique($labs), 0, 10));
    }

    /**
     * Skills with framework, code and name.
     *
     * @param mixed $skills Decoded data.
     * @return array
     */
    private static function clean_skills($skills): array {
        $result = [];
        foreach (is_array($skills) ? array_slice($skills, 0, 20) : [] as $skill) {
            $label = is_array($skill) && is_string($skill['label'] ?? null) ? text::plain($skill['label'], 120) : '';
            if ($label === '') {
                continue;
            }
            $framework = $skill['framework'] ?? '';
            $result[] = [
                'framework' => in_array($framework, self::SKILL_FRAMEWORKS, true) ? $framework : 'own',
                'code' => is_string($skill['code'] ?? null) ? text::plain($skill['code'], 60) : '',
                'label' => $label,
            ];
        }
        return $result;
    }

    /**
     * Copies the details of a section to another one. Being sent by a master course and testing out are not copied.
     *
     * @param int $courseid Course id.
     * @param int $from Section.
     * @param int $to New section.
     * @param string[]|null $names Details to copy, null for all.
     */
    public static function copy(int $courseid, int $from, int $to, ?array $names = null): void {
        $meta = self::get($from);
        $names ??= [
            'archetype_role', 'estimated_minutes', 'cognitive_load', 'credit_value', 'credit_framework', 'outcomes',
            'signoff_required',
            'cover', 'labs', 'skills',
        ];
        self::save($courseid, $to, array_intersect_key((array) $meta, array_flip($names)));
        $storage = get_file_storage();
        $contextid = \context_course::instance($courseid)->id;
        foreach ($storage->get_area_files($contextid, 'format_atlas', covers::FILEAREA, $from, 'id', false) as $file) {
            $storage->create_file_from_storedfile(['itemid' => $to], $file);
        }
    }

    /**
     * Saves details of an activity. Fields that are not given stay as they are.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param array $values Any of estimated_minutes, is_mandatory and in_corpus.
     */
    public static function save_cm(int $courseid, int $cmid, array $values): void {
        global $DB;
        $record = ['timemodified' => time()];
        if (array_key_exists('estimated_minutes', $values)) {
            $record += array_intersect_key(self::clean($values), ['estimated_minutes' => 1]);
        }
        foreach (['is_mandatory', 'in_corpus'] as $flag) {
            if (array_key_exists($flag, $values)) {
                $record[$flag] = (int) !empty($values[$flag]);
            }
        }
        $id = $DB->get_field(self::CM_TABLE, 'id', ['cmid' => $cmid]);
        if ($id) {
            $DB->update_record(self::CM_TABLE, (object) ($record + ['id' => $id]));
        } else {
            $DB->insert_record(self::CM_TABLE, (object) ($record + ['courseid' => $courseid, 'cmid' => $cmid]));
        }
        course_map::purge($courseid);
    }
}
