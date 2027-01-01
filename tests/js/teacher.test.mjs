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
 * What teachers do: the dialog for the setup, rules, and the screen in the room.
 *
 * @module     format_atlas/tests
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, page, refusal, seen, server, settle, template, texts, type} from './kit/moodle.mjs';
import {calls, notice, press, stayed} from './site.mjs';

afterEach(() => mock.timers.reset());

const dock = async(url) => {
    page(`<section data-atlas="dock" data-userid="3">
        <button id="setup" data-atlas-dock="kickstart">Setup</button><button id="fill" data-atlas-dock="beautify">Fill in</button>
        <button id="minutes" data-atlas-dock="minutes" data-sectionid="12">Minutes</button>
        <button id="unrule" data-atlas-dock="unrule" data-id="5">Remove</button><div data-atlas="pacing">Old</div>
        <template data-atlas="kickstart">${template('format_atlas/local/kickstart', {
        archetypes: [{value: 'academic', name: 'Academic', active: true}], themes: [{value: 'stem', name: 'Science', active: true}],
    })}</template></section>`, {url: url ?? 'https://moodle.test/course/view.php?id=2'});
    (await load('dock')).init(2);
    await settle();
};
const error = () => document.querySelector('[data-atlas="wizard-error"]').textContent;
const next = '[data-atlas-wizard="next"]';

test('setup: from the outline to the finished course', async() => {
    await dock('https://moodle.test/course/view.php?id=2&atlastool=kickstart');
    await press('#setup', 2);
    assert.equal(seen.modals.length, 2);
    seen.modals.pop().hide();
    await press(next);
    await press(next);
    assert.equal(error(), texts.error_outlineempty);
    const outline = document.querySelector('.modal [name="outline"]');
    type(outline, 'Week 1: If a<b - 45 min');

    for (const [state, text] of [['refused', 'error_network'], ['down', 'error_network'], ['loggedout', 'error_session']]) {
        server.state = state;
        await press(next);
        assert.deepEqual([error(), document.querySelector(next).disabled, stayed()], [texts[text], false, true], state);
    }
    server.state = 'ok';
    server.answers({kickstart: refusal('error_outline', texts.error_outline)});
    await press(next);
    assert.equal(error(), texts.error_outline);
    server.answers({kickstart: ({preview}) => ({html: preview ? '<p id="preview">One</p>' : '<p id="done">Done</p>', sections: 1})});
    server.requests.length = 0;
    await press(next);
    assert.deepEqual([error(), document.querySelector('#preview').textContent], ['', 'One']);
    await press(next, 2);
    assert.deepEqual(server.requests.map(({args}) => [args.preview ?? false, args.outline]), [
        [true, 'Week 1: If a<b - 45 min'], [false, 'Week 1: If a<b - 45 min'],
    ]);
    assert.deepEqual(seen.went, ['https://moodle.test/course/view.php?id=2']);
});

test('a double click opens one window, and the button works again afterwards', async() => {
    await dock();
    server.answers({kickstart: {html: '<p>Report</p>', sections: 0}, get_pacing: {html: 'New', sections: []}});
    await press('#minutes', 2);
    assert.equal(seen.modals.length, 1);
    await press('#fill', 2);
    assert.deepEqual([seen.modals.length, calls()], [2, ['kickstart', 'get_pacing']]);
    await press('#fill');
    assert.equal(seen.modals.length, 3);
});

test('a rule is removed after a question, and can be tried again', async() => {
    await dock();
    server.answers({delete_rule: true});
    await press('#unrule');
    seen.questions[0].answer(false);
    await settle();
    assert.deepEqual(calls(), []);
    await press('#unrule');
    server.state = 'refused';
    seen.questions[1].answer(true);
    await settle();
    assert.deepEqual([notice(), seen.went], [texts.error_network, []]);
    server.state = 'ok';
    await press('#unrule');
    seen.questions[2].answer(true);
    await settle();
    assert.deepEqual(seen.went, ['reload']);
});

test('an existing course needs no outline', async() => {
    await dock();
    await press('#setup');
    await press(next);
    const box = document.querySelector('.modal [name="source"][value="existing"]');
    box.checked = true;
    box.dispatchEvent(new Event('change', {bubbles: true}));
    assert.equal(document.querySelector('.modal [data-atlas="outline-box"]').hidden, true);
    await press(next);
    assert.deepEqual([calls(), document.querySelector('.modal [data-atlas="wizard-preview"]').textContent], [[], texts.wizard_existing_check]);
});

test('the screen in the room goes on after the network was away', async() => {
    page(`<div data-atlas="screen"><form data-atlas-live="timer"><input name="minutes" value="5"><input name="label" value="Break"></form>
        <button data-atlas-live="stop"></button><button data-atlas-live="full"></button>
        <div data-atlas="screen-body">Old</div><p data-atlas="screen-error"></p></div>`);
    document.visibilityState = 'visible';
    mock.timers.enable({apis: ['setInterval']});
    server.answers({get_live: {html: '<p>12 people</p>'}});
    (await load('live')).initScreen(2, 12);
    await settle();
    // No text can be fetched while the network is away.
    const strings = globalThis.stubsOfMoodle('core/str');
    strings.getString = () => Promise.reject(new Error('offline'));
    const message = () => document.querySelector('[data-atlas="screen-error"]').textContent;
    for (const [state, text] of [['refused', texts.live_offline], ['loggedout', texts.error_session], ['ok', '']]) {
        server.state = state;
        mock.timers.tick(15000);
        await settle();
        assert.deepEqual([message(), stayed()], [text, true], state);
    }
    assert.equal(document.querySelector('[data-atlas="screen-body"]').textContent, '12 people');

    // After the end of the session nothing is sent from a hidden page, and it goes on at once when it is in sight again.
    server.state = 'loggedout';
    mock.timers.tick(15000);
    await settle();
    document.visibilityState = 'hidden';
    document.dispatchEvent(new Event('visibilitychange'));
    server.requests.length = 0;
    mock.timers.tick(60000);
    await settle();
    assert.deepEqual(server.requests, []);
    server.state = 'ok';
    document.visibilityState = 'visible';
    document.dispatchEvent(new Event('visibilitychange'));
    await settle();
    assert.deepEqual([server.requests.length, message()], [1, '']);
});

test('insights: one box chooses everybody who has stopped', async() => {
    page(`<div data-atlas="insights"><input type="checkbox" data-atlas-insights="stalled">
        <input type="checkbox" class="one" data-stalled="1"><input type="checkbox" class="one"></div>`);
    (await load('insights')).init();
    const all = document.querySelector('[data-atlas-insights]');
    all.checked = true;
    all.dispatchEvent(new Event('change', {bubbles: true}));
    assert.deepEqual([...document.querySelectorAll('.one')].map((box) => box.checked), [true, false]);
});
