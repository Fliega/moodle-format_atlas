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
 * Goes on to the next activity after a short countdown, unless the learner wants to stay.
 *
 * @module     format_atlas/upnext
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Notification from 'core/notification';
import {isStill} from 'format_atlas/comfort';

const SECONDS = 5;
const STAY = 'format_atlas_stay';
let timer = null;

/**
 * Stops the countdown.
 */
const stop = () => {
    window.clearInterval(timer);
    timer = null;
};

/**
 * Whether the learner chose to stay earlier in this visit.
 *
 * @returns {Boolean}
 */
const wantsToStay = () => {
    try {
        return window.sessionStorage.getItem(STAY) === '1';
    } catch (error) {
        return false;
    }
};

/**
 * Starts the countdown.
 *
 * @param {HTMLElement} box Element with the next activity.
 * @param {Function} go Opens the next activity.
 */
export const start = (box, go) => {
    if (!box || timer || wantsToStay() || isStill()) {
        return;
    }
    const label = box.querySelector('[data-atlas="upnext-label"]');
    const stay = box.querySelector('[data-atlas-action="upnext-stay"]');
    const before = label.textContent;
    let left = SECONDS;
    const tick = () => {
        if (left <= 0) {
            stop();
            go();
            return;
        }
        getString('upnext_in', 'format_atlas', left).then((text) => {
            if (timer) {
                label.textContent = text;
            }
            return text;
        }).catch(Notification.exception);
        left--;
    };
    label.setAttribute('role', 'status');
    stay.hidden = false;
    stay.addEventListener('click', () => {
        stop();
        stay.hidden = true;
        label.textContent = before;
        try {
            window.sessionStorage.setItem(STAY, '1');
        } catch (error) {
            // Without storage the countdown starts again next time.
        }
    }, {once: true});
    timer = window.setInterval(tick, 1000);
    tick();
};
