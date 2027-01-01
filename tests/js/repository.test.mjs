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
 * Calls of the web services when the server is away, slow, broken, or has ended the session.
 *
 * @module     format_atlas/tests
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {notice, stayed} from './site.mjs';

const NAME = 'format_atlas_get_lens';

const start = async() => {
    page();
    const [repository, {explain, fail}] = [await load('repository'), await load('fail')];
    await settle();
    return {...repository, explain, fail};
};

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

test('answers and refusals of Moodle arrive unchanged', async() => {
    const {call, explain} = await start();
    server.answers({[NAME]: ({lens}) => ({html: lens})});
    assert.deepEqual(await call('get_lens', {lens: 'p<0.05 & "x"'}), {html: 'p<0.05 & "x"'});
    server.answers({[NAME]: refusal('error_toomany', 'Try again tomorrow.')});
    const error = await call('get_lens', {}).catch((problem) => problem);
    assert.deepEqual([error.errorcode, explain(error)], ['error_toomany', 'Try again tomorrow.']);
    assert.deepEqual(seen.pending, []);
});

for (const [state, key] of [['refused', 'network'], ['down', 'network'], ['garbage', 'network'], ['loggedout', 'session']]) {
    test(`server ${state}: one sentence for people, and the page stays`, async() => {
        const {call, mark, fail} = await start();
        server.state = state;
        await call('get_lens', {}).catch(fail);
        assert.equal(notice(), texts[`error_${key}`]);
        await mark(7, true).catch(fail);
        assert.deepEqual([document.querySelectorAll('.atlas-fail').length, stayed()], [1, true]);
        document.querySelector('.atlas-fail button').click();
        assert.equal(notice(), '');
        assert.deepEqual(seen.pending, []);
    });
}

test('a server that never answers is given up, and work that takes long gets more time', async() => {
    const {call, mark} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const ended = [];
    const all = [call('get_lens', {}), mark(7, true), call('kickstart', {})]
        .map((one, index) => one.catch(() => ended.push(index)));
    await settle();
    mock.timers.tick(29000);
    await settle();
    assert.deepEqual(ended, []);
    mock.timers.tick(1000);
    await settle();
    assert.deepEqual(ended, [0, 1]);
    mock.timers.tick(150000);
    await Promise.all(all);
    assert.deepEqual(ended, [0, 1, 2]);
});

test('after a login in another tab, calls go through with the new key', async() => {
    const {call} = await start();
    const config = globalThis.stubsOfMoodle('core/config');
    server.answers({
        [NAME]: ({lens}) => {
            if (config.sesskey === 'key') {
                throw refusal('invalidsesskey');
            }
            return lens;
        },
        'page.php': '<script>M.cfg = {"sesskey":"fresh","userId":3}</script>',
    });
    assert.deepEqual(await Promise.all([call('get_lens', {lens: 'a'}), call('get_lens', {lens: 'b'})]), ['a', 'b']);
    assert.equal(config.sesskey, 'fresh');
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    const {call} = await start();
    server.answers({
        [NAME]: refusal('invalidsesskey'),
        'page.php': '<script>M.cfg = {"sesskey":"fresh","userId":44}</script>',
    });
    await assert.rejects(call('get_lens', {}), {errorcode: 'error_session'});
    assert.equal(server.named(NAME).length, 1);
});
