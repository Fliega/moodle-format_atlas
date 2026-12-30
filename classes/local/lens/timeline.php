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

use format_atlas\local\cohort;
use format_atlas\local\feed;
use renderer_base;

/**
 * Sections and due dates in the order of time, with today and the middle of the class.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class timeline extends lens {
    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_timeline', 'format_atlas');
    }

    /**
     * Icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-bars-staggered';
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/timeline';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $now = \core\di::get(\core\clock::class)->time();
        $entries = $undated = [];
        foreach ($this->cards($output)->all(0) as $card) {
            if ($card['starttime']) {
                $entry = $this->entry($card['starttime'], 'section', $card['name'], $card['url'], $card['state'], $now, $card);
                $entries[] = ['statelabel' => $card['statelabel']] + $entry;
            }
            foreach ($card['cms'] as $cm) {
                if ($cm['duetime']) {
                    $state = $cm['done'] ? 'done' : ($cm['duetime'] < $now && $cm['tracked'] ? 'overdue' : 'open');
                    $entry = $this->entry($cm['duetime'], 'due', $cm['name'], $cm['url'], $state, $now, $card);
                    $entries[] = ['sectionname' => $card['name']] + $entry;
                }
            }
            if (!$card['starttime'] && !array_filter(array_column($card['cms'], 'duetime'))) {
                $undated[] = $card;
            }
        }
        usort($entries, fn(array $a, array $b): int => $a['time'] <=> $b['time']);
        $entries = $this->with_today($entries, $now);
        $own = $this->learner->course_progress()['percent'];
        $median = cohort::median($this->format->get_course(), $this->learner->userid);
        return [
            'entries' => $entries,
            'hasentries' => count($entries) > 1,
            'undated' => $undated,
            'hasundated' => (bool) $undated,
            'percent' => $own,
            'hasmedian' => $median !== null,
            'median' => $median,
            'overdue' => count(array_filter($entries, fn(array $entry): bool => !empty($entry['isoverdue']))),
            'feedurl' => feed::page_url((int) $this->format->get_courseid())->out(false),
        ];
    }

    /**
     * One entry.
     *
     * @param int $time Time.
     * @param string $type section or due.
     * @param string $name Name as plain text.
     * @param string $url Address.
     * @param string $state State.
     * @param int $now Present time.
     * @param array $card Card of the section.
     * @return array
     */
    private function entry(int $time, string $type, string $name, string $url, string $state, int $now, array $card): array {
        return [
            'time' => $time,
            'date' => userdate($time, get_string('strftimedaydate', 'langconfig')),
            'is' . $type => true,
            'name' => $name,
            'url' => $url,
            'state' => $state,
            'statelabel' => get_string('state_' . $state, 'format_atlas'),
            'isoverdue' => $state === 'overdue',
            'ispast' => $time < $now,
            'minutes' => $type === 'section' ? $card['minutes'] : '',
        ];
    }

    /**
     * Puts the mark for today between the entries.
     *
     * @param array $entries Sorted entries.
     * @param int $now Present time.
     * @return array
     */
    private function with_today(array $entries, int $now): array {
        $today = ['time' => $now, 'istoday' => true, 'date' => userdate($now, get_string('strftimedaydate', 'langconfig'))];
        $before = array_filter($entries, fn(array $entry): bool => $entry['time'] <= $now);
        array_splice($entries, count($before), 0, [$today]);
        return $entries;
    }
}
