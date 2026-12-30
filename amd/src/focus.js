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
 * Focus view: study timer, background sound, marking as done and the next step.
 *
 * @module     format_atlas/focus
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {call, mark} from 'format_atlas/repository';
import {start as startUpNext} from 'format_atlas/upnext';

const STUDY = 25 * 60;
const PAUSE = 5 * 60;
const timer = {running: false, phase: 'study', left: STUDY, until: 0};
let ticking = null;
let sound = null;

const now = () => Math.floor(Date.now() / 1000);

/**
 * Shows the state of the timer.
 */
const draw = () => {
    const clock = document.querySelector('[data-atlas="timer-clock"]');
    if (!clock) {
        return;
    }
    const minutes = String(Math.floor(timer.left / 60)).padStart(2, '0');
    clock.textContent = `${minutes}:${String(timer.left % 60).padStart(2, '0')}`;
    const pending = new Pending('format_atlas/focus:draw');
    Promise.all([
        getString(timer.running ? 'timer_pause' : 'timer_start', 'format_atlas'),
        getString(timer.phase === 'study' ? 'timer_study' : 'timer_break', 'format_atlas'),
    ]).then(([button, phase]) => {
        document.querySelector('[data-atlas-action="timer-toggle"]').textContent = button;
        document.querySelector('[data-atlas="timer-phase"]').textContent = phase;
        return pending.resolve();
    }).catch(() => pending.resolve());
};

/**
 * Counts down, also when the browser slows the page down.
 */
const tick = () => {
    timer.left = Math.max(0, timer.until - now());
    if (timer.left === 0) {
        const isStudy = timer.phase === 'study';
        timer.phase = isStudy ? 'pause' : 'study';
        timer.left = isStudy ? PAUSE : STUDY;
        timer.until = now() + timer.left;
        getString(isStudy ? 'timer_takebreak' : 'timer_goon', 'format_atlas').then((text) => addToast(text))
            .catch(Notification.exception);
    }
    draw();
};

/**
 * Starts or stops the timer.
 */
const toggleTimer = () => {
    timer.running = !timer.running;
    window.clearInterval(ticking);
    if (timer.running) {
        timer.until = now() + timer.left;
        ticking = window.setInterval(tick, 1000);
    }
    draw();
};

/**
 * Sets the timer back.
 */
const resetTimer = () => {
    window.clearInterval(ticking);
    Object.assign(timer, {running: false, phase: 'study', left: STUDY});
    draw();
};

/**
 * Fills a buffer with noise. Nothing is loaded from anywhere.
 *
 * @param {AudioContext} context Audio context.
 * @param {String} kind brown or rain.
 * @returns {AudioBuffer}
 */
const noise = (context, kind) => {
    const buffer = context.createBuffer(1, context.sampleRate * 4, context.sampleRate);
    const data = buffer.getChannelData(0);
    let last = 0;
    for (let i = 0; i < data.length; i++) {
        const white = Math.random() * 2 - 1;
        last = (last + 0.02 * white) / 1.02;
        data[i] = kind === 'brown' ? last * 3 : white * 0.12 + last * 1.2;
    }
    return buffer;
};

/**
 * Plays a background sound or stops it.
 *
 * @param {String} kind brown, rain or empty.
 */
const play = (kind) => {
    if (sound) {
        sound.close();
        sound = null;
    }
    if (!kind) {
        return;
    }
    sound = new window.AudioContext();
    const source = sound.createBufferSource();
    source.buffer = noise(sound, kind);
    source.loop = true;
    const volume = sound.createGain();
    volume.gain.value = 0.25;
    source.connect(volume).connect(sound.destination);
    source.start();
};

/**
 * Whether the study phase of the timer runs.
 *
 * @returns {Boolean}
 */
export const isStudying = () => timer.running && timer.phase === 'study';

/**
 * Prepares the view after it was drawn: a page that is shown in place counts as read after a moment.
 *
 * @param {Number} courseid Course id.
 */
export const refresh = (courseid) => {
    const box = document.querySelector('[data-atlas="focus"]');
    if (!box) {
        play('');
        return;
    }
    draw();
    const isLearner = document.querySelector('[data-atlas="root"]')?.dataset.learner === '1';
    if (box.dataset.inline === '1' && isLearner) {
        const cmid = parseInt(box.dataset.cmid, 10);
        window.setTimeout(() => {
            if (box.isConnected) {
                call('page_viewed', {courseid, cmid}).catch(Notification.exception);
            }
        }, 3000);
    }
};

/**
 * Marks the activity as done and offers the next one.
 *
 * @param {HTMLElement} button Button.
 * @param {Function} showLens Shows a view.
 */
const markActivity = async(button, showLens) => {
    const pending = new Pending('format_atlas/focus:mark');
    const cmid = parseInt(button.dataset.cmid, 10);
    const done = button.dataset.done !== '1';
    button.disabled = true;
    try {
        await mark(cmid, done);
        await showLens('focus', cmid);
        if (done) {
            addToast(await getString('welldone', 'format_atlas'), {type: 'success'});
            const next = document.querySelector('[data-atlas="focus"] [data-atlas="upnext"]');
            startUpNext(next, () => showLens('focus', parseInt(next.dataset.cmid, 10)));
        }
    } catch (error) {
        button.disabled = false;
        Notification.exception(error);
    }
    pending.resolve();
};

/**
 * Listens to the view.
 *
 * @param {Function} showLens Shows a view.
 */
export const init = (showLens) => {
    const actions = {
        'timer-toggle': toggleTimer,
        'timer-reset': resetTimer,
        mark: (button) => markActivity(button, showLens),
    };
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-atlas-action]');
        if (button && actions[button.dataset.atlasAction]) {
            actions[button.dataset.atlasAction](button);
            return;
        }
        const step = event.target.closest('[data-atlas-focus]');
        if (step && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            showLens('focus', parseInt(step.dataset.atlasFocus, 10));
        }
    });
    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-atlas="sound"]')) {
            play(event.target.value);
        }
    });
};
