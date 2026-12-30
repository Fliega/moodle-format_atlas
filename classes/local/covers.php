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

use moodle_url;

/**
 * Cover pictures of sections: drawings that come with the plugin, or an uploaded picture.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class covers {
    /** @var string File area of uploaded pictures, with the section id as item id. */
    public const FILEAREA = 'cover';

    /** @var string[] Themes of the drawings. */
    public const THEMES = ['stem', 'humanities', 'business', 'school', 'workplace'];

    /** @var int Drawings per theme. */
    public const PER_THEME = 12;

    /**
     * Themes with their names.
     *
     * @return string[]
     */
    public static function theme_menu(): array {
        $menu = [];
        foreach (self::THEMES as $theme) {
            $menu[$theme] = get_string('covertheme_' . $theme, 'format_atlas');
        }
        return $menu;
    }

    /**
     * A known theme.
     *
     * @param string $theme Stored value.
     * @return string
     */
    public static function clean_theme(string $theme): string {
        return in_array($theme, self::THEMES, true) ? $theme : self::THEMES[0];
    }

    /**
     * Key of the drawing for a section, so that neighbours differ.
     *
     * @param string $theme Theme.
     * @param int $number Number of the section.
     * @return string
     */
    public static function key(string $theme, int $number): string {
        return self::clean_theme($theme) . '_' . (max(0, $number - 1) % self::PER_THEME + 1);
    }

    /**
     * Whether a drawing exists.
     *
     * @param string $key Key such as "stem_3".
     * @return bool
     */
    public static function is_key(string $key): bool {
        return (bool) preg_match('/^(' . implode('|', self::THEMES) . ')_([1-9]|1[0-2])$/', $key);
    }

    /**
     * All drawings of a theme for the picker.
     *
     * @param string $theme Theme.
     * @return array Names by key.
     */
    public static function choices(string $theme): array {
        $choices = [];
        for ($i = 1; $i <= self::PER_THEME; $i++) {
            $choices[self::key($theme, $i)] = get_string('covernumber', 'format_atlas', $i);
        }
        return $choices;
    }

    /**
     * Address of the cover of a section.
     *
     * @param array $section Section of the course map.
     * @param string $theme Theme of the course.
     * @param \renderer_base $output Renderer.
     * @param \context_course $context Course context.
     * @return moodle_url
     */
    public static function url(array $section, string $theme, \renderer_base $output, \context_course $context): moodle_url {
        $cover = $section['cover'];
        if (!empty($cover['file'])) {
            $url = moodle_url::make_pluginfile_url(
                $context->id,
                'format_atlas',
                self::FILEAREA,
                $section['id'],
                '/',
                $cover['file']
            );
            $url->param('rev', $cover['rev']);
            return $url;
        }
        $key = self::is_key((string) ($cover['key'] ?? '')) ? $cover['key'] : self::key($theme, $section['num']);
        return $output->image_url('covers/' . $key, 'format_atlas');
    }

    /**
     * Notes the uploaded picture of a section, or that there is none.
     *
     * @param int $courseid Course id.
     * @param int $sectionid Section id.
     * @return array Cover data to store.
     */
    public static function uploaded(int $courseid, int $sectionid): array {
        $context = \context_course::instance($courseid);
        $files = get_file_storage()->get_area_files($context->id, 'format_atlas', self::FILEAREA, $sectionid, 'id DESC', false);
        $file = reset($files);
        return $file ? ['file' => $file->get_filename(), 'rev' => (int) $file->get_timemodified()] : [];
    }
}
