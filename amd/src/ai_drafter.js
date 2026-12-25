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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
     * @param {Object} drawer Course id, context id and the functions show(), tree, say() and fail() of the drawer.
     */
    constructor(panel, drawer) {
        this.panel = panel;
        this.drawer = drawer;
        this.form = panel.querySelector('[data-form="ai"]');
        this.request = null;
        this.run = 0;
        this.form?.addEventListener('submit', (event) => {
            event.preventDefault();
            this.start();
        });
        panel.querySelector('[data-action="lca-stop"]')?.addEventListener('click', () => this.stop());
        panel.querySelector('[data-action="lca-policy"]')?.addEventListener('click', () => this.accept());
    }

    /**
     * Accepts the AI policy and shows the form.
     */
    async accept() {
        try {
            await acceptPolicy(this.drawer.contextid);
            this.panel.querySelector('[data-region="lca-policy"]').remove();
            this.form.hidden = false;
            this.form.elements.syllabus.focus();
        } catch (error) {
            this.drawer.fail(error);
        }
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
        const run = ++this.run;
        this.busy(true);
        this.progress(0, await getString('draftingoutline', 'local_coursearchitect'));
        try {
            const outline = await generateDraft(this.request);
            if (run !== this.run) {
                return;
            }
            await this.drawer.show(outline, 'ai');
            if (artefacts.length) {
                await this.sections(run, outline.blueprint.sections.map((section, i) => i));
            }
        } catch (error) {
            if (run === this.run) {
                this.drawer.fail(error);
            }
        }
        if (run === this.run) {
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
        let failed = 0;
        for (const [done, index] of indexes.entries()) {
            const text = await getString('draftingsection', 'local_coursearchitect', {number: done + 1, total: indexes.length});
            this.progress(100 * (done + 1) / (indexes.length + 1), text);
            let result = null;
            let reason = null;
            try {
                result = await generateDraft({...this.request, section: JSON.stringify(tree.blueprint.sections[index])});
            } catch (error) {
                reason = error;
                failed++;
            }
            if (run !== this.run) {
                return;
            }
            await tree.updateSection(index, result?.blueprint.sections[0] ?? null, result?.warnings);
            if (['error_ailimit', 'error_aiunavailable', 'error_aipolicy'].includes(reason?.errorcode)) {
                // The next section would fail for the same reason.
                this.drawer.fail(reason);
                return;
            }
        }
        this.drawer.say(await getString(failed ? 'draftincomplete' : 'draftready', 'local_coursearchitect'));
    }

    /**
     * Drafts one section again.
     *
     * @param {Number} index The section.
     */
    async retry(index) {
        const run = ++this.run;
        this.busy(true);
        await this.sections(run, [index]);
        if (run === this.run) {
            this.busy(false);
        }
    }

    /**
     * Stops after the current request. Its answer is ignored.
     */
    async stop() {
        this.run++;
        this.busy(false);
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
