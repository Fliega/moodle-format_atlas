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
 * Spaced repetition after FSRS-5 with its published standard weights.
 *
 * Stability is the number of days after which the chance to remember falls to 90 percent.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fsrs_scheduler {
    /** @var float[] Standard weights of FSRS-5. */
    private const W = [
        0.40255, 1.18385, 3.173, 15.69105, 7.1949, 0.5345, 1.4604, 0.0046, 1.54575, 0.1192,
        1.01925, 1.9395, 0.11, 0.29605, 2.2698, 0.2315, 2.9898, 0.51655, 0.6621,
    ];

    /** @var float Shape of the forgetting curve. */
    private const DECAY = -0.5;

    /** @var float Shape of the forgetting curve. */
    private const FACTOR = 19 / 81;

    /** @var float Chance to remember at which a card is shown again. */
    public const RETENTION = 0.90;

    /** @var int Longest interval in days. */
    public const LONGEST = 365;

    /** @var int Answers from forgotten to easy. */
    public const AGAIN = 1;

    /** @var int Remembered with effort. */
    public const HARD = 2;

    /** @var int Remembered. */
    public const GOOD = 3;

    /** @var int Remembered at once. */
    public const EASY = 4;

    /**
     * Chance to remember after some days.
     *
     * @param float $days Days since the last review.
     * @param float $stability Stability.
     * @return float 0 to 1.
     */
    public static function retrievability(float $days, float $stability): float {
        return $stability <= 0 ? 0.0 : (1 + self::FACTOR * max(0, $days) / $stability) ** self::DECAY;
    }

    /**
     * Days until the chance to remember falls to the wanted value.
     *
     * @param float $stability Stability.
     * @param float $retention Wanted chance.
     * @return float
     */
    public static function interval(float $stability, float $retention = self::RETENTION): float {
        return min(self::LONGEST, $stability / self::FACTOR * ($retention ** (1 / self::DECAY) - 1));
    }

    /**
     * First values of a card.
     *
     * @param int $rating Answer from 1 to 4.
     * @return float[] Stability and difficulty.
     */
    public static function first(int $rating): array {
        return [self::W[self::rating($rating) - 1], self::first_difficulty(self::rating($rating))];
    }

    /**
     * New values after a review.
     *
     * @param float $stability Stability before.
     * @param float $difficulty Difficulty before.
     * @param float $days Days since the last review.
     * @param int $rating Answer from 1 to 4.
     * @return float[] Stability and difficulty.
     */
    public static function review(float $stability, float $difficulty, float $days, int $rating): array {
        $rating = self::rating($rating);
        $stability = max(0.01, $stability);
        $difficulty = min(10, max(1, $difficulty));
        if ($days < 1) {
            $next = $stability * exp(self::W[17] * ($rating - 3 + self::W[18]));
        } else if ($rating === self::AGAIN) {
            $next = self::forgotten($stability, $difficulty, self::retrievability($days, $stability));
        } else {
            $next = self::remembered($stability, $difficulty, self::retrievability($days, $stability), $rating);
        }
        $changed = $difficulty - self::W[6] * ($rating - 3) * (10 - $difficulty) / 9;
        $changed = self::W[7] * self::first_difficulty(self::EASY) + (1 - self::W[7]) * $changed;
        return [min(36500, max(0.01, $next)), min(10, max(1, $changed))];
    }

    /**
     * Stability after an answer that was remembered.
     *
     * @param float $stability Stability.
     * @param float $difficulty Difficulty.
     * @param float $chance Chance to remember at the time of the review.
     * @param int $rating Answer.
     * @return float
     */
    private static function remembered(float $stability, float $difficulty, float $chance, int $rating): float {
        $factor = [self::HARD => self::W[15], self::EASY => self::W[16]][$rating] ?? 1;
        $growth = exp(self::W[8]) * (11 - $difficulty) * $stability ** -self::W[9] * (exp(self::W[10] * (1 - $chance)) - 1);
        return $stability * (1 + $growth * $factor);
    }

    /**
     * Stability after a card was forgotten; never higher than before.
     *
     * @param float $stability Stability.
     * @param float $difficulty Difficulty.
     * @param float $chance Chance to remember at the time of the review.
     * @return float
     */
    private static function forgotten(float $stability, float $difficulty, float $chance): float {
        $next = self::W[11] * $difficulty ** -self::W[12] * (
            ($stability + 1) ** self::W[13] - 1
        ) * exp(self::W[14] * (1 - $chance));
        return min($stability, $next);
    }

    /**
     * Difficulty after the first answer.
     *
     * @param int $rating Answer.
     * @return float
     */
    private static function first_difficulty(int $rating): float {
        return min(10, max(1, self::W[4] - exp(self::W[5] * ($rating - 1)) + 1));
    }

    /**
     * Keeps an answer within the scale.
     *
     * @param int $rating Answer.
     * @return int
     */
    private static function rating(int $rating): int {
        return min(self::EASY, max(self::AGAIN, $rating));
    }
}
