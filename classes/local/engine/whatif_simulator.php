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

namespace format_atlas\local\engine;

use format_atlas\local\learner;
use format_atlas\local\text;

/**
 * Works out what a course total would be with other results, and when the course is done at a given pace.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class whatif_simulator {
    /** @var float Assumed result for work without a grade. */
    public const ASSUMED = 75.0;

    /**
     * Creates the calculator.
     *
     * @param array $items List of id, name, share, extra and percent (null without a grade).
     * @param bool $linear Whether the course total is a weighted sum.
     * @param int[] $done Times at which activities were done.
     * @param int $remaining Activities left.
     */
    public function __construct(
        /** @var array Graded items. */
        private readonly array $items,
        /** @var bool Whether the course total is a weighted sum. */
        private readonly bool $linear,
        /** @var int[] Times at which activities were done. */
        private readonly array $done = [],
        /** @var int Activities left. */
        private readonly int $remaining = 0
    ) {
    }

    /**
     * Calculator for a learner. Hidden items and activities the learner cannot see are left out.
     *
     * @param learner $learner Learner.
     * @return self
     */
    public static function for_learner(learner $learner): self {
        $items = [];
        $now = time();
        foreach ($learner->map['grades']['items'] as $item) {
            $cm = $learner->modinfo->cms[$item['cmid']] ?? null;
            $hidden = $item['hidden'] === 1 || $item['hidden'] > $now;
            if ($hidden || !$cm || !$cm->is_visible_on_course_page() || $item['share'] <= 0) {
                continue;
            }
            $items[] = [
                'id' => $item['id'],
                'name' => $cm->get_formatted_name(['escape' => false]),
                'share' => $item['share'],
                'extra' => $item['extra'],
                'percent' => $learner->grade_percent($item['cmid']),
            ];
        }
        $done = $total = [];
        foreach (array_keys($learner->map['sections']) as $sectionid) {
            foreach (array_keys($learner->cms($sectionid)) as $cmid) {
                if ($learner->map['cms'][$cmid]['tracked']) {
                    $total[] = $cmid;
                    $time = $learner->done_time($cmid);
                    if ($time) {
                        $done[] = $time;
                    }
                }
            }
        }
        return new self($items, $learner->map['grades']['linear'], $done, count($total) - count($done));
    }

    /**
     * Course total in percent.
     *
     * @param float[] $results Results in percent by item id; items without one keep their grade or the assumed result.
     * @return float
     */
    public function total(array $results = []): float {
        $sum = $weight = $extra = 0.0;
        foreach ($this->items as $item) {
            $percent = (float) ($results[$item['id']] ?? $item['percent'] ?? self::ASSUMED);
            if ($item['extra']) {
                $extra += $item['share'] * $percent;
            } else {
                $sum += $item['share'] * $percent;
                $weight += $item['share'];
            }
        }
        return $weight > 0 ? round(($sum + $extra) / $weight, 2) : 0.0;
    }

    /**
     * Data for the template.
     *
     * @return array
     */
    public function export(): array {
        $items = [];
        foreach ($this->items as $item) {
            $value = (int) round($item['percent'] ?? self::ASSUMED);
            $items[] = [
                'id' => $item['id'],
                'name' => $item['name'],
                'share' => $item['share'],
                'sharelabel' => text::percent($item['share']),
                'extra' => (int) $item['extra'],
                'graded' => $item['percent'] !== null,
                'value' => $value,
            ];
        }
        return [
            'items' => $items,
            'hasitems' => (bool) $items,
            'approximate' => !$this->linear,
            'total' => text::percent($this->total()),
        ];
    }

    /**
     * Pace so far and the date on which the course would be done.
     *
     * @return array
     */
    public function pace(): array {
        $perweek = 0.0;
        if (count($this->done) > 1) {
            $weeks = max(1, (time() - min($this->done)) / WEEKSECS);
            $perweek = round(count($this->done) / $weeks, 1);
        }
        $speed = max(1, (int) round($perweek ?: 3));
        return [
            'haspace' => $this->remaining > 0,
            'remaining' => $this->remaining,
            'perweek' => $speed,
            'measured' => $perweek > 0,
            'maximum' => max(20, 2 * $speed),
            'finish' => userdate(self::finish($this->remaining, $speed, time()), get_string('strftimedate', 'langconfig')),
        ];
    }

    /**
     * Day on which the rest is done.
     *
     * @param int $remaining Activities left.
     * @param int $perweek Activities per week.
     * @param int $now Present time.
     * @return int
     */
    public static function finish(int $remaining, int $perweek, int $now): int {
        return $now + (int) ceil(7 * $remaining / max(1, $perweek)) * DAYSECS;
    }
}
