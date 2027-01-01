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
 * Tells people that something did not work, also without a network and above an open panel.
 *
 * @module     format_atlas/fail
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Log from 'core/log';
import Notification from 'core/notification';
import {getStrings} from 'core/str';

// Read when the page opens, because without a network there is no way to get them later.
let texts = ['', '', ''];
getStrings([
    {key: 'error_network', component: 'format_atlas'},
    {key: 'closebuttontitle', component: 'core'},
    {key: 'error_session', component: 'format_atlas'},
]).then((strings) => {
    texts = strings;
    return strings;
}).catch(Log.error);

/**
 * Removes the message.
 */
const clear = () => document.querySelector('.atlas-fail')?.remove();

/**
 * What to tell a person about an error. Answers of the server have a text of their own, all others are technical.
 *
 * @param {Object} error Error.
 * @returns {String}
 */
export const explain = (error) => {
    if (error?.errorcode === 'error_session') {
        return texts[2];
    }
    return error?.errorcode ? error.message : texts[0];
};

/**
 * Shows a message for a failed request.
 *
 * @param {Object} error Error.
 */
export const fail = (error) => {
    if ((error?.errorcode && error.errorcode !== 'error_session') || !texts[0]) {
        Notification.exception(error);
        return;
    }
    Log.error(error);
    clear();
    const dialogs = document.querySelectorAll('.atlas-overlay [role="dialog"]');
    const host = dialogs[dialogs.length - 1];
    const box = document.createElement('div');
    box.className = 'format-atlas-root atlas-fail';
    box.setAttribute('role', 'alert');
    const text = document.createElement('span');
    text.textContent = explain(error);
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-link btn-sm p-0';
    button.innerHTML = '<i class="icon fa fa-xmark m-0" aria-hidden="true"></i>';
    button.setAttribute('aria-label', texts[1]);
    button.addEventListener('click', clear);
    box.append(text, button);
    if (host) {
        box.classList.add('is-inside');
        host.prepend(box);
    } else {
        document.body.append(box);
    }
};
