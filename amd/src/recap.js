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

/**
 * Saves the recap as a picture. It is drawn in the browser and sent nowhere.
 *
 *
 * @module     format_atlas/recap
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const WIDTH = 1080;
const PAD = 80;

/**
 * Breaks a text into lines.
 *
 * @param {CanvasRenderingContext2D} pen Drawing.
 * @param {String} text Text.
 * @param {Number} width Width in pixels.
 * @returns {String[]}
 */
const wrap = (pen, text, width) => {
    const lines = [''];
    text.split(/\s+/).forEach((word) => {
        const line = `${lines[lines.length - 1]} ${word}`.trim();
        if (pen.measureText(line).width > width && lines[lines.length - 1]) {
            lines.push(word);
        } else {
            lines[lines.length - 1] = line;
        }
    });
    return lines;
};

/**
 * Draws the picture and saves it.
 *
 * @param {HTMLElement} box Figures.
 */
const save = (box) => {
    const font = window.getComputedStyle(document.body).fontFamily;
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = 1350;
    const pen = canvas.getContext('2d');
    const gradient = pen.createLinearGradient(0, 0, WIDTH, canvas.height);
    gradient.addColorStop(0, '#12355b');
    gradient.addColorStop(1, '#0b7a75');
    pen.fillStyle = gradient;
    pen.fillRect(0, 0, WIDTH, canvas.height);
    pen.fillStyle = '#fff';
    pen.textBaseline = 'top';
    pen.font = `700 60px ${font}`;
    let top = PAD;
    wrap(pen, box.dataset.course, WIDTH - 2 * PAD).slice(0, 3).forEach((line) => {
        pen.fillText(line, PAD, top);
        top += 72;
    });
    top += 40;
    box.querySelectorAll('[data-atlas-stat]').forEach((stat) => {
        pen.font = `700 76px ${font}`;
        pen.fillText(stat.querySelector('.atlas-stat-value').textContent.trim(), PAD, top);
        top += 88;
        pen.font = `400 34px ${font}`;
        wrap(pen, stat.querySelector('.atlas-stat-label').textContent.trim(), WIDTH - 2 * PAD).slice(0, 2).forEach((line) => {
            pen.fillText(line, PAD, top);
            top += 42;
        });
        top += 36;
    });
    const link = document.createElement('a');
    link.download = 'recap.png';
    link.href = canvas.toDataURL('image/png');
    link.click();
};

/**
 * Listens to the page.
 */
export const init = () => {
    document.querySelector('[data-atlas-recap="save"]')?.addEventListener('click', () => {
        save(document.querySelector('[data-atlas="recap"]'));
    });
};
