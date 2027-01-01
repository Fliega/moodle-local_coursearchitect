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
 * Forms that load a blueprint without AI.
 *
 * @module     local_coursearchitect/blueprint_builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';
import {deleteCancelPromise} from 'core/notification';
import {deleteBlueprint, exportCourse, listBlueprints, prepareBlueprint} from 'local_coursearchitect/repository';

/**
 * Controls the tab with patterns, outlines, saved blueprints and the export.
 */
export default class BlueprintBuilder {
    /**
     * Prepares the tab.
     *
     * @param {HTMLElement} panel The tab panel.
     * @param {Object} drawer Course id and the functions show(), work(), ask(), say() and fail() of the drawer.
     */
    constructor(panel, drawer) {
        this.drawer = drawer;
        this.list = panel.querySelector('[data-region="lca-library-list"]');
        this.library = panel.querySelector('[data-region="lca-library"]');
        const handlers = [
            ['pattern', (form) => this.pattern(form)],
            ['outline', (form) => this.outline(form)],
            ['export', (form) => this.exportCourse(form)],
        ];
        handlers.forEach(([name, handler]) => {
            const form = panel.querySelector(`[data-form="${name}"]`);
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                drawer.work(form.querySelector('[type="submit"]'), () => handler(form));
            });
        });
        const outline = panel.querySelector('[data-form="outline"]');
        outline.elements.file.addEventListener('change', () => this.readFile(outline));
        this.library.addEventListener('toggle', () => {
            if (this.library.open) {
                drawer.work(null, () => this.refresh());
            }
        });
        this.list.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            if (button?.dataset.action === 'lca-load') {
                drawer.work(button, () => this.load(button.dataset.id));
            } else if (button?.dataset.action === 'lca-delete') {
                this.remove(button);
            }
        });
    }

    /**
     * Loads a pattern.
     *
     * @param {HTMLFormElement} form The form.
     */
    async pattern(form) {
        const chosen = form.querySelector('[name="lca-pattern"]:checked');
        if (!chosen) {
            throw new Error(await getString('error_choosepattern', 'local_coursearchitect'));
        }
        await this.drawer.show(await prepareBlueprint({
            courseid: this.drawer.courseid,
            source: 'pattern',
            value: chosen.value,
            weeks: Number(form.elements.weeks.value) || 1,
            topics: form.elements.topics.value,
            rubric: form.elements.rubric.checked,
        }), 'pattern');
    }

    /**
     * Loads an outline or a JSON blueprint from the text field.
     *
     * @param {HTMLFormElement} form The form.
     */
    async outline(form) {
        const value = form.elements.outline.value.trim();
        const source = value.startsWith('{') ? 'import' : 'outline';
        await this.drawer.show(await prepareBlueprint({
            courseid: this.drawer.courseid,
            source,
            value,
            rubric: form.elements.rubric.checked,
        }), source);
    }

    /**
     * Copies a file into the text field. It is not uploaded to the file storage of Moodle.
     *
     * @param {HTMLFormElement} form The form.
     */
    async readFile(form) {
        const file = form.elements.file.files[0];
        if (!file) {
            return;
        }
        if (file.size > this.drawer.maxbytes) {
            this.drawer.fail({message: await getString('error_filesize', 'local_coursearchitect')});
        } else {
            form.elements.outline.value = await file.text();
            this.drawer.dirty = true;
            this.drawer.say(await getString('fileread', 'local_coursearchitect', file.name));
        }
        form.elements.file.value = '';
    }

    /**
     * Shows the current course as a blueprint.
     *
     * @param {HTMLFormElement} form The form.
     */
    async exportCourse(form) {
        await this.drawer.show(await exportCourse(this.drawer.courseid, form.elements.texts.checked), 'course');
    }

    /**
     * Shows the saved blueprints.
     */
    async refresh() {
        const blueprints = await listBlueprints(this.drawer.courseid);
        const {html, js} = await Templates.renderForPromise(
            'local_coursearchitect/library_list',
            {blueprints, hasblueprints: blueprints.length > 0}
        );
        await Templates.replaceNodeContents(this.list, html, js);
    }

    /**
     * Loads a saved blueprint.
     *
     * @param {String} id The blueprint.
     */
    async load(id) {
        await this.drawer.show(await prepareBlueprint({courseid: this.drawer.courseid, source: 'library', value: id}), 'library');
    }

    /**
     * Deletes a saved blueprint after a question.
     *
     * @param {HTMLElement} button The button with the id and the name of the blueprint.
     */
    async remove(button) {
        const agreed = await this.drawer.ask(async() => {
            const [title, question] = await getStrings([
                {key: 'deleteblueprint', component: 'local_coursearchitect'},
                // The dialogue shows its text as HTML.
                {key: 'deleteblueprintconfirm', component: 'local_coursearchitect', param: this.escape(button.dataset.name)},
            ]);
            await deleteCancelPromise(title, question);
        });
        if (!agreed) {
            return;
        }
        await this.drawer.work(button, async() => {
            await deleteBlueprint(this.drawer.courseid, Number(button.dataset.id));
            await this.refresh();
            this.drawer.say(await getString('blueprintdeleted', 'local_coursearchitect'));
            this.library.querySelector('summary').focus();
        });
    }

    /**
     * Escapes a text for use in HTML.
     *
     * @param {String} text The text.
     * @returns {String}
     */
    escape(text) {
        const element = document.createElement('div');
        element.textContent = text;
        return element.innerHTML;
    }
}
