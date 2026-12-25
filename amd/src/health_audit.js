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
 * Runs the audit and shows the report.
 *
 * @module     local_coursearchitect/health_audit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getString} from 'core/str';
import {runAudit} from 'local_coursearchitect/repository';

/**
 * Controls the tab for the audit.
 */
export default class HealthAudit {
    /**
     * Prepares the tab.
     *
     * @param {HTMLElement} panel The tab panel.
     * @param {Object} drawer Course id and the functions work() and say() of the drawer.
     */
    constructor(panel, drawer) {
        this.report = panel.querySelector('[data-region="lca-report"]');
        this.drawer = drawer;
        const button = panel.querySelector('[data-action="lca-audit"]');
        button.addEventListener('click', () => drawer.work(button, () => this.run()));
    }

    /**
     * Runs the audit.
     */
    async run() {
        this.drawer.say(await getString('auditrunning', 'local_coursearchitect'));
        const report = await runAudit(this.drawer.courseid);
        const {html, js} = await Templates.renderForPromise('local_coursearchitect/audit_report', report);
        await Templates.replaceNodeContents(this.report, html, js);
        this.drawer.say(await getString('auditdone', 'local_coursearchitect', report));
        this.report.focus();
    }
}
