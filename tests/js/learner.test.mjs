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
 * What learners do on the page of a course: questions, signals, the next activity, cards and search.
 *
 * @module     format_atlas/tests
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {key, load, page, refusal, seen, send, server, settle, template, texts, type} from './kit/moodle.mjs';
import {activity, calls, learner, notice, panel, press, stayed, thread} from './site.mjs';

afterEach(() => mock.timers.reset());

/** An answer that arrives when the test says so. */
const later = () => {
    let give = null;
    const answer = new Promise((resolve) => {
        give = resolve;
    });
    return {answer, give};
};

const dialogs = () => document.querySelectorAll('.atlas-overlay').length;

test('a question: sent once, and shown in the panel', async() => {
    await learner();
    let threads = [];
    server.answers({get_drawer: () => panel(threads), ask_question: ({title, body}) => {
        threads = [thread({title, body})];
        return 41;
    }});
    await press('#drawer');
    type(document.querySelector('[name="title"]'), 'Is p<0.05 enough?');
    type(document.querySelector('[name="body"]'), 'With n<30 & more');
    const form = document.querySelector('[data-atlas-form="ask"]');
    send(form, 'submit');
    assert.equal(form.querySelector('button').disabled, true);
    await settle();
    assert.deepEqual(server.named('ask_question').map(({args}) => args), [
        {courseid: 2, sectionid: 12, title: 'Is p<0.05 enough?', body: 'With n<30 & more'},
    ]);
    assert.equal(document.querySelector('.atlas-thread h4').textContent, 'Is p<0.05 enough?');
    assert.deepEqual(seen.toasts, [{message: texts.qa_sent, type: 'success'}]);
});

for (const state of ['refused', 'down', 'loggedout']) {
    test(`a question when the server is ${state}: the text stays and can be sent again`, async() => {
        await learner();
        server.answers({get_drawer: panel([]), ask_question: 41});
        await press('#drawer');
        type(document.querySelector('[name="title"]'), 'Why?');
        server.state = state;
        const form = document.querySelector('[data-atlas-form="ask"]');
        send(form, 'submit');
        await settle();
        assert.equal(notice(), texts[state === 'loggedout' ? 'error_session' : 'error_network']);
        assert.deepEqual([form.elements.title.value, form.querySelector('button').disabled, stayed()], ['Why?', false, true]);
        server.state = 'ok';
        send(form, 'submit');
        await settle();
        assert.equal(seen.toasts.length, 1);
    });
}

test('a vote says what the person wants', async() => {
    await learner();
    let voted = false;
    server.answers({get_drawer: () => panel([thread({voted})]), vote_question: ({wanted}) => {
        voted = wanted;
        return 1;
    }});
    await press('#drawer');
    await press('[data-atlas-drawer="vote"]');
    await press('[data-atlas-drawer="vote"]');
    assert.deepEqual(server.named('vote_question').map(({args}) => args.wanted), [true, false]);
});

test('a panel that is closed or changed meanwhile causes no false alarm', async() => {
    await learner();
    server.answers({get_drawer: panel(), vote_question: 3});
    await press('#drawer');
    const slow = later();
    server.answers({vote_question: () => slow.answer});
    await press('[data-atlas-drawer="vote"]');
    key(document.body, 'Escape');
    assert.equal(dialogs(), 0);
    slow.give(3);
    await settle();
    assert.deepEqual([notice(), stayed(), seen.pending], ['', true, []]);

    // The answer for the first section arrives after the panel of the second one.
    const first = later();
    server.answers({get_drawer: ({sectionid}) => (sectionid === 12 ? first.answer : panel([thread({title: 'Second'})]))});
    await press('#drawer');
    await press('#other');
    first.give(panel([thread({title: 'First'})]));
    await settle();
    assert.deepEqual([dialogs(), document.querySelector('.atlas-thread h4').textContent], [1, 'Second']);
});

test('a signal is shown, and a second try takes nothing back', async() => {
    await learner(template('format_atlas/local/signals', {
        sectionid: 12, cmid: 0, buttons: [{signal: 'clear', label: 'Clear'}, {signal: 'dense', label: 'Dense'}],
    }));
    const button = document.querySelector('[data-atlas-signal="dense"]');
    server.state = 'refused';
    await press(button);
    assert.deepEqual([notice(), button.getAttribute('aria-pressed'), button.disabled], [texts.error_network, 'false', false]);
    server.state = 'ok';
    server.answers({set_signal: ({signal, wanted}) => (wanted ? signal : '')});
    await press(button);
    assert.equal(button.getAttribute('aria-pressed'), 'true');
    await press(button);
    assert.equal(button.getAttribute('aria-pressed'), 'false');
    assert.deepEqual(server.named('set_signal').map(({args}) => args.wanted), [true, true, false]);
});

const finish = async() => {
    await learner(activity(7, 'Reading').html);
    server.answers({
        core_completion: {status: true},
        get_lens: ({lens, cmid}) => (lens === 'focus' ? activity(cmid, 'Reading', {done: cmid === 7}) : {html: '<p id="dates">Dates</p>'}),
        get_drawer: panel([]),
    });
    mock.timers.enable({apis: ['setInterval']});
    await press('[data-atlas-action="mark"]');
    assert.equal(document.querySelector('[data-atlas="upnext-label"]').textContent, texts.upnext_in.replace('{$a}', '5'));
};
const shown = () => server.named('get_lens').map(({args}) => args.cmid || args.lens);

test('after an activity the next one opens by itself', async() => {
    await finish();
    mock.timers.tick(5000);
    await settle();
    assert.deepEqual(shown(), [7, 8]);
});

test('whoever stays, chooses another view or starts to write is not taken away', async() => {
    await finish();
    await press('[data-atlas-action="upnext-stay"]');
    mock.timers.tick(9000);
    await settle();
    assert.deepEqual([shown(), document.querySelector('[data-atlas="upnext-label"]').textContent], [[7], texts.upnext]);
    mock.timers.reset();

    await finish();
    mock.timers.tick(2000);
    await press('#timeline');
    mock.timers.tick(9000);
    await settle();
    assert.deepEqual([shown(), document.querySelector('#dates') !== null], [[7, 'timeline'], true]);
    mock.timers.reset();

    await finish();
    await press('#drawer');
    type(document.querySelector('[name="title"]'), 'Why?');
    mock.timers.tick(9000);
    await settle();
    assert.deepEqual([shown(), document.querySelector('[name="title"]').value], [[7], 'Why?']);
});

test('an activity marked by mistake stops the countdown', async() => {
    page(`<div class="atlas-stepbar" data-atlas="root" data-justdone="1"><div data-atlas="upnext" data-url="https://moodle.test/next">
        <span data-atlas="upnext-label">Next</span><button data-atlas-action="upnext-stay" hidden>Stay</button></div></div>`);
    mock.timers.enable({apis: ['setInterval']});
    (await load('shell')).init(2);
    await settle();
    document.dispatchEvent(new CustomEvent('core_course:manualcompletiontoggled', {detail: {completed: false}}));
    mock.timers.tick(9000);
    await settle();
    assert.deepEqual([seen.went, document.querySelector('[data-atlas="upnext-label"]').textContent], [[], 'Next']);
    document.dispatchEvent(new CustomEvent('core_course:manualcompletiontoggled', {detail: {completed: true}}));
    mock.timers.tick(5000);
    await settle();
    assert.deepEqual(seen.went, ['https://moodle.test/next']);
});

test('of two views chosen quickly, the last one is shown', async() => {
    await learner('<a href="#" id="map" data-atlas-lens="skilltree">Map</a>');
    const slow = later();
    server.answers({get_lens: ({lens}) => (lens === 'skilltree' ? slow.answer : {html: '<p>Dates</p>'})});
    await press('#map');
    await press('#timeline');
    slow.give({html: '<p>Map</p>'});
    await settle();
    assert.equal(document.querySelector('[data-atlas="lens"]').textContent, 'Dates');
    assert.match(window.location.href, /atlaslens=timeline/);
});

const CARDS = [{id: 1, section: 'A & B', question: 'If a<b?', answer: 'Yes'}, {id: 2, section: 'C', question: 'n<30?', answer: 'No'}];

test('cards: one window for a double click, each answer once, errors in plain words', async() => {
    await learner();
    server.answers({get_cards: CARDS, review_card: 3, finish_refresh: {html: '<button data-atlas-refresh="close">Close</button>'}});
    await press('#refresh', 2);
    assert.equal(seen.modals.length, 1);
    const box = document.querySelector('[data-atlas="refresh"]');
    assert.equal(box.querySelector('[data-atlas="refresh-question"]').textContent, 'If a<b?');
    await press('[data-atlas-refresh="show"]');
    server.state = 'down';
    await press('[data-atlas-rating="3"]');
    assert.equal(box.querySelector('[data-atlas="refresh-error"]').textContent, texts.error_network);
    server.state = 'ok';
    server.requests.length = 0;
    await press('[data-atlas-rating="3"]', 2);
    assert.deepEqual(server.requests.map(({args}) => [args.id, args.rating]), [[1, 3]]);
    await press('[data-atlas-refresh="show"]');
    key(box, '1');
    await settle();
    await press('[data-atlas-refresh="close"]');
    assert.deepEqual(seen.went, ['reload']);
    // The window can be opened again later.
    await press('#refresh');
    assert.equal(seen.modals.length, 2);
});

test('search: one window however often the keys are pressed, and it finds words before letters', async() => {
    await learner();
    server.answers({get_palette: [
        {label: 'Notes & more', hint: 'Sampling', group: 'Activity', action: 'url', url: '#notes'},
        {label: 'Timeline', hint: '', group: 'View', action: 'lens', value: 'timeline'},
    ], get_lens: {html: 'Dates'}});
    key(document.body, 'k', {ctrlKey: true});
    key(document.body, 'k', {ctrlKey: true});
    await settle();
    assert.equal(dialogs(), 1);
    type(document.querySelector('[data-atlas="palette"] input'), 'time');
    assert.deepEqual([...document.querySelectorAll('[role="option"] span:first-child')].map((one) => one.textContent), ['Timeline']);
    key(document.querySelector('[data-atlas="palette"] input'), 'Enter');
    await settle();
    assert.deepEqual([dialogs(), calls().at(-1)], [0, 'get_lens']);
    // After an error the window can be tried again.
    await learner();
    server.state = 'refused';
    await press('#palette');
    assert.deepEqual([dialogs(), notice()], [0, texts.error_network]);
    server.state = 'ok';
    server.answers({get_palette: []});
    await press('#palette');
    assert.equal(dialogs(), 1);
    const {score} = await load('palette');
    assert.ok(score('Linear models', 'mod') > score('Commodity', 'mod') && score('Commodity', 'mod') > score('My old data', 'mod'));
    assert.equal(score('Notes', 'xyz'), 0);
});

test('signs of life: only while somebody works, quiet when the server is away, and no sign-in page', async() => {
    page('<div data-atlas="root" data-learner="1" data-sectionid="12"></div>');
    mock.timers.enable({apis: ['setInterval', 'Date']});
    server.answers({heartbeat: true});
    document.visibilityState = 'visible';
    (await load('study')).init(2, () => false);
    await settle();
    mock.timers.tick(60000);
    assert.equal(server.named('heartbeat').length, 2);
    for (let i = 0; i < 10; i++) {
        mock.timers.tick(60000);
    }
    assert.equal(server.named('heartbeat').length, 3);
    send(document.body, 'keydown');
    server.state = 'loggedout';
    for (let i = 0; i < 6; i++) {
        send(document.body, 'keydown');
        mock.timers.tick(60000);
        await settle();
    }
    assert.deepEqual([server.named('heartbeat').length, notice(), stayed()], [6, '', true]);

    // The person logs in in another tab: nothing is sent until the page is in sight again.
    server.requests.length = 0;
    const turn = (state) => {
        document.visibilityState = state;
        document.dispatchEvent(new Event('visibilitychange'));
        send(document.body, 'keydown');
        mock.timers.tick(60000);
    };
    turn('hidden');
    await settle();
    assert.deepEqual(server.requests, []);
    server.state = 'ok';
    turn('visible');
    await settle();
    assert.equal(server.named('heartbeat').length, 1);
});

test('a note for the live session stays when it could not be sent', async() => {
    await learner('<form data-atlas-live="note" data-sectionid="12"><input name="note"><button>Send</button></form>');
    const form = document.querySelector('form');
    type(form.elements.note, 'p<0.05');
    server.state = 'loggedout';
    send(form, 'submit');
    await settle();
    assert.deepEqual([form.elements.note.value, form.querySelector('button').disabled, notice(), stayed()],
        ['p<0.05', false, texts.error_session, true]);
});

test('a refusal of Moodle is shown with its own words', async() => {
    await learner();
    server.answers({get_drawer: refusal('error_nosection', texts.error_nosection)});
    await press('#drawer');
    assert.deepEqual([dialogs(), seen.exceptions.map((one) => one.message)], [0, [texts.error_nosection]]);
});

test('what if: extra credit adds to the total but not to the weight', async() => {
    page();
    const {total} = await load('whatif');
    assert.equal(total([{share: 50, extra: false, value: 80}, {share: 50, extra: false, value: 60}, {share: 10, extra: true, value: 100}]), 80);
    assert.equal(total([]), 0);
});
