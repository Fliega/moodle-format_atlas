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
 * Share of each activity in the course total, worked out from the gradebook setup.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_weights {
    /** @var array Grade items by category id. */
    private array $children = [];

    /** @var array Grade categories by id. */
    private array $categories = [];

    /** @var float[] Shares by grade item id. */
    private array $shares = [];

    /** @var bool Whether the course total is a plain weighted sum. */
    private bool $linear = true;

    /**
     * Shares for a course.
     *
     * @param int $courseid Course id.
     * @return array items (list of id, cmid, name, share, extra, hidden, max) and linear.
     */
    public static function for_course(int $courseid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $self = new self();
        $self->categories = $DB->get_records('grade_categories', ['courseid' => $courseid]);
        $items = $DB->get_records('grade_items', ['courseid' => $courseid], 'sortorder, id');
        $top = null;
        foreach ($items as $item) {
            if ($item->itemtype === 'course') {
                $top = (int) $item->iteminstance;
            } else if ($item->itemtype === 'category') {
                $parent = $self->categories[$item->iteminstance]->parent ?? null;
                if ($parent) {
                    $self->children[$parent][] = $item;
                }
            } else if ($item->categoryid) {
                $self->children[$item->categoryid][] = $item;
            }
        }
        if ($top !== null) {
            $self->walk($top, 100.0);
        }
        return ['items' => $self->export($courseid, $items), 'linear' => $self->linear];
    }

    /**
     * Splits the share of a category between its children.
     *
     * @param int $categoryid Category.
     * @param float $share Share of the category in percent.
     */
    private function walk(int $categoryid, float $share): void {
        $category = $this->categories[$categoryid] ?? null;
        $children = array_filter(
            $this->children[$categoryid] ?? [],
            fn(\stdClass $item): bool => (int) $item->gradetype === GRADE_TYPE_VALUE || $item->itemtype === 'category'
        );
        if (!$category || !$children) {
            return;
        }
        if ($category->droplow || $category->keephigh) {
            $this->linear = false;
        }
        $weights = $this->weights((int) $category->aggregation, $children);
        $total = 0.0;
        foreach ($children as $item) {
            $total += $this->is_extra($category, $item) ? 0 : $weights[$item->id];
        }
        foreach ($children as $item) {
            $part = $total > 0 ? $share * $weights[$item->id] / $total : 0.0;
            if ($item->itemtype === 'category') {
                $this->walk((int) $item->iteminstance, $part);
            } else {
                $this->shares[$item->id] = $part;
            }
        }
    }

    /**
     * Whether an item only adds to the total.
     *
     * @param \stdClass $category Category.
     * @param \stdClass $item Item.
     * @return bool
     */
    private function is_extra(\stdClass $category, \stdClass $item): bool {
        $aggregation = (int) $category->aggregation;
        $kinds = [GRADE_AGGREGATE_SUM, GRADE_AGGREGATE_WEIGHTED_MEAN2, GRADE_AGGREGATE_EXTRACREDIT_MEAN];
        return in_array($aggregation, $kinds, true) && (float) $item->aggregationcoef > 0;
    }

    /**
     * Weights of the children of a category, before they are scaled.
     *
     * @param int $aggregation Way of adding up.
     * @param \stdClass[] $children Grade items.
     * @return float[] By grade item id.
     */
    private function weights(int $aggregation, array $children): array {
        $weights = [];
        $stored = 0.0;
        foreach ($children as $item) {
            $stored += (float) $item->aggregationcoef2;
        }
        foreach ($children as $item) {
            switch ($aggregation) {
                case GRADE_AGGREGATE_SUM:
                    $weights[$item->id] = $stored > 0 ? (float) $item->aggregationcoef2 : (float) $item->grademax;
                    break;
                case GRADE_AGGREGATE_WEIGHTED_MEAN:
                    $weights[$item->id] = (float) $item->aggregationcoef;
                    break;
                case GRADE_AGGREGATE_WEIGHTED_MEAN2:
                    $weights[$item->id] = (float) $item->grademax - (float) $item->grademin;
                    break;
                case GRADE_AGGREGATE_MEAN:
                case GRADE_AGGREGATE_EXTRACREDIT_MEAN:
                    $weights[$item->id] = 1.0;
                    break;
                default:
                    // Median, lowest, highest and most frequent grade cannot be written as weights.
                    $weights[$item->id] = 1.0;
                    $this->linear = false;
            }
        }
        return $weights;
    }

    /**
     * The graded items of the course with their shares.
     *
     * @param int $courseid Course id.
     * @param \stdClass[] $items Grade items.
     * @return array
     */
    private function export(int $courseid, array $items): array {
        $instances = get_fast_modinfo($courseid, -1)->get_instances();
        $result = [];
        foreach ($items as $item) {
            if (!isset($this->shares[$item->id])) {
                continue;
            }
            $cm = $item->itemtype === 'mod' ? ($instances[$item->itemmodule][$item->iteminstance] ?? null) : null;
            $category = $this->categories[$item->categoryid] ?? null;
            $result[] = [
                'id' => (int) $item->id,
                'cmid' => $cm ? (int) $cm->id : 0,
                'name' => (string) $item->itemname,
                'share' => round($this->shares[$item->id], 2),
                'extra' => $category && $this->is_extra($category, $item),
                'hidden' => (int) $item->hidden,
                'min' => (float) $item->grademin,
                'max' => (float) $item->grademax,
                'pass' => (float) $item->gradepass,
            ];
        }
        return $result;
    }
}
