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
 * Tree with checkboxes in which teachers choose and rename what is created.
 *
 * @module     local_coursearchitect/preview_tree
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getStrings} from 'core/str';

const TYPES = ['page', 'assign', 'quiz', 'forum', 'questions'];

/**
 * Holds a blueprint and the choices made in the tree.
 */
export default class PreviewTree {
    /**
     * Prepares the tree.
     *
     * @param {HTMLElement} root The element for the tree.
     * @param {Function} onChange Called after each change.
     */
    constructor(root, onChange) {
        this.root = root;
        this.onChange = onChange;
        this.blueprint = null;
        this.targets = [];
        this.warnings = [];
        this.failed = new Set();
        this.unchecked = new Set();
        this.typenames = null;
        root.addEventListener('change', (event) => this.changed(event.target));
        root.addEventListener('input', (event) => this.renamed(event.target));
        root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action="lca-all"], [data-action="lca-none"]');
            if (button) {
                this.checkAll(button.dataset.action === 'lca-all');
            }
        });
    }

    /**
     * Shows a blueprint with everything selected.
     *
     * @param {Object} data Blueprint, targets and warnings from the web service.
     * @returns {Promise}
     */
    show(data) {
        this.blueprint = data.blueprint;
        this.targets = data.targets;
        this.warnings = data.warnings;
        this.failed.clear();
        this.unchecked.clear();
        return this.render();
    }

    /**
     * Replaces the content of a section after it was drafted. The title and the target chosen meanwhile stay.
     *
     * @param {Number} index The section.
     * @param {Object|null} section The drafted section, null if the draft failed.
     * @param {String[]} warnings Notes about the section.
     * @returns {Promise}
     */
    updateSection(index, section, warnings = []) {
        if (section) {
            const {name, target} = this.blueprint.sections[index];
            this.blueprint.sections[index] = {...section, name, target};
            this.failed.delete(index);
            this.warnings = [...new Set([...this.warnings, ...warnings])];
            // The numbers of the items have changed, so choices for the old ones no longer apply.
            this.unchecked.forEach((key) => {
                if (key.startsWith(`${index}-`)) {
                    this.unchecked.delete(key);
                }
            });
        } else {
            this.failed.add(index);
        }
        return this.render();
    }

    /**
     * Renders the tree and restores choices, open details and the focus.
     *
     * @returns {Promise}
     */
    async render() {
        if (!this.typenames) {
            const names = await getStrings(TYPES.map((type) => type === 'questions'
                ? {key: 'type_questions', component: 'local_coursearchitect'}
                : {key: 'modulename', component: `mod_${type}`}));
            this.typenames = Object.fromEntries(TYPES.map((type, i) => [type, names[i]]));
        }
        const {html, js} = await Templates.renderForPromise('local_coursearchitect/preview_tree', this.context());
        const focused = this.root.contains(document.activeElement) ? document.activeElement.dataset : {};
        const position = document.activeElement?.selectionStart;
        await Templates.replaceNodeContents(this.root, html, js);
        this.root.querySelectorAll('[data-item]').forEach((box) => {
            box.checked = !this.unchecked.has(box.dataset.item);
        });
        const key = ['name', 'item', 'targetOf'].find((name) => focused[name] !== undefined);
        if (key) {
            const attribute = key === 'targetOf' ? 'target-of' : key;
            const element = this.root.querySelector(`[data-${attribute}="${focused[key]}"]`);
            element?.focus();
            if (key === 'name' && position !== null) {
                element?.setSelectionRange(position, position);
            }
        }
        this.onChange();
    }

    /**
     * Returns the data for the template.
     *
     * @returns {Object}
     */
    context() {
        return {
            haswarnings: this.warnings.length > 0,
            warnings: this.warnings,
            sections: this.blueprint.sections.map((section, i) => ({
                index: i,
                name: section.name,
                summary: section.summary,
                failed: this.failed.has(i),
                targets: this.targets.map((target) => ({...target, selected: target.id === section.target})),
                activities: section.activities.map((activity, j) => ({
                    index: j,
                    section: i,
                    typename: this.typenames[activity.type],
                    name: activity.name,
                    named: activity.type !== 'questions',
                    intro: activity.intro,
                    content: activity.content,
                    hasdetails: activity.intro !== '' || activity.content !== '',
                    rubric: activity.rubric ? {...activity.rubric, section: i, activity: j} : false,
                    questions: activity.questions.map((question, k) => ({...question, index: k, section: i, activity: j})),
                })),
            })),
        };
    }

    /**
     * Handles a checkbox or a menu.
     *
     * @param {HTMLElement} element The element.
     */
    changed(element) {
        if (element.dataset.targetOf !== undefined) {
            this.blueprint.sections[element.dataset.targetOf].target = Number(element.value);
        } else if (element.dataset.item !== undefined) {
            this.cascade(element.dataset.item, element.checked);
            this.onChange();
        }
    }

    /**
     * Applies a choice to the items below, and selects the items above a selected one.
     *
     * @param {String} key The item, such as "0", "0-2", "0-2-r" or "0-2-q1".
     * @param {Boolean} checked Whether it is selected.
     */
    cascade(key, checked) {
        this.root.querySelectorAll('[data-item]').forEach((box) => {
            const other = box.dataset.item;
            const below = other === key || other.startsWith(`${key}-`);
            const above = key.startsWith(`${other}-`);
            if (below || (above && checked)) {
                box.checked = checked;
                this.unchecked[checked ? 'delete' : 'add'](other);
            }
        });
    }

    /**
     * Selects everything or nothing.
     *
     * @param {Boolean} checked Whether everything is selected.
     */
    checkAll(checked) {
        this.blueprint.sections.forEach((section, i) => this.cascade(String(i), checked));
        this.onChange();
    }

    /**
     * Stores a changed title.
     *
     * @param {HTMLElement} element The text field.
     */
    renamed(element) {
        if (element.dataset.name === undefined) {
            return;
        }
        const [section, activity] = element.dataset.name.split('-');
        const item = this.blueprint.sections[section];
        (activity === undefined ? item : item.activities[activity]).name = element.value;
    }

    /**
     * Returns a blueprint with the selected items only.
     *
     * @returns {Object}
     */
    selection() {
        const on = (key) => !this.unchecked.has(key);
        const sections = this.blueprint.sections.map((section, i) => ({
            ...section,
            selected: on(String(i)),
            activities: section.activities.map((activity, j) => ({
                ...activity,
                selected: on(`${i}-${j}`),
                rubric: on(`${i}-${j}-r`) ? activity.rubric : null,
                questions: activity.questions.filter((question, k) => on(`${i}-${j}-q${k}`)),
            })).filter((activity) => activity.selected && (activity.type !== 'questions' || activity.questions.length)),
        })).filter((section) => section.selected);
        return {...this.blueprint, sections};
    }

    /**
     * Counts the selected items.
     *
     * @returns {Object}
     */
    counts() {
        const counts = {sections: 0, activities: 0, rubrics: 0, questions: 0, quizquestions: 0};
        this.selection().sections.forEach((section) => {
            counts.sections++;
            section.activities.forEach((activity) => {
                counts.activities += activity.type === 'questions' ? 0 : 1;
                counts.rubrics += activity.rubric ? 1 : 0;
                counts.questions += activity.questions.length;
                counts.quizquestions += activity.type === 'quiz' ? activity.questions.length : 0;
            });
        });
        return counts;
    }
}
