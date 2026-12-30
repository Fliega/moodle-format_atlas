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
 * Buttons that copy a text.
 *
 *
 * @module     format_atlas/copy
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import Notification from 'core/notification';

/**
 * Copies the text of a field.
 *
 * @param {HTMLInputElement} field Field.
 */
const copy = async(field) => {
    field.select();
    try {
        // Browsers offer the clipboard on https only.
        await navigator.clipboard.writeText(field.value);
        addToast(await getString('copied', 'format_atlas'), {type: 'success'});
    } catch (error) {
        addToast(await getString('copy_byhand', 'format_atlas'), {type: 'info'});
    }
};

/**
 * Listens to the page.
 */
export const init = () => {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-atlas-copy]');
        if (button) {
            copy(document.getElementById(button.dataset.atlasCopy)).catch(Notification.exception);
        }
    });
};
