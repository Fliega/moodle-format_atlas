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
 * The course as an invented learner would see it, for teachers who check their course. Nothing is stored.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preview extends learner {
    /** @var string[] Kinds of learners. */
    public const MODES = ['struggling', 'honors', 'mobile'];

    /**
     * Builds the preview.
     *
     * @param int $courseid Course id.
     * @param int $userid Teacher, whose access is used.
     * @param string $mode One of MODES.
     */
    public function __construct(
        int $courseid,
        int $userid,
        /** @var string Kind of learner. */
        public readonly string $mode
    ) {
        parent::__construct($courseid, $userid);
    }

    /**
     * Invents completion: the first quarter for somebody who struggles, nearly everything for an honours learner.
     */
    protected function load_completion(): void {
        $share = ['struggling' => 0.25, 'honors' => 0.9, 'mobile' => 0.5][$this->mode];
        $tracked = array_keys(array_filter($this->map['cms'], fn(array $cm): bool => $cm['tracked']));
        foreach (array_slice($tracked, 0, (int) round(count($tracked) * $share)) as $cmid) {
            $this->completion[$cmid] = [COMPLETION_COMPLETE, time() - DAYSECS];
        }
        $percent = ['struggling' => 42.0, 'honors' => 96.0, 'mobile' => 74.0][$this->mode];
        $this->grades = [];
        foreach ($this->map['cms'] as $cmid => $cm) {
            if ($cm['graded'] && isset($this->completion[$cmid])) {
                $this->grades[$cmid] = $percent;
            }
        }
    }

    /**
     * Invented mastery.
     *
     * @param int $sectionid Section id.
     * @return float|null
     */
    public function mastery(int $sectionid): ?float {
        $cmids = $this->map['sections'][$sectionid]['cmids'] ?? [];
        $graded = array_intersect_key($this->grades(), array_flip($cmids));
        return $graded ? round(array_sum($graded) / count($graded) / 100, 2) : null;
    }
}
