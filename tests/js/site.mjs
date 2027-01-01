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
 * Pages of a course as the server prints them, for the tests of the scripts.
 *
 * @module     format_atlas/tests
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, seen, server, settle, template} from './kit/moodle.mjs';

/** A question in the panel of a section. */
export const thread = (more = {}) => ({
    id: 41, title: 'Is p<0.05 enough?', body: 'With n<30 people', answer: '', resolved: false, pinned: false, votes: 2, voted: false,
    canvote: true, canresolve: false, candelete: false, mine: false, author: 'Ann', time: '12/12/26', ...more,
});

/** The panel of a section. */
export const panel = (threads = [thread()], more = {}) => ({html: template('format_atlas/local/drawer', {
    name: 'Sampling', sectionid: 12, hasqa: true, islearner: true, hasthreads: threads.length > 0, threads, ...more,
})});

/** An activity in the focus view. */
export const activity = (id, name, more = {}) => ({html: template('format_atlas/lenses/focus', {current: {
    id, name, type: 'Page', sectionid: 12, sectionname: 'Sampling', sectionurl: '#', minutes: '12 min', canmark: true, url: `#${id}`,
    steps: [{id, name, iscurrent: true, url: '#'}], next: {id: id + 1, name: 'Quiz & more', url: '#', type: 'Quiz'}, ...more,
}})});

/** Opens the course page of a learner. */
export const learner = async(html = '', url = 'https://moodle.test/course/view.php?id=2') => {
    page(`<div class="format-atlas-root" data-atlas="root" data-courseid="2" data-userid="3" data-ai="1">
        <div data-atlas="lens" data-lens="focus">${html}</div>
        <button id="drawer" data-atlas-action="drawer" data-sectionid="12">Questions</button>
        <button id="other" data-atlas-action="drawer" data-sectionid="13">Questions</button>
        <button id="palette" data-atlas-action="palette">Search</button>
        <button id="refresh" data-atlas-action="refresh" data-sectionid="0">Refresh</button>
        <a href="#" id="timeline" data-atlas-lens="timeline">Timeline</a></div>`, {url});
    window.matchMedia = () => ({matches: false});
    document.activeElement?.blur?.();
    const shell = await load('shell');
    shell.init(2);
    await settle();
    return shell;
};

/** Presses something on the page and waits until everything has settled. */
export const press = async(selector, times = 1) => {
    for (let i = 0; i < times; i++) {
        const found = typeof selector === 'string' ? document.querySelector(selector) : selector;
        found.click();
    }
    await settle();
};

/** Names of the calls so far, without the prefix of the plugin. */
export const calls = () => server.requests.map(({name}) => name.replace('format_atlas_', ''));

/** Text of the message about a lost connection. */
export const notice = () => document.querySelector('.atlas-fail span')?.textContent ?? '';

/** The page is still there, and nothing technical was shown. */
export const stayed = () => seen.signin.length + seen.went.length + seen.exceptions.length === 0;
