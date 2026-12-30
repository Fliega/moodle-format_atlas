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
 * Reading aids: letters, dimmed surroundings, reading ruler, stillness and contrast.
 *
 * @module     format_atlas/comfort
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setUserPreference} from 'core_user/repository';
import Notification from 'core/notification';

const PREFERENCE = 'format_atlas_comfort';
let ruler = null;

/**
 * Whether movement should be avoided.
 *
 * @returns {Boolean}
 */
export const isStill = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches
    || document.querySelector('.format-atlas-root.udl-stillness') !== null;

/**
 * Moves the reading ruler to a height of the window.
 *
 * @param {Number} y Distance from the top.
 */
const moveRuler = (y) => {
    if (ruler) {
        ruler.style.top = `${Math.round(y)}px`;
    }
};

/**
 * Shows or hides the reading ruler.
 */
const updateRuler = () => {
    const wanted = document.querySelector('.format-atlas-root.udl-ruler') !== null;
    if (wanted && !ruler) {
        ruler = document.createElement('div');
        ruler.className = 'format-atlas-ruler';
        ruler.setAttribute('aria-hidden', 'true');
        document.body.append(ruler);
        moveRuler(window.innerHeight / 2);
    } else if (!wanted && ruler) {
        ruler.remove();
        ruler = null;
    }
};

/**
 * Switches an aid.
 *
 * @param {String} aid Name of the aid.
 * @param {Boolean} active New state.
 */
const set = (aid, active) => {
    document.querySelectorAll('.format-atlas-root').forEach((root) => root.classList.toggle(`udl-${aid}`, active));
    updateRuler();
};

/**
 * Switches an aid to the other state, as the command search does.
 *
 * @param {String} aid Name of the aid.
 */
export const toggle = (aid) => {
    const box = document.querySelector(`[data-atlas-comfort="${aid}"]`);
    if (box) {
        box.checked = !box.checked;
        box.dispatchEvent(new Event('change', {bubbles: true}));
    }
};

/**
 * Listens to the menu.
 */
export const init = () => {
    document.addEventListener('change', (event) => {
        const box = event.target.closest('[data-atlas-comfort]');
        if (!box) {
            return;
        }
        set(box.dataset.atlasComfort, box.checked);
        const active = [...box.closest('[data-atlas="comfort"]').querySelectorAll('[data-atlas-comfort]:checked')];
        setUserPreference(PREFERENCE, active.map((other) => other.dataset.atlasComfort).join(',')).catch(Notification.exception);
    });
    document.addEventListener('mousemove', (event) => moveRuler(event.clientY));
    document.addEventListener('focusin', (event) => moveRuler(event.target.getBoundingClientRect().bottom));
    updateRuler();
};
