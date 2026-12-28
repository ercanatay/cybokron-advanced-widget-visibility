/**
 * Behavior of the visibility panel in assets/js/admin.js.
 *
 * Needs jsdom and jquery, which are not part of this repository:
 *   npm install --prefix /tmp/js jsdom@24.1.3 jquery@3.7.1
 *   NODE_PATH=/tmp/js/node_modules node --test tests/admin.test.js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

// CYBAWV_DIR runs the same tests against another copy of the plugin.
const root = process.env.CYBAWV_DIR || path.dirname(__dirname);
const jquery = fs.readFileSync(require.resolve('jquery/dist/jquery.js'), 'utf8');
const script = fs.readFileSync(path.join(root, 'assets/js/admin.js'), 'utf8');

const i18n = new Proxy({}, { get: (target, key) => String(key) });

async function openPanel(stored, data = {}) {
    const dom = new JSDOM(`<div class="widget"><div class="cybawv-visibility-wrapper">
        <p class="cybawv-visibility-toggle"><button type="button" class="cybawv-visibility-button" aria-expanded="false"></button></p>
        <div class="cybawv-visibility-panel" style="display:none"><input type="hidden" class="cybawv-visibility-data">
        <div class="cybawv-visibility-content"></div></div></div></div>`, { runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    window.eval(jquery);
    window.cybawvData = Object.assign({
        pages: [{ id: 12, title: 'About' }],
        categories: [{ id: 3, title: 'News' }],
        postTypes: [{ id: 'post', title: 'Post' }],
        taxonomies: [{ id: 'genre', title: 'Genre' }],
        taxonomyTerms: { genre: [{ id: 5, title: 'Rock' }] },
        roles: [{ id: 'editor', title: 'Editor' }],
        maxRules: '50',
        i18n,
    }, data);
    const $ = window.jQuery;
    $.fx.off = true;
    // jsdom has no layout, so ":visible" follows the display style.
    $.expr.pseudos.visible = (element) => element.style.display !== 'none';
    const $input = $('.cybawv-visibility-data').val(JSON.stringify(stored));
    window.eval(script);
    await new Promise((resolve) => $(resolve));
    await new Promise((resolve) => setTimeout(resolve, 0));
    $('.cybawv-visibility-button').trigger('click');
    return { window, $, saved: () => JSON.parse($input.val()), toggleMatchAll: () => $('.cybawv-match-all-checkbox').prop('checked', true).trigger('change') };
}

const show = (...rules) => ({ action: 'show', match_all: false, rules });

test('SEC-01 stored values missing from the lists survive an unrelated change', async () => {
    const panel = await openPanel(show(
        { type: 'page', value: '77', include_children: true, include_descendants: true },
        { type: 'category', value: '88' },
        { type: 'post_type', value: 'event' },
        { type: 'taxonomy', taxonomy: 'gone', value: '9' },
        { type: 'taxonomy', taxonomy: 'genre', value: '99' },
        { type: 'user_role', values: ['editor', 'vip'] },
    ));
    panel.toggleMatchAll();
    const saved = panel.saved();
    assert.equal(saved.match_all, true);
    assert.deepEqual(saved.rules.map((rule) => rule.value), ['77', '88', 'event', '9', '99', '']);
    assert.deepEqual(saved.rules.map((rule) => rule.taxonomy).filter(Boolean), ['gone', 'genre']);
    assert.deepEqual(saved.rules[5].values, ['editor', 'vip']);
    assert.equal(saved.rules[0].include_descendants, true);
    assert.equal(panel.$('.cybawv-rule-value option:selected').first().text(), '#77 (unavailable)');
});

test('SEC-01 unknown rule type is not turned into an empty page rule', async () => {
    const panel = await openPanel(show({ type: 'author', value: '4' }));
    panel.toggleMatchAll();
    assert.equal(panel.saved().rules[0].type, 'author');
});

test('SEC-01 "Done" does not accept a condition without a value', async () => {
    const panel = await openPanel(show());
    const { $ } = panel;
    $('.cybawv-add-rule').trigger('click');
    $('.cybawv-done-button').trigger('click');
    assert.equal($('.cybawv-visibility-status').length, 0);
    assert.notEqual($('.cybawv-visibility-panel').css('display'), 'none');
    assert.equal($('.cybawv-visibility-message').text(), 'incomplete');

    $('.cybawv-rule-value').val('12').trigger('change');
    assert.equal($('.cybawv-visibility-message').prop('hidden'), true);
    $('.cybawv-done-button').trigger('click');
    assert.equal($('.cybawv-visibility-panel').css('display'), 'none');
    assert.equal($('.cybawv-visibility-status').text(), 'configured');
    assert.deepEqual(panel.saved().rules, [{ type: 'page', value: '12', include_children: false, include_descendants: false }]);
});

test('Changing the type, picking roles and terms', async () => {
    const { $, saved } = await openPanel(show({ type: 'page', value: '12' }));
    $('.cybawv-rule-type').val('user_role').trigger('change');
    $('.cybawv-rule-values').val(['editor']).trigger('change');
    assert.deepEqual(saved().rules[0].values, ['editor']);
    assert.equal($('.cybawv-rule-options').length, 0);
    $('.cybawv-rule-type').val('taxonomy').trigger('change');
    $('.cybawv-rule-taxonomy').val('genre').trigger('change');
    $('.cybawv-rule-value').val('5').trigger('change');
    $('.cybawv-include-descendants').prop('checked', true).trigger('change');
    assert.deepEqual(saved().rules[0], { type: 'taxonomy', value: '5', include_children: true, include_descendants: true, taxonomy: 'genre' });
    $('.cybawv-rule-type').val('logged_in').trigger('change');
    $('.cybawv-done-button').trigger('click');
    assert.equal(saved().rules[0].type, 'logged_in');
});

test('SEC-03 "Delete" sends an explicit empty rule list', async () => {
    const { $, saved } = await openPanel(show({ type: 'page', value: '12' }));
    $('.cybawv-delete-rules').trigger('click');
    assert.deepEqual(saved().rules, []);
});

test('SEC-11 "Add condition" stops at the limit', async () => {
    const { $ } = await openPanel(show({ type: 'search' }), { maxRules: '2' });
    $('.cybawv-add-rule').trigger('click');
    assert.equal($('.cybawv-add-rule').prop('disabled'), true);
    assert.equal($('.cybawv-visibility-message').text(), 'limitReached');
    $('.cybawv-add-rule').prop('disabled', false).trigger('click');
    assert.equal($('.cybawv-rule').length, 2);
    $('.cybawv-rule-remove').last().trigger('click');
    assert.equal($('.cybawv-add-rule').prop('disabled'), false);
});

test('SEC-18 every select has a name, the button reports its state, focus moves', async () => {
    const { $, window } = await openPanel(show(
        { type: 'page', value: '12' }, { type: 'taxonomy', taxonomy: 'genre', value: '5' }, { type: 'user_role', values: ['editor'] },
    ));
    $('select').each((index, select) => assert.ok(select.getAttribute('aria-label'), select.className));
    assert.equal($('.cybawv-visibility-button').attr('aria-expanded'), 'true');
    $('.cybawv-rule-remove').first().trigger('click');
    assert.equal(window.document.activeElement.className, 'cybawv-add-rule');
    $('.cybawv-done-button').trigger('click');
    assert.equal($('.cybawv-visibility-button').attr('aria-expanded'), 'false');
});

test('Stored markup is escaped', async () => {
    const xss = '"><img src=x onerror=alert(1)>';
    const { $ } = await openPanel(show(
        { type: xss, value: xss }, { type: 'page', value: xss }, { type: 'taxonomy', taxonomy: xss, value: xss }, { type: 'user_role', values: [xss] },
    ), { pages: [{ id: 1, title: xss }] });
    assert.equal($('.cybawv-visibility-content img').length, 0);
    assert.equal($('.cybawv-rule').length, 4);
});
