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
 * Command search: finds sections, activities, topics, views, reading aids and tools.
 *
 * @module     format_atlas/palette
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as FocusLock from 'core/local/aria/focuslock';
import {fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {call} from 'format_atlas/repository';
import {toggle} from 'format_atlas/comfort';

const LIMIT = 30;
let entries = null;
let overlay = null;
let opener = null;
let shown = [];
let listener = null;
let current = 0;
let opening = false;

/**
 * How well a text fits what was typed: whole words first, then letters in the right order.
 *
 * @param {String} text Text of an entry.
 * @param {String} query What was typed.
 * @returns {Number} 0 when it does not fit.
 */
export const score = (text, query) => {
    const haystack = text.toLocaleLowerCase();
    const needle = query.trim().toLocaleLowerCase();
    if (needle === '') {
        return 1;
    }
    const position = haystack.indexOf(needle);
    if (position === 0) {
        return 100;
    }
    if (position > 0) {
        return haystack[position - 1] === ' ' ? 80 : 60;
    }
    let index = -1;
    let gaps = 0;
    for (const letter of needle) {
        const next = haystack.indexOf(letter, index + 1);
        if (next < 0) {
            return 0;
        }
        gaps += next - index - 1;
        index = next;
    }
    return Math.max(1, 40 - gaps);
};

/**
 * Closes the window.
 */
const close = () => {
    if (overlay) {
        FocusLock.untrapFocus();
        window.removeEventListener('keydown', listener, true);
        overlay.remove();
        overlay = null;
        opener?.focus();
    }
};

/**
 * Marks an entry as chosen.
 *
 * @param {Number} index Number in the list.
 */
const choose = (index) => {
    const options = [...overlay.querySelectorAll('[role="option"]')];
    if (!options.length) {
        return;
    }
    current = (index + options.length) % options.length;
    options.forEach((option, number) => option.setAttribute('aria-selected', number === current ? 'true' : 'false'));
    overlay.querySelector('input').setAttribute('aria-activedescendant', options[current].id);
    options[current].scrollIntoView({block: 'nearest'});
};

/**
 * Draws the entries that fit.
 *
 * @param {String} query What was typed.
 */
const draw = (query) => {
    shown = entries
        .map((entry) => ({entry, value: Math.max(score(entry.label, query), score(entry.hint, query) / 2)}))
        .filter((item) => item.value > 0)
        .sort((a, b) => b.value - a.value)
        .slice(0, LIMIT)
        .map((item) => item.entry);
    const list = overlay.querySelector('[role="listbox"]');
    list.replaceChildren(...shown.map((entry, index) => {
        const option = document.createElement('li');
        option.id = `atlas-palette-${index}`;
        option.setAttribute('role', 'option');
        const label = document.createElement('span');
        label.textContent = entry.label;
        const hint = document.createElement('span');
        hint.className = 'small atlas-muted';
        hint.textContent = entry.hint ? `${entry.group} · ${entry.hint}` : entry.group;
        option.append(label, hint);
        return option;
    }));
    overlay.querySelector('.atlas-palette-empty').hidden = shown.length > 0;
    overlay.querySelector('input').removeAttribute('aria-activedescendant');
    choose(0);
};

/**
 * Does what an entry stands for.
 *
 * @param {Object} entry Entry.
 * @param {Function} showLens Shows a view.
 */
const run = (entry, showLens) => {
    if (!entry) {
        return;
    }
    close();
    if (entry.action === 'lens') {
        showLens(entry.value);
    } else if (entry.action === 'comfort') {
        toggle(entry.value);
    } else if (entry.url) {
        window.location.assign(entry.url);
    }
};

/**
 * Keys inside the window.
 *
 * @param {KeyboardEvent} event Event.
 * @param {Function} showLens Shows a view.
 */
const onKey = (event, showLens) => {
    const actions = {
        ArrowDown: () => choose(current + 1),
        ArrowUp: () => choose(current - 1),
        Enter: () => run(shown[current], showLens),
        Escape: close,
    };
    const isButton = event.target.closest('button') !== null;
    if (actions[event.key] && !(isButton && event.key === 'Enter')) {
        event.preventDefault();
        event.stopPropagation();
        actions[event.key]();
    }
};

/**
 * Opens the window.
 *
 * @param {Number} courseid Course id.
 * @param {Function} showLens Shows a view.
 */
export const open = async(courseid, showLens) => {
    if (overlay || opening) {
        return;
    }
    opening = true;
    const pending = new Pending('format_atlas/palette:open');
    opener = document.activeElement;
    try {
        const [found, {html}] = await Promise.all([
            entries ?? call('get_palette', {courseid}),
            Templates.renderForPromise('format_atlas/local/palette', {}),
        ]);
        entries = found;
        const holder = document.createElement('div');
        holder.innerHTML = html;
        overlay = holder.querySelector('[data-atlas="palette"]');
        document.body.append(overlay);
        const input = overlay.querySelector('input');
        input.addEventListener('input', () => draw(input.value));
        // Boost handles the keys of every combobox on its way down to the field, and fails without an option of its own.
        listener = (event) => overlay.contains(event.target) && onKey(event, showLens);
        window.addEventListener('keydown', listener, true);
        overlay.addEventListener('click', (event) => {
            const option = event.target.closest('[role="option"]');
            if (option) {
                run(shown[[...option.parentElement.children].indexOf(option)], showLens);
            } else if (event.target === overlay || event.target.closest('[data-atlas-action="palette-close"]')) {
                close();
            }
        });
        draw('');
        FocusLock.trapFocus(overlay.querySelector('[role="dialog"]'));
        input.focus();
    } catch (error) {
        fail(error);
    }
    opening = false;
    pending.resolve();
};
