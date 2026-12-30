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

use context_course;
use format_atlas\local\covers;
use format_atlas\local\section_meta;

/**
 * Takes over what fits when a course changes from another format to this one. Nothing of the other format is deleted.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class legacy_importer {
    /** @var array File areas with one picture per section, by format. */
    private const PICTURES = ['grid' => ['format_grid', 'sectionimage'], 'tiles' => ['format_tiles', 'tilephoto']];

    /**
     * Takes over dates and pictures.
     *
     * @param int $courseid Course id.
     * @param string $oldformat Format before the change.
     */
    public static function import(int $courseid, string $oldformat): void {
        if ($oldformat === 'weeks') {
            \core_courseformat\base::instance($courseid)->update_course_format_options((object) ['weeklydates' => 1]);
        }
        if (isset(self::PICTURES[$oldformat])) {
            self::pictures($courseid, ...self::PICTURES[$oldformat]);
        }
    }

    /**
     * Copies the pictures of the sections.
     *
     * @param int $courseid Course id.
     * @param string $component Component that owns the pictures.
     * @param string $filearea File area with the section id as item id.
     */
    private static function pictures(int $courseid, string $component, string $filearea): void {
        $context = context_course::instance($courseid);
        $storage = get_file_storage();
        foreach (get_fast_modinfo($courseid)->get_section_info_all() as $section) {
            $sectionid = (int) $section->id;
            $files = $storage->get_area_files($context->id, $component, $filearea, $sectionid, 'id DESC', false);
            $file = reset($files);
            $isempty = $storage->is_area_empty($context->id, 'format_atlas', covers::FILEAREA, $sectionid);
            if (!$file || !$isempty || !$file->is_valid_image() || !(int) $section->section) {
                continue;
            }
            $record = ['component' => 'format_atlas', 'filearea' => covers::FILEAREA, 'filepath' => '/'];
            $storage->create_file_from_storedfile($record, $file);
            section_meta::save($courseid, $sectionid, ['cover' => covers::uploaded($courseid, $sectionid)]);
        }
    }
}
