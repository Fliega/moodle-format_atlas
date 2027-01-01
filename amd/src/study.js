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
 * Study time, short signals of learners and hints for teachers.
 *
 *
 * @module     format_atlas/study
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import Notification from 'core/notification';
import {fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {consent} from 'format_atlas/ai';
import {call} from 'format_atlas/repository';

const BEAT = 60000;
const IDLE = 150000;
let active = Date.now();

/**
 * Section that somebody works on, 0 on the overview.
 *
 * @returns {Number}
 */
const currentSection = () => {
    const box = document.querySelector('[data-atlas="focus"]') ?? document.querySelector('[data-atlas="root"][data-sectionid]');
    return parseInt(box?.dataset.sectionid ?? '0', 10);
};

/**
 * Sends a sign of life every minute, but only while the page is visible and in use or the study timer runs.
 *
 * @param {Number} courseid Course id.
 * @param {Function} isStudying Whether the study timer runs.
 */
const startBeat = (courseid, isStudying) => {
    let failures = 0;
    ['pointerdown', 'pointermove', 'keydown', 'scroll'].forEach((name) => {
        document.addEventListener(name, () => {
            active = Date.now();
        }, {passive: true, capture: true});
    });
    const beat = () => {
        // Nothing is sent from a hidden page: with an ended session, it would end a new login in another tab.
        const sectionid = currentSection();
        const isUsed = Date.now() - active < IDLE || isStudying();
        if (document.visibilityState !== 'visible' || !isUsed || !sectionid || failures > 2) {
            return;
        }
        // Study time is not worth a message when the network is down. After three failures it stops until the next page.
        call('heartbeat', {courseid, sectionid}).then(() => {
            failures = 0;
            return failures;
        }).catch(() => {
            failures++;
        });
    };
    beat();
    window.setInterval(beat, BEAT);
    // Somebody who comes back may have logged in again in another tab.
    document.addEventListener('visibilitychange', () => {
        failures = 0;
    });
};

/**
 * Stores a signal.
 *
 * @param {Number} courseid Course id.
 * @param {HTMLElement} button Button.
 */
const signal = async(courseid, button) => {
    const pending = new Pending('format_atlas/study:signal');
    const group = button.closest('[data-atlas="signals"]');
    const buttons = [...group.querySelectorAll('[data-atlas-signal]')];
    buttons.forEach((other) => {
        other.disabled = true;
    });
    try {
        const stored = await call('set_signal', {
            courseid,
            sectionid: parseInt(group.dataset.sectionid, 10),
            cmid: parseInt(group.dataset.cmid, 10),
            signal: button.dataset.atlasSignal,
            // What the person wants to see, so that a second try never takes back what the first one has stored.
            wanted: button.getAttribute('aria-pressed') !== 'true',
        });
        buttons.forEach((other) => other.setAttribute('aria-pressed', String(other.dataset.atlasSignal === stored)));
        addToast(await getString(stored ? 'signal_thanks' : 'signal_removed', 'format_atlas'));
    } catch (error) {
        fail(error);
    }
    buttons.forEach((other) => {
        other.disabled = false;
    });
    button.focus();
    pending.resolve();
};

/**
 * Improves a section after asking.
 *
 * @param {Number} courseid Course id.
 * @param {HTMLElement} button Button.
 */
const heal = async(courseid, button) => {
    const action = button.dataset.atlasHeal;
    try {
        await Notification.saveCancelPromise(
            getString(`heal_${action}`, 'format_atlas'),
            getString(`heal_${action}_ask`, 'format_atlas'),
            getString('continue')
        );
    } catch (cancelled) {
        return;
    }
    button.disabled = true;
    try {
        await call('heal_section', {courseid, sectionid: parseInt(button.dataset.sectionid, 10), action});
        window.location.reload();
    } catch (error) {
        button.disabled = false;
        fail(error);
    }
};

/**
 * Confirms a section.
 *
 * @param {Number} courseid Course id.
 * @param {HTMLElement} button Button.
 */
const confirm = async(courseid, button) => {
    const pending = new Pending('format_atlas/study:confirm');
    button.disabled = true;
    try {
        const {html} = await call('confirm_section', {courseid, sectionid: parseInt(button.dataset.atlasSignoff, 10)});
        await Templates.replaceNode(button.closest('[data-atlas="signoff"]'), html, '');
    } catch (error) {
        button.disabled = false;
        fail(error);
    }
    pending.resolve();
};

/**
 * Replaces the list of what was missed by a text of the AI provider of the site.
 *
 * @param {Number} courseid Course id.
 * @param {HTMLElement} button Button.
 */
const summarise = async(courseid, button) => {
    button.disabled = true;
    try {
        if (await consent(parseInt(document.querySelector('[data-atlas="root"]').dataset.userid, 10))) {
            const text = await call('write_catchup', {courseid});
            const box = document.createElement('p');
            box.className = 'atlas-plain';
            box.textContent = `${text}\n\n${await getString('ai_written', 'format_atlas')}`;
            // The list stays: it comes from the course itself and is always right.
            document.querySelector('[data-atlas="catchup-text"]').prepend(box);
            button.remove();
        }
    } catch (error) {
        fail(error);
    }
    button.disabled = false;
};

/**
 * Listens to the page.
 *
 * @param {Number} courseid Course id.
 * @param {Function} isStudying Whether the study timer runs.
 */
export const init = (courseid, isStudying) => {
    document.addEventListener('click', (event) => {
        const chosen = event.target.closest('[data-atlas-signal]');
        const healing = event.target.closest('[data-atlas-heal]');
        if (chosen) {
            signal(courseid, chosen);
        } else if (healing) {
            heal(courseid, healing);
        }
        const signing = event.target.closest('[data-atlas-signoff]');
        const asking = event.target.closest('[data-atlas-ai="catchup"]');
        if (signing) {
            confirm(courseid, signing);
        } else if (asking) {
            summarise(courseid, asking);
        }
    });
    if (document.querySelector('[data-atlas="root"][data-learner="1"]')) {
        startBeat(courseid, isStudying);
    }
};
