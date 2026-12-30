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
 * Asks for consent to the AI policy of the site before AI is used for the first time.
 *
 *
 * @module     format_atlas/ai
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import CustomEvents from 'core/custom_interaction_events';
import ModalEvents from 'core/modal_events';

/**
 * Whether the person has accepted the policy; asks if not.
 *
 * @param {Number} userid Person.
 * @returns {Promise<Boolean>}
 */
export const consent = async(userid) => {
    // Loaded here and not above, because only sites with an AI provider need them.
    const Policy = (await import('core_ai/policy')).default;
    if (await Policy.getPolicyStatus(userid)) {
        return true;
    }
    const PolicyModal = (await import('core_ai/policymodal')).default;
    const modal = await PolicyModal.create();
    return new Promise((resolve) => {
        let accepted = false;
        modal.getModal().on(CustomEvents.events.activate, modal.getActionSelector('save'), () => {
            accepted = true;
        });
        modal.getRoot().on(ModalEvents.hidden, () => {
            if (accepted) {
                // The dialog stores the answer itself; its request is on the way.
                window.setTimeout(() => resolve(true), 500);
            } else {
                resolve(false);
            }
        });
    });
};
