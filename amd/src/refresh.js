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
 * Brain refresh: questions of earlier quizzes, one after the other.
 *
 *
 * @module     format_atlas/refresh
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import {explain as describe, fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {consent} from 'format_atlas/ai';
import {call} from 'format_atlas/repository';

// A second click while the questions are on their way must not open a second window.
let opening = false;

/**
 * Question on the screen.
 *
 * @param {HTMLElement} box Window.
 * @returns {Number}
 */
const cardShown = (box) => parseInt(box.dataset.card, 10);

/**
 * Shows a question.
 *
 * @param {HTMLElement} box Window.
 * @param {Object[]} cards Questions.
 * @param {Number} index Number of the question.
 */
const show = async(box, cards, index) => {
    const part = (name) => box.querySelector(`[data-atlas="${name}"]`);
    const card = cards[index];
    box.dataset.index = index;
    box.dataset.card = card.id;
    part('refresh-section').textContent = card.section;
    part('refresh-count').textContent = await getString('refresh_count', 'format_atlas', {current: index + 1, total: cards.length});
    part('refresh-question').textContent = card.question;
    part('refresh-answer-text').textContent = card.answer;
    part('refresh-answer').hidden = true;
    part('refresh-ratings').hidden = true;
    box.querySelector('[data-atlas-refresh="explain"]').hidden = true;
    part('refresh-error').textContent = '';
    const button = box.querySelector('[data-atlas-refresh="show"]');
    button.hidden = false;
    button.focus();
};

/**
 * Shows the answer.
 *
 * @param {HTMLElement} box Window.
 */
const reveal = (box) => {
    box.querySelector('[data-atlas="refresh-answer"]').hidden = false;
    box.querySelector('[data-atlas="refresh-ratings"]').hidden = false;
    box.querySelector('[data-atlas-refresh="show"]').hidden = true;
    box.querySelector('[data-atlas-refresh="explain"]').hidden = !document.querySelector('[data-atlas="root"][data-ai="1"]');
    box.querySelector('[data-atlas-rating="3"]').focus();
};

/**
 * Asks the AI provider of the site for an explanation and shows it below the answer.
 *
 * @param {HTMLElement} box Window.
 * @param {Number} courseid Course id.
 * @param {Object} card Question.
 * @param {HTMLElement} button Button.
 */
const explain = async(box, courseid, card, button) => {
    const error = box.querySelector('[data-atlas="refresh-error"]');
    button.disabled = true;
    error.textContent = '';
    try {
        if (await consent(parseInt(document.querySelector('[data-atlas="root"]').dataset.userid, 10))) {
            const text = await call('explain_card', {courseid, id: card.id});
            const note = await getString('ai_written', 'format_atlas');
            if (cardShown(box) === card.id) {
                box.querySelector('[data-atlas="refresh-answer-text"]').textContent = `${card.answer}\n\n${text}\n\n${note}`;
                button.hidden = true;
            }
        }
    } catch (problem) {
        error.textContent = describe(problem);
    }
    button.disabled = false;
};

/**
 * Stores the answer and goes on.
 *
 * @param {HTMLElement} box Window.
 * @param {Number} courseid Course id.
 * @param {Object[]} cards Questions.
 * @param {Number} rating Answer from 1 to 4.
 */
const rate = async(box, courseid, cards, rating) => {
    const index = parseInt(box.dataset.index, 10);
    const buttons = box.querySelectorAll('[data-atlas-rating]');
    if (buttons[0].disabled) {
        return;
    }
    const pending = new Pending('format_atlas/refresh:rate');
    buttons.forEach((button) => {
        button.disabled = true;
    });
    try {
        await call('review_card', {courseid, id: cards[index].id, rating});
        if (index + 1 < cards.length) {
            await show(box, cards, index + 1);
        } else {
            const {html} = await call('finish_refresh', {courseid});
            await Templates.replaceNodeContents(box, html, '');
            box.querySelector('button').focus();
        }
    } catch (error) {
        box.querySelector('[data-atlas="refresh-error"]').textContent = describe(error);
    }
    buttons.forEach((button) => {
        button.disabled = false;
    });
    pending.resolve();
};

/**
 * Opens the brain refresh.
 *
 * @param {Number} courseid Course id.
 * @param {Number} sectionid Section id, 0 for the whole course.
 * @param {HTMLElement} opener Button that gets the focus back.
 */
export const open = async(courseid, sectionid, opener) => {
    if (opening) {
        return;
    }
    opening = true;
    const pending = new Pending('format_atlas/refresh:open');
    try {
        const cards = await call('get_cards', {courseid, sectionid});
        const [title, nothing] = await Promise.all([
            getString('refresh', 'format_atlas'), getString('refresh_nothing', 'format_atlas'),
        ]);
        const body = cards.length ? await Templates.render('format_atlas/local/refresh', {}) : nothing;
        const modal = await Modal.create({title, body, show: true, removeOnClose: true, returnElement: opener});
        const root = modal.getRoot()[0];
        const box = root.querySelector('[data-atlas="refresh"]');
        let finished = false;
        modal.getRoot().on(ModalEvents.hidden, () => {
            if (finished) {
                window.location.reload();
            } else if (opener.isConnected) {
                opener.focus();
            }
        });
        if (box) {
            root.addEventListener('click', (event) => {
                const rating = event.target.closest('[data-atlas-rating]');
                const button = event.target.closest('[data-atlas-refresh]');
                if (rating) {
                    rate(box, courseid, cards, parseInt(rating.dataset.atlasRating, 10));
                } else if (button?.dataset.atlasRefresh === 'show') {
                    reveal(box);
                } else if (button?.dataset.atlasRefresh === 'explain') {
                    explain(box, courseid, cards[parseInt(box.dataset.index, 10)], button);
                } else if (button?.dataset.atlasRefresh === 'close') {
                    finished = true;
                    modal.hide();
                }
            });
            root.addEventListener('keydown', (event) => {
                const ratings = box.querySelector('[data-atlas="refresh-ratings"]');
                if (/^[1-4]$/.test(event.key) && ratings && !ratings.hidden) {
                    rate(box, courseid, cards, parseInt(event.key, 10));
                }
            });
            await show(box, cards, 0);
        }
    } catch (error) {
        fail(error);
    }
    opening = false;
    pending.resolve();
};
