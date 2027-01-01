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
 * Drawer of the course page: opening, tabs, preview and the actions in the footer.
 *
 * @module     local_coursearchitect/architect_drawer
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import {getString, getStrings} from 'core/str';
import {saveCancelPromise} from 'core/notification';
import Pending from 'core/pending';
import {prefetchStrings, prefetchTemplates} from 'core/prefetch';
import Templates from 'core/templates';
import AiDrafter from 'local_coursearchitect/ai_drafter';
import BlueprintBuilder from 'local_coursearchitect/blueprint_builder';
import HealthAudit from 'local_coursearchitect/health_audit';
import PreviewTree from 'local_coursearchitect/preview_tree';
import {saveBlueprint, scaffoldItems, undoScaffold} from 'local_coursearchitect/repository';

const COMPONENT = 'local_coursearchitect';
const REOPEN = 'local_coursearchitect_reopen';

/**
 * Controls the drawer.
 */
class ArchitectDrawer {
    /**
     * Prepares the drawer.
     *
     * @param {HTMLElement} root The drawer.
     */
    constructor(root) {
        this.root = root;
        this.courseid = Number(root.dataset.courseid);
        this.contextid = Number(root.dataset.contextid);
        this.maxbytes = Number(root.dataset.maxbytes);
        this.source = '';
        this.dirty = false;
        this.trigger = document.querySelector('[data-action="lca-toggle"]');
        this.tree = new PreviewTree(this.region('tree'), () => this.updateCounts());

        new BlueprintBuilder(root.querySelector('[data-panel="blueprint"]'), this);
        const ai = root.querySelector('[data-panel="ai"]');
        this.drafter = ai ? new AiDrafter(ai, this) : null;
        const audit = root.querySelector('[data-panel="audit"]');
        if (audit) {
            new HealthAudit(audit, this);
        }
        this.listen();
        // Needed at a moment when the page is being left.
        prefetchTemplates([`${COMPONENT}/alert`]);
        prefetchStrings(COMPONENT, ['error_connection', 'reloadhint', 'sessionhint']);
        if (this.trigger) {
            // Clicks before this point would be lost.
            this.trigger.disabled = false;
        }
        this.reopen();
    }

    /**
     * Finds a part of the drawer.
     *
     * @param {String} name The region without its prefix.
     * @returns {HTMLElement|null}
     */
    region(name) {
        return this.root.querySelector(`[data-region="lca-${name}"]`);
    }

    /**
     * Adds the event listeners.
     */
    listen() {
        this.trigger?.addEventListener('click', () => this.toggle(this.root.hidden));
        this.root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                this.toggle(false);
            }
        });
        const tabs = [...this.root.querySelectorAll('[role="tab"]')];
        tabs.forEach((tab, i) => {
            tab.addEventListener('click', () => this.select(tab.dataset.tab));
            tab.addEventListener('keydown', (event) => {
                const next = {
                    ArrowRight: tabs[(i + 1) % tabs.length],
                    ArrowLeft: tabs[(i + tabs.length - 1) % tabs.length],
                    Home: tabs[0],
                    End: tabs[tabs.length - 1],
                }[event.key];
                if (next) {
                    event.preventDefault();
                    this.select(next.dataset.tab);
                    next.focus();
                }
            });
        });
        const actions = {
            'lca-close': () => this.toggle(false),
            'lca-scaffold': (button) => this.work(button, () => this.scaffold()),
            'lca-download': () => this.download(),
            'lca-save': (button) => this.work(button, () => this.save()),
            'lca-undo': (button) => this.undo(button),
            'lca-retry': (button) => this.drafter?.retry(button),
        };
        this.root.addEventListener('input', (event) => {
            if (event.target.matches('textarea') || this.region('tree').contains(event.target)) {
                this.dirty = true;
            }
        });
        // Also asked when Moodle opens the login page, because the session has ended.
        window.addEventListener('beforeunload', (event) => {
            if (this.dirty) {
                event.preventDefault();
                event.returnValue = '';
                // Runs once the question is answered, so only if somebody stays.
                setTimeout(() => this.stayed(), 1000);
            }
        });
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            actions[button?.dataset.action]?.(button);
        });
    }

    /**
     * Explains a locked button after somebody has stayed. Moodle does not answer a request that found the session ended.
     */
    async stayed() {
        if (this.drafting || this.root.hasAttribute('aria-busy')) {
            await this.alert('warning', await getString('sessionhint', COMPONENT));
        }
    }

    /**
     * Opens or closes the drawer.
     *
     * @param {Boolean} open Whether to open it.
     */
    toggle(open) {
        // The height of the navigation bar depends on the theme and on site messages.
        const navbar = document.querySelector('nav.navbar.fixed-top');
        this.root.style.setProperty('--lca-top', `${navbar ? navbar.getBoundingClientRect().bottom : 0}px`);
        this.root.hidden = !open;
        document.body.classList.toggle('lca-open', open);
        // The narrow layout centres the course index and the page around a fixed width, which does not fit beside the drawer.
        this.narrow ??= document.body.classList.contains('limitedwidth');
        if (this.narrow) {
            document.body.classList.toggle('limitedwidth', !open);
        }
        this.trigger?.setAttribute('aria-expanded', String(open));
        (open ? this.root.querySelector('#lca-title') : this.trigger)?.focus();
    }

    /**
     * Opens the drawer again after the page was loaded to show new content.
     */
    async reopen() {
        let message = null;
        try {
            message = sessionStorage.getItem(REOPEN);
            sessionStorage.removeItem(REOPEN);
        } catch {
            // Storage can be blocked. The drawer then stays closed.
        }
        if (message) {
            this.toggle(true);
            await this.alert('success', message);
        }
    }

    /**
     * Loads the page again and shows a message in the drawer.
     *
     * @param {String} message The message.
     * @returns {Promise} Never resolved.
     */
    reload(message) {
        // The page is left, so this is never resolved.
        new Pending(`${COMPONENT}/reload`);
        try {
            sessionStorage.setItem(REOPEN, message);
        } catch {
            // The new content is visible without the message as well.
        }
        // Seen when the page takes long, or when somebody stops it.
        getString('reloadhint', COMPONENT).then((hint) => this.alert('success', `${message}\n${hint}`)).catch(() => null);
        window.location.reload();
        // The buttons stay locked until the new page is there. A second click would add everything again.
        return Promise.race([]);
    }

    /**
     * Shows a tab. The preview belongs to the first two.
     *
     * @param {String} name The tab.
     */
    select(name) {
        this.root.querySelectorAll('[role="tab"]').forEach((tab) => {
            const active = tab.dataset.tab === name;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
        });
        this.root.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== name;
        });
        const preview = this.tree.blueprint !== null && name !== 'audit';
        this.region('preview').hidden = !preview;
        this.region('footer').hidden = !preview;
        this.region('body').scrollTop = 0;
    }

    /**
     * Shows a blueprint in the preview.
     *
     * @param {Object} data The answer of the web service.
     * @param {String} source Where the blueprint came from.
     */
    async show(data, source) {
        if (source !== 'ai') {
            this.drafter?.cancel();
        }
        this.source = source;
        this.region('alert').replaceChildren();
        await this.tree.show(data);
        this.region('save-name').value = data.blueprint.name;
        this.region('preview').hidden = false;
        this.region('footer').hidden = false;
        const title = this.root.querySelector('#lca-preview-title');
        title.scrollIntoView({block: 'start'});
        title.focus({preventScroll: true});
        this.say(await getString('previewready', COMPONENT));
    }

    /**
     * Updates the line with the numbers and the buttons that need a selection.
     */
    async updateCounts() {
        const counts = this.tree.counts();
        this.region('linkquestions').hidden = !counts.quizquestions;
        this.root.querySelectorAll('[data-action="lca-scaffold"], [data-action="lca-download"], [data-action="lca-save"]')
            .forEach((button) => {
                const locked = this.inserting && button.dataset.action === 'lca-scaffold';
                button.disabled = !counts.sections || this.drafting || locked;
            });
        const text = await getString('counts', COMPONENT, counts);
        this.region('counts').textContent = await getString('readytoinsert', COMPONENT, text);
    }

    /**
     * Blocks the actions of the preview while a draft is being written.
     *
     * @param {Boolean} drafting Whether a draft is being written.
     */
    busy(drafting) {
        this.drafting = drafting;
        if (this.tree.blueprint) {
            this.updateCounts();
        }
    }

    /**
     * Runs an action with a blocked button and shows its error.
     *
     * @param {HTMLElement|null} button The button.
     * @param {Function} action The action.
     */
    async work(button, action) {
        const pending = new Pending(`${COMPONENT}/work`);
        if (button) {
            button.disabled = true;
        }
        this.root.setAttribute('aria-busy', 'true');
        try {
            await action();
        } catch (error) {
            await this.fail(error);
        }
        this.root.removeAttribute('aria-busy');
        if (button) {
            button.disabled = false;
        }
        pending.resolve();
    }

    /**
     * Creates the selected items.
     */
    async scaffold() {
        // A change of the selection must not unlock the button while the server works.
        this.inserting = true;
        try {
            this.say(await getString('scaffolding', COMPONENT));
            const args = {
                courseid: this.courseid,
                blueprint: JSON.stringify(this.tree.selection()),
                source: this.source,
                hidden: this.root.querySelector('[data-option="hidden"]').checked,
                linkquestions: this.root.querySelector('[data-option="linkquestions"]').checked,
            };
            const result = await scaffoldItems({...args, requestid: this.requestId(JSON.stringify(args))});
            const counts = await getString('counts', COMPONENT, result.counts);
            this.dirty = false;
            await this.reload([await getString('scaffolddone', COMPONENT, counts), ...result.warnings].join('\n'));
        } finally {
            this.inserting = false;
        }
    }

    /**
     * An id for a request. The same request gets the same id again, so that the server can tell a repetition after a lost answer.
     *
     * @param {String} content What is requested.
     * @returns {String}
     */
    requestId(content) {
        if (this.last?.content !== content) {
            const id = Array.from(window.crypto.getRandomValues(new Uint32Array(4)), (part) => part.toString(36)).join('');
            this.last = {content, id};
        }
        return this.last.id;
    }

    /**
     * Asks a question, and only one at a time. The texts take a moment, in which a second click would ask again.
     *
     * @param {Function} question Opens the dialogue. Its promise is rejected if the answer is no.
     * @returns {Promise<Boolean>} Whether the answer is yes.
     */
    async ask(question) {
        if (this.asking) {
            return false;
        }
        this.asking = true;
        try {
            await question();
            return true;
        } catch {
            return false;
        } finally {
            this.asking = false;
        }
    }

    /**
     * Undoes the last scaffold after a question.
     *
     * @param {HTMLElement} button The button with the id of the operation.
     */
    async undo(button) {
        const agreed = await this.ask(async() => {
            const [title, question, label] = await getStrings(['undo', 'undoconfirm', 'undo'].map((key) => (
                {key, component: COMPONENT}
            )));
            await saveCancelPromise(title, question, label);
        });
        if (!agreed) {
            return;
        }
        await this.work(button, async() => {
            const result = await undoScaffold(this.courseid, Number(button.dataset.logid));
            const lines = [await getString('undone', COMPONENT, result)];
            if (result.kept) {
                lines.push(await getString('undokept', COMPONENT, result.kept));
            }
            await this.reload(lines.join('\n'));
        });
    }

    /**
     * Saves the selected items as a blueprint.
     */
    async save() {
        const name = this.region('save-name').value.trim();
        if (name === '') {
            this.region('save-name').focus();
            throw new Error(await getString('error_name', COMPONENT));
        }
        await saveBlueprint({
            courseid: this.courseid,
            name,
            blueprint: JSON.stringify(this.tree.selection()),
            scope: this.region('save-scope').value,
        });
        this.dirty = false;
        // The list is loaded again when it is opened.
        this.region('library').open = false;
        await this.alert('success', await getString('blueprintsaved', COMPONENT));
    }

    /**
     * Downloads the selected items as a JSON file.
     */
    download() {
        const blueprint = this.tree.selection();
        this.dirty = false;
        // Ids of course sections have no meaning in another course.
        blueprint.sections = blueprint.sections.map((section) => ({...section, target: 0}));
        const text = JSON.stringify(blueprint, (key, value) => (key === 'selected' ? undefined : value), 2);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([text], {type: 'application/json'}));
        link.download = `${(blueprint.name || 'course').replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '')}-blueprint.json`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    /**
     * Announces a text to screen readers.
     *
     * @param {String} text The text.
     */
    say(text) {
        this.region('status').textContent = text;
    }

    /**
     * Shows an error.
     *
     * @param {Object} error The error.
     * @returns {Promise}
     */
    fail(error) {
        return this.alert('danger', error?.message || String(error));
    }

    /**
     * Shows a message at the top of the drawer.
     *
     * @param {String} type success or danger.
     * @param {String} message The message as plain text, further lines become a list.
     */
    async alert(type, message) {
        const [text, ...notes] = message.split('\n');
        const {html, js} = await Templates.renderForPromise(
            'local_coursearchitect/alert',
            {type, text, notes, hasnotes: notes.length > 0}
        );
        await Templates.replaceNodeContents(this.region('alert'), html, js);
        this.region('alert').scrollIntoView({block: 'nearest'});
    }
}

/**
 * Starts the drawer.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lca-drawer"]');
    if (root) {
        new ArchitectDrawer(root);
    }
};
