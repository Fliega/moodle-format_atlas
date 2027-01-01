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
 * Live sessions: the screen in the room, countdowns and the question before a session.
 *
 *
 * @module     format_atlas/live
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';
import {explain, fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {call} from 'format_atlas/repository';

const REFRESH = 15000;

/**
 * Runs the countdowns below an element. They end by themselves when the element is replaced.
 *
 * @param {HTMLElement} root Element.
 */
export const countdown = (root) => {
    root.querySelectorAll('[data-atlas-countdown]').forEach((box) => {
        const end = Date.now() + 1000 * parseInt(box.dataset.atlasCountdown, 10);
        const clock = box.querySelector('.atlas-countdown-clock');
        const show = () => {
            const left = Math.max(0, Math.round((end - Date.now()) / 1000));
            clock.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
            box.classList.toggle('is-over', left === 0);
            if (left && box.isConnected) {
                window.setTimeout(show, 1000);
            }
        };
        show();
    });
};

/**
 * Screen in the room.
 *
 * @param {Number} courseid Course id.
 * @param {Number} sectionid Section id.
 */
export const initScreen = (courseid, sectionid) => {
    const screen = document.querySelector('[data-atlas="screen"]');
    const body = screen.querySelector('[data-atlas="screen-body"]');
    const error = screen.querySelector('[data-atlas="screen-error"]');
    let last = '';
    let running = false;
    let offline = '';
    // Read now, because without a network there is no way to get it later.
    getStrings([{key: 'live_offline', component: 'format_atlas'}]).then(([text]) => {
        offline = text;
        return text;
    }).catch(fail);
    const load = async() => {
        // A slow server must not collect requests.
        if (running || document.visibilityState !== 'visible') {
            return;
        }
        running = true;
        try {
            const {html} = await call('get_live', {courseid, sectionid});
            if (html !== last) {
                last = html;
                await Templates.replaceNodeContents(body, html, '');
                countdown(body);
            }
            error.textContent = '';
        } catch (problem) {
            error.textContent = problem.errorcode ? explain(problem) : offline;
        }
        running = false;
    };
    const setTimer = async(minutes, label) => {
        const pending = new Pending('format_atlas/live:timer');
        try {
            await call('set_timer', {courseid, sectionid, minutes, label});
            await load();
        } catch (problem) {
            fail(problem);
        }
        pending.resolve();
    };
    screen.querySelector('[data-atlas-live="timer"]').addEventListener('submit', (event) => {
        event.preventDefault();
        setTimer(parseInt(event.target.elements.minutes.value, 10), event.target.elements.label.value);
    });
    screen.querySelector('[data-atlas-live="stop"]').addEventListener('click', () => setTimer(0, ''));
    screen.querySelector('[data-atlas-live="full"]').addEventListener('click', () => {
        screen.requestFullscreen?.().catch(fail);
    });
    countdown(body);
    window.setInterval(load, REFRESH);
    // While the page is hidden nothing is sent, so that an ended session does not disturb a login in another tab.
    document.addEventListener('visibilitychange', load);
};

/**
 * Box of the learners.
 *
 * @param {Number} courseid Course id.
 */
export const init = (courseid) => {
    countdown(document);
    document.addEventListener('submit', async(event) => {
        const form = event.target.closest('[data-atlas-live="note"]');
        if (!form) {
            return;
        }
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            await call('set_muddiest', {courseid, sectionid: parseInt(form.dataset.sectionid, 10), note: form.elements.note.value});
            addToast(await getString('live_thanks', 'format_atlas'), {type: 'success'});
        } catch (problem) {
            fail(problem);
        }
        button.disabled = false;
    });
};
