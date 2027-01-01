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
 * The drawer: previews, drafts, adding, undoing and saving, also when the server does not answer.
 *
 * @module     local_coursearchitect/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, template, text, type} from './kit/moodle.mjs';

const WS = 'local_coursearchitect_';

for (const name of modules()) {
    test(`${name} loads and exports something`, async() => {
        page();
        assert.ok(Object.keys(await load(name)).length);
    });
}

/**
 * A section of a blueprint with one page.
 *
 * @param {String} name
 * @param {String} [content] The text of the page
 * @returns {Object}
 */
const section = (name, content = '') => ({name, summary: '', target: 0, activities: [
    {type: 'page', name: `Page of ${name}`, intro: '', content, completion: 'auto', grade: 0, rubric: null, questions: []},
]});

/**
 * An answer of the web services that return a blueprint.
 *
 * @param {Object[]} sections
 * @returns {Object}
 */
const answer = (...sections) => ({blueprint: JSON.stringify({name: 'Statistics', sections}), targets: [], warnings: []});

/**
 * The drawer as the server prints it, started.
 *
 * @param {Object} [more] Further values for the template
 * @returns {Promise<Object>}
 */
const drawer = async(more = {}) => {
    page('<button data-action="lca-toggle" disabled></button>' + template('drawer', {
        courseid: 2, contextid: 10, maxweeks: 52, maxbytes: 1000, canaudit: true, showai: true, undo: {logid: 5, summary: 'Today'},
        patterns: [{key: 'lab', name: 'Lab', description: 'Lab work'}],
        ai: {available: true, needspolicy: false, syllabuslimit: 20000}, ...more,
    }));
    window.crypto = globalThis.crypto;
    (await load('architect_drawer')).init();
    await settle();
    const find = (selector) => document.querySelector(selector);
    return {
        find,
        all: (selector) => [...document.querySelectorAll(selector)],
        press: async(selector) => {
            find(selector).click();
            await settle();
        },
        submit: async(name) => {
            find(`[data-form="${name}"] [type="submit"]`).click();
            await settle();
        },
        alert: () => find('[data-region="lca-alert"]').textContent.replace(/\s+/g, ' ').trim(),
        names: () => [...document.querySelectorAll('[data-name]')].map((field) => field.value),
    };
};

/** Answers that a test gives by hand, one after the other. */
const byhand = () => {
    const waiting = [];
    const service = () => new Promise((resolve, reject) => waiting.push({resolve, reject}));
    return {waiting, service, next: async(value) => {
        const {resolve, reject} = waiting.shift();
        (value instanceof Error ? reject : resolve)(value);
        await settle();
    }};
};

/** Loads the outline "Mine" into the preview. */
const outline = async(view) => {
    server.answers({[`${WS}prepare_blueprint`]: answer(section('Mine'))});
    type(view.find('#lca-outline'), '# Mine');
    await view.submit('outline');
};

test('The button opens the drawer, and the texts of a preview are shown as they are', async() => {
    const view = await drawer();
    assert.equal(view.find('[data-action="lca-toggle"]').disabled, false);
    await view.press('[data-action="lca-toggle"]');
    assert.equal(view.find('#lca-drawer').hidden, false);
    server.answers({[`${WS}prepare_blueprint`]: {...answer(section('<img src=x onerror=alert(1)> A & B')), warnings: ['p<0.05 & more']}});
    await view.submit('outline');
    assert.deepEqual(view.names(), ['<img src=x onerror=alert(1)> A & B', 'Page of <img src=x onerror=alert(1)> A & B']);
    assert.equal(view.all('.lca-tree img').length, 0);
    assert.equal(view.find('.lca-warnings').textContent.trim(), 'p<0.05 & more');
});

test('Another blueprint loaded while a draft is being written is not changed by the draft', async() => {
    const view = await drawer();
    const drafts = byhand();
    server.answers({[`${WS}generate_draft`]: drafts.service});
    type(view.find('#lca-syllabus'), 'Statistics');
    await view.submit('ai');
    await drafts.next(answer(section('Week 1'), section('Week 2')));
    assert.equal(drafts.waiting.length, 1);
    await outline(view);
    assert.deepEqual(view.names(), ['Mine', 'Page of Mine']);
    await drafts.next(answer(section('Week 1', '<p>Drafted</p>')));
    assert.deepEqual(view.names(), ['Mine', 'Page of Mine']);
    assert.equal(view.all('.lca-tree details').length, 0);
    assert.equal(server.named('generate_draft').length, 2);
    assert.equal(view.find('[data-action="lca-scaffold"]').disabled, false);
    assert.equal(view.find('[data-form="ai"] [type="submit"]').disabled, false);
});

test('Trying a failed section again does not end the draft of the other sections', async() => {
    const view = await drawer();
    const drafts = byhand();
    server.answers({[`${WS}generate_draft`]: drafts.service});
    type(view.find('#lca-syllabus'), 'Statistics');
    await view.submit('ai');
    await drafts.next(answer(section('Week 1'), section('Week 2'), section('Week 3')));
    await drafts.next(refusal('error_aianswer'));
    await view.press('[data-action="lca-retry"]');
    await drafts.next(answer(section('x', '<p>Two</p>')));
    await drafts.next(answer(section('x', '<p>Three</p>')));
    await drafts.next(answer(section('x', '<p>One</p>')));
    assert.deepEqual(view.all('.lca-tree .lca-details .lca-text').map((one) => one.textContent), ['One', 'Two', 'Three']);
    assert.equal(view.find('[data-action="lca-retry"]'), null);
    assert.equal(view.find('[data-region="lca-status"]').textContent, text('draftready'));
    assert.equal(view.find('[data-action="lca-scaffold"]').disabled, false);
});

test('Stop ends a draft at once, and a section can be tried again afterwards', async() => {
    const view = await drawer();
    const drafts = byhand();
    server.answers({[`${WS}generate_draft`]: drafts.service});
    type(view.find('#lca-syllabus'), 'Statistics');
    await view.submit('ai');
    await drafts.next(answer(section('Week 1'), section('Week 2')));
    await drafts.next(refusal('error_aianswer'));
    await view.press('[data-action="lca-stop"]');
    assert.equal(view.find('[data-action="lca-scaffold"]').disabled, false);
    await view.press('[data-action="lca-retry"]');
    await drafts.next(answer(section('x', '<p>Late</p>')));
    await drafts.next(answer(section('x', '<p>One</p>')));
    assert.deepEqual(view.all('.lca-tree .lca-details .lca-text').map((one) => one.textContent), ['One']);
});

test('A limit reached in the middle of a draft is named, and the rest is not requested', async() => {
    const view = await drawer();
    const drafts = byhand();
    server.answers({[`${WS}generate_draft`]: drafts.service});
    type(view.find('#lca-syllabus'), 'Statistics');
    await view.submit('ai');
    await drafts.next(answer(section('Week 1'), section('Week 2'), section('Week 3')));
    await drafts.next(refusal('error_ailimit', 'Limit of 30 reached'));
    assert.equal(view.alert(), 'Limit of 30 reached');
    assert.equal(server.named('generate_draft').length, 2);
    assert.equal(view.find('[data-action="lca-scaffold"]').disabled, false);
});

test('Two quick clicks on Undo ask once', async() => {
    const view = await drawer();
    view.find('[data-action="lca-undo"]').click();
    await view.press('[data-action="lca-undo"]');
    assert.equal(seen.questions.length, 1);
    seen.questions[0].answer(false);
    await settle();
    assert.equal(server.requests.length, 0);
    server.answers({[`${WS}undo_scaffold`]: {activities: 1, questions: 0, sections: 1, kept: 0}});
    await view.press('[data-action="lca-undo"]');
    seen.questions[1].answer(true);
    await settle();
    assert.equal(server.named('undo_scaffold').length, 1);
    assert.deepEqual(seen.went, ['reload']);
});

test('Two quick clicks on Delete ask once, and the name is shown as text', async() => {
    const view = await drawer();
    server.answers({
        [`${WS}list_blueprints`]: [{id: 7, name: '<b>A & B</b>', scopename: 'Only me', date: 'Today', candelete: true}],
        [`${WS}delete_blueprint`]: {deleted: true},
    });
    const library = view.find('[data-region="lca-library"]');
    library.open = true;
    library.dispatchEvent(new window.Event('toggle'));
    await settle();
    view.find('[data-action="lca-delete"]').click();
    await view.press('[data-action="lca-delete"]');
    assert.equal(seen.questions.length, 1);
    assert.ok(seen.questions[0].question.includes('&lt;b&gt;A &amp; B&lt;/b&gt;'));
    seen.questions[0].answer(true);
    await settle();
    assert.equal(server.named('delete_blueprint').length, 1);
});

test('Two quick clicks add the content once, and a repetition after a lost answer has the same id', async() => {
    const view = await drawer();
    await outline(view);
    server.answers({[`${WS}scaffold_items`]: {logid: 1, counts: {sections: 1, activities: 1, rubrics: 0, questions: 0}, warnings: []}});
    server.state = 'down';
    await view.press('[data-action="lca-scaffold"]');
    assert.deepEqual(view.names(), ['Mine', 'Page of Mine']);
    server.state = 'ok';
    view.find('[data-action="lca-scaffold"]').click();
    await view.press('[data-action="lca-scaffold"]');
    const requests = server.named('scaffold_items');
    assert.equal(requests.length, 2);
    assert.equal(requests[0].args.requestid, requests[1].args.requestid);
    assert.match(requests[0].args.requestid, /^[a-z0-9]{8,}$/);
    assert.deepEqual(seen.went, ['reload']);
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`A server that is ${state} gets a message people understand, and the button works again`, async() => {
        const view = await drawer();
        type(view.find('#lca-outline'), '# Mine');
        server.state = state;
        await view.submit('outline');
        assert.equal(view.alert(), text('error_connection'));
        assert.equal(view.find('#lca-outline').value, '# Mine');
        assert.equal(view.find('[data-form="outline"] [type="submit"]').disabled, false);
        assert.equal(view.find('#lca-drawer').hasAttribute('aria-busy'), false);
    });
}

test('A server that never answers gives the button back', async() => {
    const view = await drawer();
    mock.timers.enable({apis: ['setTimeout']});
    try {
        server.state = 'hanging';
        view.find('[data-form="outline"] [type="submit"]').click();
        for (let i = 0; i < 20; i++) {
            await Promise.resolve();
        }
        mock.timers.tick(30 * 60 * 1000);
    } finally {
        mock.timers.reset();
    }
    await settle();
    assert.equal(view.alert(), text('error_connection'));
    assert.equal(view.find('[data-form="outline"] [type="submit"]').disabled, false);
});

test('The reason of a refusal is readable, although Moodle sends it as HTML', async() => {
    const view = await drawer();
    const message = 'Students have already worked with "Mean &amp; median, n&lt;30".';
    server.answers({[`${WS}prepare_blueprint`]: refusal('error_undouserdata', message)});
    await view.submit('outline');
    assert.equal(view.alert(), 'Students have already worked with "Mean & median, n<30".');
});

test('When the login has ended, the browser asks before typed text is left', async() => {
    const view = await drawer();
    type(view.find('#lca-outline'), '# Mine');
    view.find('#lca-outline').dispatchEvent(new window.Event('input', {bubbles: true}));
    server.state = 'loggedout';
    await view.submit('outline');
    assert.equal(seen.signin.length, 1);
    const leaving = new window.Event('beforeunload', {cancelable: true});
    window.dispatchEvent(leaving);
    assert.equal(leaving.defaultPrevented, true);
    assert.equal(view.find('#lca-outline').value, '# Mine');
});

test('The policy is accepted once, then the form is there', async() => {
    const view = await drawer({ai: {available: true, needspolicy: true, policy: '<p>Policy</p>', syllabuslimit: 0}});
    server.answers({'core_ai_set_policy_status': {success: true}});
    view.find('[data-action="lca-policy"]').click();
    await view.press('[data-action="lca-policy"]');
    assert.equal(server.requests.length, 1);
    assert.equal(view.find('[data-region="lca-policy"]'), null);
    assert.equal(view.find('[data-form="ai"]').hidden, false);
    assert.equal(view.alert(), '');
});

test('Only what is selected is added, and a rubric can be left out on its own', async() => {
    const view = await drawer();
    const rubric = {name: 'Report', criteria: [{description: 'Data', levels: [{score: 0, definition: 'No'}, {score: 1, definition: 'Yes'}]}]};
    const task = {type: 'assign', name: 'Report', intro: '', content: '', completion: 'auto', grade: 100, rubric, questions: []};
    const week = {name: 'Week 1', summary: '', target: 0, activities: [...section('a').activities, task]};
    server.answers({
        [`${WS}prepare_blueprint`]: answer(week, section('Week 2')),
        [`${WS}scaffold_items`]: refusal('error_locked', 'Locked'),
    });
    await view.submit('outline');
    await view.press('[data-item="1"]');
    for (const item of ['1', '0-1-r']) {
        const box = view.find(`[data-item="${item}"]`);
        box.checked = false;
        box.dispatchEvent(new window.Event('change', {bubbles: true}));
    }
    await settle();
    await view.press('[data-action="lca-scaffold"]');
    const sent = JSON.parse(server.named('scaffold_items')[0].args.blueprint);
    assert.deepEqual(sent.sections.map((one) => one.name), ['Week 1']);
    assert.deepEqual(sent.sections[0].activities.map((one) => one.rubric), [null, null]);
    assert.equal(view.alert(), 'Locked');
    assert.equal(view.find('[data-action="lca-scaffold"]').disabled, false);
});
