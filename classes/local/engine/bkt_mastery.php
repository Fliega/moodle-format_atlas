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

/**
 * Bayesian knowledge tracing: how likely it is that somebody has mastered a skill after a row of answers.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bkt_mastery {
    /** @var float Probability from which a section counts as mastered. */
    public const MASTERED = 0.85;

    /** @var float Mastery before the first answer. */
    public const PRIOR = 0.20;

    /** @var float Chance of learning the skill between two answers. */
    public const TRANSITION = 0.15;

    /** @var float Chance of a right answer by guessing. */
    public const GUESS = 0.20;

    /** @var float Chance of a wrong answer in spite of mastery. */
    public const SLIP = 0.10;

    /**
     * Mastery after one more answer. A partly right answer lies between the results for right and wrong.
     *
     * @param float $mastery Mastery before the answer, from 0 to 1.
     * @param float $score Score of the answer, from 0 to 1.
     * @return float
     */
    public static function update(float $mastery, float $score): float {
        $score = max(0.0, min(1.0, $score));
        $right = $mastery * (1 - self::SLIP) / ($mastery * (1 - self::SLIP) + (1 - $mastery) * self::GUESS);
        $wrong = $mastery * self::SLIP / ($mastery * self::SLIP + (1 - $mastery) * (1 - self::GUESS));
        $observed = $score * $right + (1 - $score) * $wrong;
        return $observed + (1 - $observed) * self::TRANSITION;
    }

    /**
     * Mastery after all answers.
     *
     * @param float[] $scores Scores from 0 to 1, the oldest first.
     * @return float|null Null without any answer.
     */
    public static function trace(array $scores): ?float {
        if (!$scores) {
            return null;
        }
        $mastery = self::PRIOR;
        foreach ($scores as $score) {
            $mastery = self::update($mastery, (float) $score);
        }
        return round($mastery, 4);
    }
}
