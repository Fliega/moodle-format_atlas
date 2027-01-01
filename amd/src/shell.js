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
 * Course page: changes the view without a reload and connects the other modules.
 *
 * @module     format_atlas/shell
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {call} from 'format_atlas/repository';
import * as Comfort from 'format_atlas/comfort';
import * as Drawer from 'format_atlas/drawer';
import * as Focus from 'format_atlas/focus';
import * as Palette from 'format_atlas/palette';
import * as Live from 'format_atlas/live';
import * as Refresh from 'format_atlas/refresh';
import * as Study from 'format_atlas/study';
import * as UpNext from 'format_atlas/upnext';
import * as WhatIf from 'format_atlas/whatif';

let course = 0;
let request = 0;

/**
 * Shows a view of the course.
 *
 * @param {String} lens Key of the view.
 * @param {Number} cmid Activity for the focus view.
 */
const showLens = async(lens, cmid = 0) => {
    const region = document.querySelector('[data-atlas="lens"]');
    if (!region) {
        window.location.assign(`${M.cfg.wwwroot}/course/view.php?id=${course}&atlaslens=${lens}`);
        return;
    }
    const pending = new Pending('format_atlas/shell:lens');
    const mine = ++request;
    const preview = document.querySelector('[data-atlas="root"]').dataset.preview ?? '';
    region.setAttribute('aria-busy', 'true');
    try {
        const {html} = await call('get_lens', {courseid: course, lens, cmid, preview});
        if (mine === request) {
            await Templates.replaceNodeContents(region, html, '');
            region.dataset.lens = lens;
            document.querySelector('[data-atlas="root"]').classList.toggle('is-focus', lens === 'focus');
            document.querySelectorAll('[data-atlas-lens]').forEach((link) => {
                if (link.dataset.atlasLens === lens) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
            revealLens();
            const url = new URL(window.location.href);
            url.searchParams.set('atlaslens', lens);
            url.searchParams.delete('atlascm');
            window.history.replaceState(window.history.state, '', url);
            Focus.refresh(course);
        }
    } catch (error) {
        if (mine === request) {
            fail(error);
        }
    }
    if (mine === request) {
        region.setAttribute('aria-busy', 'false');
    }
    pending.resolve();
};

/**
 * Moves the bar of the views sideways until the present view is in sight. The page itself does not scroll.
 */
const revealLens = () => {
    const link = document.querySelector('.atlas-lensbar [aria-current]');
    const bar = link?.closest('.atlas-lensbar');
    if (bar && bar.scrollWidth > bar.clientWidth) {
        const place = link.getBoundingClientRect();
        const frame = bar.getBoundingClientRect();
        bar.scrollLeft += place.left + place.width / 2 - frame.left - frame.width / 2;
    }
};

/**
 * Closes open menus when something else is used.
 *
 * @param {Event} event Event.
 */
const closeMenus = (event) => {
    document.querySelectorAll('details.atlas-menu[open]').forEach((menu) => {
        if (!menu.contains(event.target)) {
            menu.open = false;
        }
    });
};

/**
 * Keys for the whole page.
 *
 * @param {KeyboardEvent} event Event.
 */
const onKey = (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 'k') {
        // Editors use the same keys for links.
        if (!event.target.closest('[contenteditable="true"]')) {
            event.preventDefault();
            Palette.open(course, showLens);
        }
    } else if (event.key === 'Escape') {
        const menu = event.target.closest('details.atlas-menu[open]');
        if (menu) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    }
};

/**
 * Starts the page.
 *
 * @param {Number} courseid Course id.
 */
export const init = (courseid) => {
    if (course) {
        return;
    }
    course = courseid;
    document.addEventListener('click', (event) => {
        closeMenus(event);
        const link = event.target.closest('a[data-atlas-lens]');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            showLens(link.dataset.atlasLens);
        } else if (event.target.closest('[data-atlas-action="palette"]')) {
            Palette.open(course, showLens);
        }
        const refresh = event.target.closest('[data-atlas-action="refresh"]');
        if (refresh) {
            Refresh.open(course, parseInt(refresh.dataset.sectionid, 10), refresh);
        }
    });
    document.addEventListener('keydown', onKey);
    if (/Mac|iP(hone|ad)/.test(window.navigator.platform)) {
        document.querySelectorAll('[data-atlas="shortcut"]').forEach((hint) => {
            hint.textContent = '⌘ K';
        });
    }
    revealLens();
    Comfort.init();
    WhatIf.init();
    Focus.init(showLens);
    Focus.refresh(course);
    Drawer.init(course);
    Live.init(course);
    Study.init(course, Focus.isStudying);

    const bar = document.querySelector('.atlas-stepbar');
    const next = bar?.querySelector('[data-atlas="upnext"]');
    if (next) {
        const go = () => window.location.assign(next.dataset.url);
        if (bar.dataset.justdone === '1') {
            UpNext.start(next, go);
        }
        document.addEventListener('core_course:manualcompletiontoggled', (event) => {
            if (event.detail.completed) {
                UpNext.start(next, go);
            } else {
                // Marked by mistake: nobody is taken away from the page.
                UpNext.cancel();
            }
        });
    }
};
