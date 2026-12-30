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
 * Sliders that show the course total for other results and the end of the course at another pace.
 *
 * @module     format_atlas/whatif
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const number = (value, digits) => value.toLocaleString(document.documentElement.lang || undefined, {maximumFractionDigits: digits});

/**
 * Course total in percent.
 *
 * @param {Array} items Objects with share, extra and value.
 * @returns {Number}
 */
export const total = (items) => {
    let sum = 0;
    let weight = 0;
    items.forEach((item) => {
        sum += item.share * item.value;
        weight += item.extra ? 0 : item.share;
    });
    return weight > 0 ? sum / weight : 0;
};

/**
 * Shows the course total for the present position of the sliders.
 *
 * @param {HTMLElement} panel Panel.
 */
const updateTotal = (panel) => {
    const items = [...panel.querySelectorAll('input[type="range"]')].map((input) => ({
        share: parseFloat(input.dataset.share),
        extra: input.dataset.extra === '1',
        value: parseFloat(input.value),
    }));
    panel.querySelector('[data-atlas="whatif-total"]').textContent = `${number(total(items), 1)} %`;
};

/**
 * Shows the end of the course for the present position of the slider.
 *
 * @param {HTMLElement} panel Panel.
 */
const updatePace = (panel) => {
    const perWeek = parseInt(panel.querySelector('input').value, 10);
    const date = new Date();
    date.setDate(date.getDate() + Math.ceil(7 * parseInt(panel.dataset.remaining, 10) / perWeek));
    panel.querySelector('[data-atlas="pace-finish"]').textContent = date.toLocaleDateString(
        document.documentElement.lang || undefined,
        {day: 'numeric', month: 'long', year: 'numeric'}
    );
};

/**
 * Listens to the sliders. They come and go with the view.
 */
export const init = () => {
    document.addEventListener('input', (event) => {
        const slider = event.target.closest('.atlas-slider input[type="range"]');
        if (!slider) {
            return;
        }
        slider.parentElement.querySelector('output').textContent = slider.value;
        const panel = slider.closest('[data-atlas]');
        if (panel.dataset.atlas === 'whatif') {
            updateTotal(panel);
        } else {
            updatePace(panel);
        }
    });
    document.addEventListener('click', (event) => {
        const panel = event.target.closest('[data-atlas-action="whatif-reset"]')?.closest('[data-atlas="whatif"]');
        panel?.querySelectorAll('input[type="range"]').forEach((slider) => {
            slider.value = slider.dataset.start;
            slider.dispatchEvent(new Event('input', {bubbles: true}));
        });
    });
};
