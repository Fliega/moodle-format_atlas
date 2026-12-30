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

use format_atlas\local\magic\outline_parser;

#[\PHPUnit\Framework\Attributes\CoversClass(outline_parser::class)]
/**
 * Tests of reading an outline.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \format_atlas\local\magic\outline_parser
 */
final class outline_parser_test extends \advanced_testcase {
    /**
     * Outlines with the names of their sections and the kinds of their activities.
     *
     * @return array
     */
    public static function outlines(): array {
        $two = ['Cells', 'Genes'];
        return [
            'weeks' => [
                "Week 1: Cells\n- Read chapter one\n- Quiz: cells\nWeek 2 - Genes\n- Discuss genes", $two, ['page,quiz', 'forum'],
            ],
            'markdown' => ["# Cells\nIntro\n# Genes\nEssay on genes", $two, ['page', 'assign']],
            'numbers' => ["1. Cells\n   - Reading\n2. Genes\n   - Reading", $two, ['page', 'page']],
            'german' => ["Woche 1: Cells\n- Prüfung\nWoche 2: Genes\n- Aufgabe 1", $two, ['quiz', 'assign']],
            'bullets only' => ["- Cells\n  - Reading\n- Genes\n  - Test", $two, ['page', 'quiz']],
            'windows line ends' => ["Module 1: Cells\r\n- Reading\r\n\r\nModule 2: Genes\r\n- Reading\r\n", $two, ['page', 'page']],
            'empty' => ["  \n\n ", [], []],
        ];
    }

    /**
     * Sections and activities are recognised.
     *
     * @dataProvider outlines
     * @param string $outline Outline.
     * @param string[] $names Names of the sections.
     * @param string[] $kinds Kinds of the activities by section.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('outlines')]
    public function test_parse(string $outline, array $names, array $kinds): void {
        $sections = outline_parser::parse($outline);
        $this->assertSame($names, array_column($sections, 'name'));
        $found = array_map(fn(array $section): string => implode(',', array_column($section['activities'], 'modname')), $sections);
        $this->assertSame($kinds, $found);
    }

    /**
     * Durations, outcomes, uses and links.
     */
    public function test_details(): void {
        $outline = "Week 1: Cell lab (90 min)\nOutcomes: Name the parts\n- Video https://example.org/v 12 min\n"
            . "- Safety <b>rules</b> & gloves";
        [$section] = outline_parser::parse($outline);
        $this->assertSame('lab', $section['role']);
        $this->assertSame(90, $section['minutes']);
        $this->assertSame('Name the parts', $section['outcomes']);
        $this->assertSame('url', $section['activities'][0]['modname']);
        $this->assertSame('https://example.org/v', $section['activities'][0]['url']);
        $this->assertSame(12, $section['activities'][0]['minutes']);
        $this->assertStringNotContainsString('<b>', $section['activities'][1]['name']);
        $this->assertSame(['Genes', 'Vitamin B-12'], array_column(outline_parser::parse("# Genes -\n# Vitamin B-12 –"), 'name'));
    }

    /**
     * Very long or broken input is cut and read quickly.
     */
    public function test_limits(): void {
        $start = microtime(true);
        $this->assertCount(outline_parser::MAX_SECTIONS, outline_parser::parse(str_repeat("Week 1: A\n- b\n", 5000)));
        outline_parser::parse(str_repeat('((((week ', 20000));
        outline_parser::parse("\xff\xfe" . str_repeat("\t- ", 20000));
        [$section] = outline_parser::parse("Week 1: A\n" . str_repeat("- b\n", 500));
        $this->assertCount(outline_parser::MAX_ACTIVITIES, $section['activities']);
        $this->assertLessThan(5, microtime(true) - $start);
    }

    /**
     * What is written out can be read again.
     */
    public function test_round_trip(): void {
        $sections = outline_parser::parse("Week 1: Cells (45 min)\n- Reading\n- Quiz: cells\nWeek 2: Genes\n- Essay");
        $again = outline_parser::parse(outline_parser::write($sections));
        $this->assertSame(array_column($sections, 'name'), array_column($again, 'name'));
        $this->assertSame(
            array_map(fn(array $section): array => array_column($section['activities'], 'modname'), $sections),
            array_map(fn(array $section): array => array_column($section['activities'], 'modname'), $again)
        );
    }
}
