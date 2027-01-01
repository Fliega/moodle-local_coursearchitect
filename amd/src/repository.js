// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Calls to the web services of the plugin.
 *
 * @module     local_coursearchitect/repository
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {getString} from 'core/str';

/** Time to wait for an answer in milliseconds. Adding, undoing and drafting may take as long as the server allows. */
const SHORT = 2 * 60 * 1000;
const LONG = 15 * 60 * 1000;

/**
 * Calls a web service.
 *
 * @param {String} name Name of the function without the component.
 * @param {Object} args The parameters.
 * @param {Number} timeout Time to wait in milliseconds.
 * @returns {Promise}
 */
const request = (name, args, timeout = SHORT) => explained(
    fetchMany([{methodname: `local_coursearchitect_${name}`, args}], true, true, false, timeout)[0]
);

/**
 * Waits for an answer and gives errors a message in plain text.
 *
 * Moodle sends the message of an exception as HTML, so "A & B" arrives as "A &amp; B". Without an answer it gives an empty or a
 * technical text, which is replaced.
 *
 * @param {Promise} answer The answer.
 * @returns {Promise}
 */
const explained = async(answer) => {
    try {
        return await answer;
    } catch (error) {
        if (error?.errorcode) {
            const message = new DOMParser().parseFromString(error.message ?? error.error ?? '', 'text/html').body.textContent;
            throw Object.assign(new Error(message), {errorcode: error.errorcode});
        }
        throw new Error(await getString('error_connection', 'local_coursearchitect'));
    }
};

/**
 * Turns the answer of a web service that returns a blueprint into objects.
 *
 * @param {Object} result The answer.
 * @returns {Object}
 */
const parse = (result) => ({...result, blueprint: JSON.parse(result.blueprint)});

/**
 * Prepares a preview.
 *
 * @param {Object} args The parameters of the web service.
 * @returns {Promise<Object>}
 */
export const prepareBlueprint = async(args) => parse(await request('prepare_blueprint', args));

/**
 * Exports the course.
 *
 * @param {Number} courseid The course.
 * @param {Boolean} texts Whether texts are included.
 * @returns {Promise<Object>}
 */
export const exportCourse = async(courseid, texts) => parse(await request('export_course', {courseid, texts}));

/**
 * Requests an AI draft.
 *
 * @param {Object} args The parameters of the web service.
 * @returns {Promise<Object>}
 */
export const generateDraft = async(args) => parse(await request('generate_draft', args, LONG));

/**
 * Creates the selected items.
 *
 * @param {Object} args The parameters of the web service.
 * @returns {Promise<Object>}
 */
export const scaffoldItems = (args) => request('scaffold_items', args, LONG);

/**
 * Undoes the last scaffold.
 *
 * @param {Number} courseid The course.
 * @param {Number} logid The operation.
 * @returns {Promise<Object>}
 */
export const undoScaffold = (courseid, logid) => request('undo_scaffold', {courseid, logid}, LONG);

/**
 * Runs the audit.
 *
 * @param {Number} courseid The course.
 * @returns {Promise<Object>}
 */
export const runAudit = (courseid) => request('run_audit', {courseid}, LONG);

/**
 * Lists saved blueprints.
 *
 * @param {Number} courseid The course.
 * @returns {Promise<Object[]>}
 */
export const listBlueprints = (courseid) => request('list_blueprints', {courseid});

/**
 * Saves a blueprint.
 *
 * @param {Object} args The parameters of the web service.
 * @returns {Promise<Object>}
 */
export const saveBlueprint = (args) => request('save_blueprint', args);

/**
 * Deletes a blueprint.
 *
 * @param {Number} courseid The course.
 * @param {Number} id The blueprint.
 * @returns {Promise<Object>}
 */
export const deleteBlueprint = (courseid, id) => request('delete_blueprint', {courseid, id});

/**
 * Accepts the AI policy of the site for the current user.
 *
 * @param {Number} contextid The context in which it was shown.
 * @returns {Promise<Object>}
 */
export const acceptPolicy = (contextid) => explained(
    fetchMany([{methodname: 'core_ai_set_policy_status', args: {contextid}}], true, true, false, SHORT)[0]
);
