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
 * Side panel of a section with questions, study pod and practice.
 *
 *
 * @module     format_atlas/drawer
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as FocusLock from 'core/local/aria/focuslock';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import Notification from 'core/notification';
import {fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {countdown} from 'format_atlas/live';
import {call} from 'format_atlas/repository';

let course = 0;
let section = 0;
let overlay = null;
let opener = null;

/**
 * Closes the panel.
 */
const close = () => {
    if (!overlay) {
        return;
    }
    FocusLock.untrapFocus();
    overlay.remove();
    overlay = null;
    document.body.classList.remove('atlas-noscroll');
    opener?.focus();
};

/**
 * Reads the content of the panel.
 */
const load = async() => {
    const mine = overlay;
    const {html} = await call('get_drawer', {courseid: course, sectionid: section});
    // Meanwhile the panel may be closed, or open for another section.
    if (overlay && overlay === mine) {
        const panel = overlay.querySelector('.atlas-drawer');
        const top = panel.scrollTop;
        await Templates.replaceNodeContents(panel, html, '');
        panel.scrollTop = top;
        countdown(panel);
        panel.setAttribute('aria-busy', 'false');
    }
};

/**
 * Opens the panel.
 *
 * @param {Number} courseid Course id.
 * @param {Number} sectionid Section id.
 * @param {HTMLElement|null} button Button that gets the focus back.
 */
export const open = async(courseid, sectionid, button = null) => {
    close();
    const pending = new Pending('format_atlas/drawer:open');
    course = courseid;
    section = sectionid;
    opener = button;
    const comfort = document.querySelector('[data-atlas="root"]')?.className ?? 'format-atlas-root';
    const mine = document.createElement('div');
    overlay = mine;
    overlay.className = `${comfort} atlas-overlay atlas-overlay-side`.replace('is-focus', '');
    overlay.innerHTML = '<div class="atlas-drawer" role="dialog" aria-modal="true" aria-labelledby="atlas-drawer-title"'
        + ' aria-busy="true" tabindex="-1"><div class="atlas-skeleton"></div></div>';
    document.body.append(overlay);
    document.body.classList.add('atlas-noscroll');
    const panel = overlay.querySelector('.atlas-drawer');
    FocusLock.trapFocus(panel);
    panel.focus();
    try {
        await load();
        if (overlay === mine) {
            overlay.querySelector('[data-atlas-drawer="close"]')?.focus();
        }
    } catch (error) {
        if (overlay === mine) {
            close();
            fail(error);
        }
    }
    pending.resolve();
};

/**
 * Does something in the panel and draws it again.
 *
 * @param {HTMLElement} control Button or form that is locked meanwhile.
 * @param {Function} action Work.
 * @param {String} message Key of the text that confirms it.
 */
const run = async(control, action, message = '') => {
    const pending = new Pending('format_atlas/drawer:run');
    const mine = overlay;
    const buttons = control.matches('button') ? [control] : [...control.querySelectorAll('button')];
    buttons.forEach((button) => {
        button.disabled = true;
    });
    try {
        await action();
        if (message) {
            addToast(await getString(message, 'format_atlas'), {type: 'success'});
        }
        if (overlay && overlay === mine) {
            await load();
            overlay?.querySelector('.atlas-drawer').focus();
        }
    } catch (error) {
        buttons.forEach((button) => {
            button.disabled = false;
        });
        fail(error);
    }
    pending.resolve();
};

/**
 * Handles the buttons of the panel.
 *
 * @param {HTMLElement} button Button.
 */
const act = async(button) => {
    const id = parseInt(button.dataset.id ?? '0', 10);
    const ids = {courseid: course, id};
    const place = {courseid: course, sectionid: section};
    switch (button.dataset.atlasDrawer) {
        case 'close':
            close();
            break;
        case 'vote':
            run(button, () => call('vote_question', {...ids, wanted: button.getAttribute('aria-pressed') !== 'true'}));
            break;
        case 'join':
            run(button, () => call('set_pod', {...place, join: true}));
            break;
        case 'leave':
            run(button, () => call('set_pod', {...place, join: false}));
            break;
        case 'agree':
        case 'hide':
            run(button, () => call('set_presence', {courseid: course, agree: button.dataset.atlasDrawer === 'agree'}));
            break;
        case 'delete':
            try {
                await Notification.deleteCancelPromise(getString('delete'), getString('qa_delete', 'format_atlas'));
            } catch (cancelled) {
                return;
            }
            run(button, () => call('delete_question', ids));
            break;
    }
};

/**
 * Listens to the page.
 *
 * @param {Number} courseid Course id.
 */
export const init = (courseid) => {
    document.addEventListener('click', (event) => {
        const starter = event.target.closest('[data-atlas-action="drawer"]');
        const button = event.target.closest('[data-atlas-drawer]');
        if (starter) {
            open(courseid, parseInt(starter.dataset.sectionid, 10), starter);
        } else if (button && overlay?.contains(button)) {
            act(button);
        } else if (event.target === overlay) {
            close();
        }
    });
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-atlas-form]');
        if (!form || !overlay?.contains(form)) {
            return;
        }
        event.preventDefault();
        if (form.dataset.atlasForm === 'ask') {
            run(form, () => call('ask_question', {
                courseid: course, sectionid: section, title: form.elements.title.value, body: form.elements.body.value,
            }), 'qa_sent');
        } else {
            run(form, () => call('resolve_question', {
                courseid: course,
                id: parseInt(form.dataset.id, 10),
                answer: form.elements.answer.value,
                pin: form.elements.pin.checked,
            }), 'saved');
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && overlay && !document.querySelector('.modal.show')) {
            close();
        }
    });
    const wanted = parseInt(new URL(window.location.href).searchParams.get('atlasdrawer') ?? '0', 10);
    if (wanted) {
        open(courseid, wanted);
    }
};
