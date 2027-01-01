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
 * Tools of authors while editing: set up, fill in, details of sections, rules and workload.
 *
 *
 * @module     format_atlas/dock
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import {setUserPreference} from 'core_user/repository';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import ModalForm from 'core_form/modalform';
import Notification from 'core/notification';
import {explain, fail} from 'format_atlas/fail';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {consent} from 'format_atlas/ai';
import {call} from 'format_atlas/repository';

const text = (key, param) => getString(key, 'format_atlas', param);
let course = 0;
let chosen = null;
let waiting = null;
const busy = new Set();

/**
 * Reads the workload again and shows it, also in the controls of the sections.
 */
const refreshPacing = async() => {
    const region = document.querySelector('[data-atlas="pacing"]');
    if (!region) {
        return;
    }
    const pending = new Pending('format_atlas/dock:pacing');
    try {
        const {html, sections} = await call('get_pacing', {courseid: course});
        await Templates.replaceNodeContents(region, html, '');
        sections.forEach((section) => {
            const tools = document.querySelector(`[data-atlas="sectiontools"][data-sectionid="${section.id}"]`);
            const minutes = tools?.querySelector('[data-atlas="tool-minutes"]');
            const pace = tools?.querySelector('[data-atlas="tool-pace"]');
            if (minutes) {
                minutes.textContent = section.minutes;
            }
            if (pace) {
                pace.textContent = section.pacelabel;
                pace.className = `atlas-pill atlas-pace-${section.pace}`;
            }
        });
    } catch (error) {
        fail(error);
    }
    pending.resolve();
};

/**
 * Reads the workload again shortly after the last of several changes.
 */
const schedulePacing = () => {
    window.clearTimeout(waiting);
    waiting = window.setTimeout(refreshPacing, 600);
};

/**
 * Runs an action of a button. A second click while its window is on the way does nothing.
 *
 * @param {String} name Name of the action.
 * @param {Function} action Work.
 */
const once = async(name, action) => {
    if (busy.has(name)) {
        return;
    }
    busy.add(name);
    try {
        await action();
    } catch (error) {
        fail(error);
    }
    busy.delete(name);
};

/**
 * Opens a form in a window.
 *
 * @param {String} name Class of the form.
 * @param {String} title Key of the title.
 * @param {Object} args Ids for the form.
 * @param {HTMLElement} button Button that gets the focus back.
 * @param {Function} done Called with the result.
 * @returns {ModalForm}
 */
const openForm = async(name, title, args, button, done) => {
    const form = new ModalForm({
        formClass: `format_atlas\\form\\${name}`,
        args: {courseid: course, ...args},
        modalConfig: {title: await text(title), large: true},
        returnFocus: button,
    });
    form.addEventListener(form.events.FORM_SUBMITTED, (event) => done(event.detail));
    await form.show();
    return form;
};

/**
 * Shows the result of a form.
 *
 * @param {Object} detail Result.
 */
const saved = async(detail) => {
    if (detail.reload) {
        window.location.reload();
        return;
    }
    addToast(await text('saved'), {type: 'success'});
    refreshPacing();
};

/**
 * Fills in what the course does not say yet and shows a report.
 */
const beautify = async() => {
    const pending = new Pending('format_atlas/dock:beautify');
    try {
        const {html} = await call('kickstart', {courseid: course});
        const modal = await Modal.create({title: await text('beautify_done'), body: html, show: true, removeOnClose: true});
        modal.getRoot()[0].addEventListener('click', (event) => event.target.closest('a') && modal.hide());
        refreshPacing();
    } catch (error) {
        fail(error);
    }
    pending.resolve();
};

/**
 * Shows a step of the wizard.
 *
 * @param {HTMLElement} root Window.
 * @param {Number} step Step from 1 to 3.
 */
const showStep = async(root, step) => {
    const form = root.querySelector('[data-atlas="wizard"]');
    form.dataset.step = step;
    form.querySelectorAll('[data-atlas-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.atlasPanel !== String(step);
    });
    form.querySelectorAll('[data-atlas-step]').forEach((item) => {
        item.toggleAttribute('aria-current', false);
        if (item.dataset.atlasStep === String(step)) {
            item.setAttribute('aria-current', 'step');
        }
    });
    form.querySelector('[data-atlas="wizard-error"]').textContent = '';
    root.querySelector('[data-atlas-wizard="back"]').hidden = step === 1;
    root.querySelector('[data-atlas-wizard="next"]').textContent = await text(step === 3 ? 'wizard_run' : 'wizard_next');
};

/**
 * Goes one step on, or does the work after the last one.
 *
 * @param {HTMLElement} root Window.
 */
const nextStep = async(root) => {
    const form = root.querySelector('[data-atlas="wizard"]');
    if (!form) {
        return;
    }
    const step = parseInt(form.dataset.step, 10);
    const value = (name) => form.querySelector(`[name="${name}"]:checked`)?.value ?? '';
    const isOutline = value('source') === 'outline';
    const outline = isOutline ? form.querySelector('[name="outline"]').value : '';
    const button = root.querySelector('[data-atlas-wizard="next"]');
    if (step === 1) {
        await showStep(root, 2);
        return;
    }
    if (isOutline && !outline.trim()) {
        form.querySelector('[data-atlas="wizard-error"]').textContent = await text('error_outlineempty');
        form.querySelector('[name="outline"]').focus();
        return;
    }
    const pending = new Pending('format_atlas/dock:wizard');
    button.disabled = true;
    try {
        const args = {courseid: course, archetype: value('archetype'), theme: value('theme'), outline};
        if (step === 2) {
            const result = isOutline ? await call('kickstart', {...args, preview: true}) : null;
            const preview = form.querySelector('[data-atlas="wizard-preview"]');
            if (result) {
                await Templates.replaceNodeContents(preview, result.html, '');
            } else {
                preview.textContent = await text('wizard_existing_check');
            }
            await showStep(root, 3);
            button.disabled = result !== null && result.sections === 0;
        } else {
            const {html} = await call('kickstart', args);
            await Templates.replaceNodeContents(form, html, '');
            const url = new URL(window.location.href);
            url.searchParams.delete('atlastool');
            window.location.assign(url);
        }
    } catch (error) {
        button.disabled = false;
        form.querySelector('[data-atlas="wizard-error"]').textContent = explain(error);
    }
    pending.resolve();
};

/**
 * Lets the teacher choose a file and puts its text into the outline.
 *
 * @param {HTMLElement} root Window.
 * @param {HTMLElement} button Button.
 */
const readFile = async(root, button) => {
    const dock = document.querySelector('[data-atlas="dock"]');
    if (dock.dataset.ai === '1') {
        // Whoever declines still reads the file, only without AI.
        await consent(parseInt(dock.dataset.userid, 10));
    }
    await openForm('file_form', 'wizard_file', {}, button, (detail) => {
        if (detail.outline) {
            root.querySelector('[name="outline"]').value = detail.outline;
        }
        root.querySelector('[data-atlas="wizard-error"]').textContent = detail.message ?? '';
    });
};

/**
 * Opens the wizard.
 *
 * @param {HTMLElement|null} button Button that gets the focus back.
 */
const kickstart = async(button = null) => {
    const pending = new Pending('format_atlas/dock:kickstart');
    const [title, back, next] = await Promise.all([text('kickstart'), text('wizard_back'), text('wizard_next')]);
    const footer = `<button type="button" class="btn btn-secondary" data-atlas-wizard="back" hidden>${back}</button>`
        + `<button type="button" class="btn btn-primary" data-atlas-wizard="next">${next}</button>`;
    const body = document.querySelector('template[data-atlas="kickstart"]').innerHTML;
    const modal = await Modal.create({title, body, footer, large: true, show: true, removeOnClose: true, returnElement: button});
    const root = modal.getRoot()[0];
    root.addEventListener('click', (event) => {
        const action = event.target.closest('[data-atlas-wizard]');
        const step = parseInt(root.querySelector('[data-atlas="wizard"]')?.dataset.step ?? '1', 10);
        if (action?.dataset.atlasWizard === 'next') {
            nextStep(root);
        } else if (action?.dataset.atlasWizard === 'back') {
            root.querySelector('[data-atlas-wizard="next"]').disabled = false;
            showStep(root, step - 1);
        } else if (action?.dataset.atlasWizard === 'file') {
            readFile(root, action).catch(fail);
        }
    });
    root.addEventListener('change', (event) => {
        if (event.target.name === 'source') {
            root.querySelector('[data-atlas="outline-box"]').hidden = event.target.value !== 'outline';
        }
    });
    root.addEventListener('submit', (event) => event.preventDefault());
    modal.getRoot().on(ModalEvents.hidden, () => button?.focus());
    pending.resolve();
};

/**
 * Connects two sections on the map: the first click chooses the start, the second one opens the rule.
 *
 * @param {HTMLElement} node Section on the map.
 */
const chooseNode = async(node) => {
    const id = parseInt(node.dataset.sectionid, 10);
    if (chosen === null) {
        chosen = id;
        node.classList.add('is-chosen');
        addToast(await text('rules_second'));
        return;
    }
    document.querySelectorAll('.atlas-node.is-chosen').forEach((other) => other.classList.remove('is-chosen'));
    const source = chosen;
    chosen = null;
    if (source !== id) {
        openForm('rule_form', 'rule', {source, target: id}, node.querySelector('a'), saved);
    }
};

/**
 * Asks before a rule is removed.
 *
 * @param {HTMLElement} button Button.
 */
const removeRule = async(button) => {
    try {
        await Notification.deleteCancelPromise(await text('rule_remove'), await text('rule_remove_ask'));
    } catch (cancelled) {
        return;
    }
    try {
        await call('delete_rule', {courseid: course, id: parseInt(button.dataset.id, 10)});
        window.location.reload();
    } catch (error) {
        fail(error);
    }
};

/**
 * Shows or hides the further tools and remembers the choice.
 *
 * @param {HTMLElement} button Button.
 */
const togglePro = (button) => {
    const panel = document.querySelector('[data-atlas="dock-pro"]');
    panel.hidden = !panel.hidden;
    button.setAttribute('aria-expanded', String(!panel.hidden));
    setUserPreference('format_atlas_promode', panel.hidden ? '0' : '1').catch(fail);
};

/**
 * Starts the tools.
 *
 * @param {Number} courseid Course id.
 */
export const init = (courseid) => {
    if (course) {
        return;
    }
    course = courseid;
    const id = (button) => ({sectionid: parseInt(button.dataset.sectionid, 10)});
    const actions = {
        kickstart,
        beautify,
        pro: togglePro,
        section: (button) => openForm('section_form', 'sectiondetails', id(button), button, saved),
        minutes: (button) => openForm('minutes_form', 'tool_minutes', id(button), button, saved),
        recipe: (button) => openForm('recipe_form', 'recipe', id(button), button, saved),
        rule: (button) => openForm('rule_form', 'rule', {
            source: parseInt(button.dataset.source ?? '0', 10),
            target: parseInt(button.dataset.target ?? '0', 10),
        }, button, saved),
    };
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-atlas-dock]');
        const node = event.target.closest('[data-atlas="rulemap"] .atlas-node');
        const cover = event.target.closest('[data-atlas-cover]');
        if (button) {
            const name = button.dataset.atlasDock;
            if (name === 'unrule') {
                // The question before the removal covers the page, and its promise stays open when it is closed by a key.
                removeRule(button);
            } else {
                once(name, () => actions[name](button));
            }
        } else if (node) {
            event.preventDefault();
            chooseNode(node);
        } else if (cover) {
            const form = cover.closest('form');
            form.querySelector('[data-atlas="coverkey"]').value = cover.dataset.atlasCover;
            form.querySelectorAll('[data-atlas-cover]').forEach((other) => {
                other.setAttribute('aria-pressed', String(other === cover));
            });
        }
    });
    document.addEventListener('core_course:stateChanged', (event) => {
        const action = event.detail?.action ?? '';
        if (/^(section|cm|course)/.test(action) && !/collapsed|pageItem|:deleted.*lock/.test(action)) {
            schedulePacing();
        }
    });
    const wanted = new URL(window.location.href).searchParams.get('atlastool');
    if (wanted === 'kickstart' || wanted === 'beautify') {
        once(wanted, () => actions[wanted]());
    }
};
