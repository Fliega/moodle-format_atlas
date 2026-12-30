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
 * Calls of the web services of the format.
 *
 * @module     format_atlas/repository
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

// Milliseconds until a server that does not answer counts as out of reach. Some requests do a lot of work.
const TIMEOUT = 30000;
const SLOW_TIMEOUT = 180000;
const SLOW = ['kickstart', 'heal_section', 'write_catchup', 'explain_card'];

/**
 * Calls a web service of the format.
 *
 * @param {String} name Name without the prefix.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
export const call = (name, args) => Promise.resolve(Ajax.call(
    [{methodname: `format_atlas_${name}`, args}],
    true,
    true,
    false,
    SLOW.includes(name) ? SLOW_TIMEOUT : TIMEOUT
)[0]);

/**
 * Marks an activity as done or not done.
 *
 * @param {Number} cmid Course module id.
 * @param {Boolean} completed New state.
 * @returns {Promise}
 */
export const mark = (cmid, completed) => Promise.resolve(Ajax.call([{
    methodname: 'core_completion_update_activity_completion_status_manually',
    args: {cmid, completed},
}])[0]);
