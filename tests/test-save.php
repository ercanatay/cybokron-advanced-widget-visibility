<?php
/**
 * Saving rules: a stored rule must never disappear without an explicit request.
 */

function rules_data(array $rules, $action = 'show', $match_all = false) {
    return ['action' => $action, 'match_all' => $match_all, 'rules' => $rules];
}
function role_rule(array $roles) {
    return ['type' => 'user_role', 'values' => $roles, 'value' => ''];
}
/** Save a widget and return the stored visibility value, or null. */
function save_widget($submitted, $stored = null, array $instance = ['title' => 'x']) {
    $new = null === $submitted ? [] : ['cybawv_visibility' => is_array($submitted) ? json_encode($submitted) : $submitted];
    $old = null === $stored ? [] : ['cybawv_visibility' => $stored];
    $GLOBALS['admin'] = new Cybawv_Visibility_Admin();
    $saved = $GLOBALS['admin']->save_visibility_settings($instance, $new, $old, new WP_Widget('text', 1));
    return isset($saved['cybawv_visibility']) ? $saved['cybawv_visibility'] : null;
}
function visible($visibility) {
    $frontend = new Cybawv_Visibility_Frontend();
    return false !== $frontend->filter_widget_display(['cybawv_visibility' => $visibility], new WP_Widget('text', 1), []);
}
function rendered_form($visibility) {
    ob_start();
    $GLOBALS['admin']->render_visibility_ui(new WP_Widget('text', 1), null, ['cybawv_visibility' => $visibility]);
    return ob_get_clean();
}

test('SEC-01 role that is not registered: rule is kept and guests stay locked out', function () {
    $stored = rules_data([role_rule(['vip_member'])]);
    $saved = save_widget($stored, $stored);
    same(['vip_member'], $saved['rules'][0]['values']);
    same(false, visible($saved), 'guest');
});

test('SEC-01 missing role in an AND rule set does not widen the audience', function () {
    $stored = rules_data([['type' => 'logged_in'], role_rule(['vip_member'])], 'show', true);
    $saved = save_widget($stored, $stored);
    same(2, count($saved['rules']));
    log_in(['editor']);
    same(false, visible($saved), 'editor');
});

test('SEC-01 one missing role next to a registered role is kept', function () {
    $saved = save_widget(rules_data([role_rule(['editor', 'vip_member'])]));
    same(['editor', 'vip_member'], $saved['rules'][0]['values']);
});

test('SEC-01 missing taxonomy, term, post type and page are kept', function () {
    $saved = save_widget(rules_data([
        ['type' => 'taxonomy', 'taxonomy' => 'genre', 'value' => '9', 'include_descendants' => true],
        ['type' => 'post_type', 'value' => 'event'],
        ['type' => 'page', 'value' => '77', 'include_children' => true],
        ['type' => 'category', 'value' => '88'],
    ], 'hide'));
    same(['9', 'event', '77', '88'], array_column($saved['rules'], 'value'));
    same('genre', $saved['rules'][0]['taxonomy']);
    same(true, $saved['rules'][0]['include_descendants']);
    same(true, $saved['rules'][2]['include_children']);
    same('hide', $saved['action']);
});

test('SEC-01 deleted term of a registered taxonomy is kept', function () {
    register_test_taxonomy('genre');
    $saved = save_widget(rules_data([['type' => 'taxonomy', 'taxonomy' => 'genre', 'value' => '9']]));
    same('9', $saved['rules'][0]['value']);
});

test('SEC-01 incomplete submission keeps the stored rules and shows a notice', function () {
    $stored = rules_data([['type' => 'page', 'value' => '12'], ['type' => 'logged_in', 'value' => '']], 'show', true);
    foreach ([
        rules_data([['type' => 'page', 'value' => '']]),
        rules_data([['type' => 'logged_in'], ['type' => 'page', 'value' => '']], 'show', true),
        rules_data([role_rule([])]),
        rules_data([['type' => 'taxonomy', 'taxonomy' => '', 'value' => '3']]),
        rules_data([['type' => 'unknown', 'value' => '3']]),
        rules_data(['garbage']),
    ] as $index => $submitted) {
        same($stored, save_widget($submitted, $stored), "case $index");
        same(true, false !== strpos(rendered_form($stored), 'role="alert"'), "notice $index");
    }
});

test('SEC-01 valid changes are saved without a notice', function () {
    $stored = rules_data([['type' => 'page', 'value' => '12']]);
    $saved = save_widget(rules_data([['type' => 'page', 'value' => '13'], ['type' => 'search']], 'hide', true), $stored);
    same(['page', 'search'], array_column($saved['rules'], 'type'));
    same(['13', ''], array_column($saved['rules'], 'value'));
    same(true, $saved['match_all']);
    same(false, strpos(rendered_form($saved), 'role="alert"'));
});

test('SEC-03 missing field keeps the rules for an authorized user', function () {
    $stored = rules_data([['type' => 'page', 'value' => '12']]);
    same($stored, save_widget(null, $stored, ['title' => 'x', 'nav_menu' => 2]));
});

test('SEC-03 only an explicit empty rule list clears the rules', function () {
    $stored = rules_data([['type' => 'page', 'value' => '12']]);
    foreach (['', '[]', '{}', 'null', '{"rules":null}', '{"rules":"x"}'] as $submitted) {
        same($stored, save_widget($submitted, $stored), $submitted);
    }
    $cleared = save_widget(rules_data([]), $stored);
    same([], $cleared['rules']);
    same(true, visible($cleared));
});

test('SEC-07 broken JSON keeps the stored rules', function () {
    $stored = rules_data([['type' => 'page', 'value' => '12']]);
    same($stored, save_widget('{"action":"show","rules":[{"type":"pa', $stored));
});

test('SEC-07 JSON with escaped characters is not unslashed a second time', function () {
    $submitted = '{"action":"show","note":"a\\"b \\\\ \\u00e7","rules":[{"type":"page","value":"12"}]}';
    $saved = save_widget($submitted);
    same('12', $saved['rules'][0]['value']);
});

test('SEC-08 raw data is not stored for users without permission', function () {
    $GLOBALS['wp']['caps'] = [];
    $raw = ['title' => 'x', 'cybawv_visibility' => ['rules' => [['type' => ['x']]]]];
    same(null, save_widget(rules_data([['type' => 'page', 'value' => '12']]), null, $raw));
    $stored = rules_data([['type' => 'page', 'value' => '12']]);
    same($stored, save_widget(rules_data([]), $stored, $raw));
});

test('SEC-11 lowering the limit does not cut stored rules', function () {
    $rules = array_fill(0, 10, ['type' => 'page', 'value' => '12']);
    $GLOBALS['wp']['options']['cybawv_settings'] = ['max_rules' => 5];
    $stored = rules_data($rules, 'hide');
    same(10, count(save_widget($stored, $stored)['rules']), 'unchanged');
    same(9, count(save_widget(rules_data(array_slice($rules, 1)), $stored)['rules']), 'one removed');
    same($stored, save_widget(rules_data(array_merge($rules, $rules)), $stored), 'too many');
    same(5, count(save_widget($stored)['rules']), 'new widget');
});

test('SEC-11 more than 20 roles are kept', function () {
    $roles = array_map(static function ($i) {
        return "role_$i";
    }, range(1, 30));
    same($roles, save_widget(rules_data([role_rule($roles)]))['rules'][0]['values']);
});

test('SEC-22 types without a value store none, over-long values are rejected', function () {
    same('', save_widget(rules_data([['type' => 'search', 'value' => 'junk']]))['rules'][0]['value']);
    same([], save_widget(rules_data([['type' => 'post_type', 'value' => str_repeat('ç', 60)]]))['rules']);
});

test('Output of the widget form is escaped', function () {
    $GLOBALS['admin'] = new Cybawv_Visibility_Admin();
    same(false, strpos(rendered_form(rules_data([['type' => 'page', 'value' => '"><script>']])), '<script>'));
    rendered_form('corrupt');
});
