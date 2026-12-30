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
 * Selection of learners on the insights page.
 *
 *
 * @module     format_atlas/insights
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Listens to the page.
 */
export const init = () => {
    const root = document.querySelector('[data-atlas="insights"]');
    root.querySelector('[data-atlas-insights="stalled"]')?.addEventListener('change', (event) => {
        root.querySelectorAll('[data-stalled="1"]').forEach((box) => {
            box.checked = event.target.checked;
        });
    });
};
