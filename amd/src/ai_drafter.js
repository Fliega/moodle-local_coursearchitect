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
 * Requests an outline first and then the content of each section.
 *
 * @module     local_coursearchitect/ai_drafter
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {acceptPolicy, generateDraft} from 'local_coursearchitect/repository';

/**
 * Controls the tab for AI drafts.
 */
export default class AiDrafter {
    /**
     * Prepares the tab.
     *
     * @param {HTMLElement} panel The tab panel.
     * @param {Object} drawer Course id, context id and the functions show(), tree, work(), say() and fail() of the drawer.
     */
    constructor(panel, drawer) {
        this.panel = panel;
        this.drawer = drawer;
        this.form = panel.querySelector('[data-form="ai"]');
        this.request = null;
        this.run = 0;
        // Sections that are being drafted, and the position of the current one.
        this.indexes = null;
        this.position = 0;
        this.form?.addEventListener('submit', (event) => {
            event.preventDefault();
            this.start();
        });
        panel.querySelector('[data-action="lca-stop"]')?.addEventListener('click', () => this.stop());
        panel.querySelector('[data-action="lca-policy"]')?.addEventListener('click', (event) => (
            drawer.work(event.currentTarget, () => this.accept())
        ));
    }

    /**
     * Accepts the AI policy and shows the form.
     */
    async accept() {
        await acceptPolicy(this.drawer.contextid);
        this.panel.querySelector('[data-region="lca-policy"]').remove();
        this.form.hidden = false;
        this.form.elements.syllabus.focus();
    }

    /**
     * Drafts the outline and all sections.
     */
    async start() {
        const artefacts = [...this.form.querySelectorAll('[name="artefacts"]:checked')].map((box) => box.value);
        const syllabus = this.form.elements.syllabus.value.trim();
        if (syllabus === '') {
            this.drawer.fail({message: await getString('error_nosyllabus', 'local_coursearchitect')});
            this.form.elements.syllabus.focus();
            return;
        }
        this.request = {
            courseid: this.drawer.courseid,
            syllabus,
            artefacts,
            questions: Number(this.form.elements.questions.value) || 5,
        };
        await this.work(async(run) => {
            this.progress(0, await getString('draftingoutline', 'local_coursearchitect'));
            const outline = await generateDraft(this.request);
            if (run !== this.run) {
                return;
            }
            await this.drawer.show(outline, 'ai');
            if (artefacts.length && run === this.run) {
                await this.sections(run, outline.blueprint.sections.map((section, i) => i));
            }
        });
    }

    /**
     * Writes a draft with locked buttons and shows its error.
     *
     * @param {Function} action What is done. It gets the number of the run.
     */
    async work(action) {
        const run = ++this.run;
        this.busy(true);
        try {
            await action(run);
        } catch (error) {
            if (run === this.run) {
                this.drawer.fail(error);
            }
        }
        if (run === this.run) {
            this.indexes = null;
            this.busy(false);
        }
    }

    /**
     * Drafts sections one after the other, so that a slow provider is not flooded.
     *
     * @param {Number} run Number of the run. A newer run or a stop makes this one end.
     * @param {Number[]} indexes The sections.
     */
    async sections(run, indexes) {
        const tree = this.drawer.tree;
        this.indexes = indexes;
        // The list can grow meanwhile, see retry().
        for (const [done, index] of indexes.entries()) {
            this.position = done;
            const text = await getString('draftingsection', 'local_coursearchitect', {number: done + 1, total: indexes.length});
            if (run !== this.run) {
                return;
            }
            this.progress(100 * (done + 1) / (indexes.length + 1), text);
            let result = null;
            let reason = null;
            try {
                result = await generateDraft({...this.request, section: JSON.stringify(tree.blueprint.sections[index])});
            } catch (error) {
                reason = error;
            }
            if (run !== this.run) {
                return;
            }
            await tree.updateSection(index, result?.blueprint.sections[0] ?? null, result?.warnings);
            if (['error_ailimit', 'error_aiunavailable', 'error_aipolicy'].includes(reason?.errorcode)) {
                // The next section would fail for the same reason.
                this.indexes = null;
                this.drawer.fail(reason);
                return;
            }
        }
        this.indexes = null;
        this.drawer.say(await getString(tree.failed.size ? 'draftincomplete' : 'draftready', 'local_coursearchitect'));
    }

    /**
     * Drafts one section again. While other sections are being drafted, it is added to them.
     *
     * @param {HTMLElement} button The button with the number of the section.
     */
    async retry(button) {
        const index = Number(button.dataset.index);
        button.disabled = true;
        if (this.indexes) {
            if (!this.indexes.includes(index, this.position + 1)) {
                this.indexes.push(index);
            }
        } else if (!this.drawer.drafting) {
            await this.work((run) => this.sections(run, [index]));
        }
    }

    /**
     * Ends a running draft because another blueprint takes its place.
     */
    cancel() {
        if (this.drawer.drafting) {
            this.run++;
            this.indexes = null;
            this.busy(false);
        }
    }

    /**
     * Stops after the current request. Its answer is ignored.
     */
    async stop() {
        this.cancel();
        this.drawer.say(await getString('draftstopped', 'local_coursearchitect'));
    }

    /**
     * Shows whether a draft is being written.
     *
     * @param {Boolean} busy Whether it is.
     */
    busy(busy) {
        this.drawer.busy(busy);
        this.form.querySelector('[type="submit"]').disabled = busy;
        this.panel.querySelector('[data-action="lca-stop"]').hidden = !busy;
        this.panel.querySelector('[data-region="lca-progress"]').hidden = !busy;
    }

    /**
     * Shows the progress.
     *
     * @param {Number} percent The progress.
     * @param {String} text What is being done.
     */
    progress(percent, text) {
        this.panel.querySelector('progress').value = percent;
        this.panel.querySelector('[data-region="lca-progress-text"]').textContent = text;
        this.drawer.say(text);
    }
}
