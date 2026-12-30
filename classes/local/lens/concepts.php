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

namespace format_atlas\local\lens;

use renderer_base;

/**
 * Activities of all sections arranged by topic. Topics are the tags of the activities.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class concepts extends lens {
    /** @var int Topics shown at most. */
    private const LIMIT = 60;

    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_concepts', 'format_atlas');
    }

    /**
     * Icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-diagram-project';
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/concepts';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $concepts = $names = [];
        foreach ($this->cards($output)->all(0) as $card) {
            foreach ($card['cms'] as $cm) {
                $tags = $this->learner->map['cms'][$cm['id']]['concepts'];
                foreach ($tags as $tag) {
                    $key = \core_text::strtolower($tag);
                    $names[$key] ??= $tag;
                    $concepts[$key]['items'][] = $cm + ['sectionname' => $card['name']];
                    foreach ($tags as $other) {
                        $otherkey = \core_text::strtolower($other);
                        if ($otherkey !== $key) {
                            $concepts[$key]['related'][$otherkey] = ($concepts[$key]['related'][$otherkey] ?? 0) + 1;
                        }
                    }
                }
            }
        }
        uasort($concepts, fn(array $a, array $b): int => count($b['items']) <=> count($a['items']));
        $keys = array_keys(array_slice($concepts, 0, self::LIMIT, true));
        $numbers = array_flip($keys);
        $result = [];
        foreach ($keys as $key) {
            $related = $concepts[$key]['related'] ?? [];
            arsort($related);
            $links = [];
            foreach (array_slice(array_keys($related), 0, 5) as $other) {
                if (isset($numbers[$other])) {
                    $links[] = ['number' => $numbers[$other], 'name' => $names[$other]];
                }
            }
            $done = count(array_filter($concepts[$key]['items'], fn(array $item): bool => $item['done']));
            $result[] = [
                'number' => $numbers[$key],
                'name' => $names[$key],
                'items' => $concepts[$key]['items'],
                'count' => count($concepts[$key]['items']),
                'donecount' => $done,
                'related' => $links,
                'hasrelated' => (bool) $links,
            ];
        }
        return ['concepts' => $result, 'hasconcepts' => (bool) $result];
    }
}
