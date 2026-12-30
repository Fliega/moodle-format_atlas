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

use format_atlas\local\graph;
use renderer_base;

/**
 * Sections as a graph of what opens what. Locked sections lie in mist.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class skilltree extends lens {
    /** @var int Width of a section on the map. */
    private const WIDTH = 190;

    /** @var int Height of a section on the map. */
    private const HEIGHT = 120;

    /** @var int Space between sections. */
    private const GAPX = 36;

    /** @var int Space between rows, where the lines run. */
    private const GAPY = 64;

    /** @var int Sections in a row at most. */
    private const COLUMNS = 4;

    /**
     * Name of the view.
     *
     * @return string
     */
    public static function title(): string {
        return get_string('lens_skilltree', 'format_atlas');
    }

    /**
     * Icon of the view.
     *
     * @return string
     */
    public static function icon(): string {
        return 'fa-sitemap';
    }

    /**
     * Template of the view.
     *
     * @return string
     */
    public function template(): string {
        return 'format_atlas/lenses/skilltree';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export(renderer_base $output): array {
        $cards = [];
        foreach ($this->cards($output)->all(0) as $card) {
            $cards[$card['id']] = $card;
        }
        $edges = array_filter(
            graph::edges((int) $this->format->get_courseid()),
            fn(array $edge): bool => isset($cards[$edge['source']], $cards[$edge['target']])
        );
        $rows = [];
        foreach (graph::layers(array_keys($cards), $edges) as $layer) {
            array_push($rows, ...array_chunk($layer, self::COLUMNS));
        }
        $columns = $rows ? max(array_map('count', $rows)) : 1;
        $width = $columns * (self::WIDTH + self::GAPX) + self::GAPX;
        $nodes = $this->place($rows, $cards, $width);
        return [
            'hascards' => (bool) $cards,
            'nodes' => array_values($nodes),
            'lines' => $this->lines($edges, $nodes, $cards),
            'hasrules' => (bool) $edges,
            'width' => $width,
            'height' => count($rows) * (self::HEIGHT + self::GAPY) + 24,
            'nodewidth' => self::WIDTH,
            'nodeheight' => self::HEIGHT,
        ];
    }

    /**
     * Gives every section its place, with each row in the middle.
     *
     * @param array $rows Lists of section ids.
     * @param array $cards Cards by section id.
     * @param int $width Width of the map.
     * @return array
     */
    private function place(array $rows, array $cards, int $width): array {
        $nodes = [];
        foreach ($rows as $row => $sectionids) {
            $used = count($sectionids) * (self::WIDTH + self::GAPX) - self::GAPX;
            foreach ($sectionids as $column => $sectionid) {
                $nodes[$sectionid] = $cards[$sectionid] + [
                    'x' => (int) (($width - $used) / 2) + $column * (self::WIDTH + self::GAPX),
                    'y' => 12 + $row * (self::HEIGHT + self::GAPY),
                ];
            }
        }
        return $nodes;
    }

    /**
     * Lines between the sections.
     *
     * @param array $edges Rules.
     * @param array $nodes Placed sections.
     * @param array $cards Cards by section id.
     * @return array
     */
    private function lines(array $edges, array $nodes, array $cards): array {
        $lines = [];
        foreach ($edges as $edge) {
            $from = $nodes[$edge['source']];
            $to = $nodes[$edge['target']];
            $x1 = $from['x'] + self::WIDTH / 2;
            $y1 = $from['y'] + self::HEIGHT;
            $x2 = $to['x'] + self::WIDTH / 2;
            $y2 = $to['y'];
            $bend = ($y2 - $y1) / 2;
            $lines[] = [
                'path' => sprintf('M %d %d C %d %d, %d %d, %d %d', $x1, $y1, $x1, $y1 + $bend, $x2, $y2 - $bend, $x2, $y2),
                'isopen' => $cards[$edge['target']]['state'] !== 'locked',
            ];
        }
        return $lines;
    }
}
