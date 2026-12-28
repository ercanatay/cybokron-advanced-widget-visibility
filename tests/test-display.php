<?php
/**
 * Display decisions on the frontend.
 */

function decide($action, $match_all, array $rules) {
    return visible(rules_data($rules, $action, $match_all));
}

test('Decision table: show/hide, AND/OR', function () {
    visit(['is_search' => true]);
    $yes = ['type' => 'search'];
    $no = ['type' => '404'];
    foreach ([
        // action, match all, rules, visible
        ['show', false, [$yes], true],
        ['show', false, [$no], false],
        ['show', false, [$yes, $no], true],
        ['show', true, [$yes, $no], false],
        ['show', true, [$yes, $yes], true],
        ['hide', false, [$yes], false],
        ['hide', false, [$no], true],
        ['hide', false, [$yes, $no], false],
        ['hide', true, [$yes, $no], true],
        ['hide', true, [$yes, $yes], false],
        ['show', false, [], true],
        ['show', false, [['type' => 'legacy']], true],
    ] as $index => $case) {
        same($case[3], decide($case[0], $case[1], $case[2]), "case $index");
    }
});

test('SEC-01 unregistered role hides the widget from users who still have it', function () {
    log_in(['vip_member']);
    $vip = role_rule(['vip_member']);
    same(false, decide('show', false, [$vip]), 'show');
    same(false, decide('hide', false, [$vip]), 'hide');
    same(true, decide('show', false, [$vip, ['type' => 'logged_in']]), 'another rule already matches');
    same(true, decide('hide', true, [$vip, ['type' => 'logged_out']]), 'another rule already fails');
});

test('SEC-01 unregistered role does not affect other users', function () {
    $vip = role_rule(['vip_member']);
    same(true, decide('hide', false, [$vip]), 'guest');
    log_in(['editor']);
    same(true, decide('hide', false, [$vip]), 'editor');
    same(false, decide('show', false, [$vip]), 'editor');
});

test('Registered roles still match', function () {
    log_in(['editor']);
    same(true, decide('show', false, [role_rule(['editor'])]));
    same(false, decide('hide', false, [role_rule(['editor'])]));
    same(false, decide('show', false, [role_rule(['administrator'])]));
});

test('SEC-01 unregistered taxonomy hides the widget on single posts only', function () {
    $rule = ['type' => 'taxonomy', 'taxonomy' => 'genre', 'value' => '9'];
    visit(['is_singular' => true], 3);
    same(false, decide('hide', false, [$rule]), 'single, hide');
    same(false, decide('show', false, [$rule]), 'single, show');
    visit(['is_search' => true]);
    same(true, decide('hide', false, [$rule]), 'search, hide');
});

test('Page hierarchy: same page, child, grandchild, unrelated', function () {
    $GLOBALS['wp']['parents'] = [2 => 1, 3 => 2];
    foreach ([
        // current page, children, descendants, visible
        [1, false, false, true],
        [2, false, false, false],
        [2, true, false, true],
        [3, true, false, false],
        [3, true, true, true],
        [9, true, true, false],
    ] as $index => $case) {
        visit(['is_page' => true, 'is_singular' => true], $case[0]);
        same($case[3], decide('show', false, [['type' => 'page', 'value' => '1', 'include_children' => $case[1], 'include_descendants' => $case[2]]]), "case $index");
    }
});

test('Taxonomy hierarchy on term archives', function () {
    register_test_taxonomy('genre');
    $GLOBALS['wp']['parents'] = [2 => 1, 3 => 2];
    visit(['is_tax' => true], 3, new WP_Term(3, 2, 'c', 'genre'));
    $rule = ['type' => 'taxonomy', 'taxonomy' => 'genre', 'value' => '1'];
    same(false, decide('show', false, [$rule + ['include_children' => true]]));
    same(true, decide('show', false, [$rule + ['include_descendants' => true]]));
});

test('SEC-12 page rule matches the posts page and the shop page', function () {
    visit(['is_home' => true], 40);
    same(true, decide('show', false, [['type' => 'page', 'value' => '40']]), 'posts page');
    same(false, decide('show', false, [['type' => 'page', 'value' => '41']]), 'other page');
    visit(['is_home' => true, 'is_front_page' => true], 0);
    same(false, decide('show', false, [['type' => 'page', 'value' => '40']]), 'latest posts on the front page');
    visit(['is_shop' => 50, 'is_archive' => true], 0);
    same(true, decide('show', false, [['type' => 'page', 'value' => '50']]), 'shop page');
    visit(['is_shop' => -1, 'is_archive' => true], 0);
    same(false, decide('show', false, [['type' => 'page', 'value' => '1']]), 'no shop page set');
});

test('SEC-05 bypass applies only to users who can manage widgets', function () {
    $GLOBALS['wp']['options']['cybawv_settings'] = ['global_bypass' => true];
    same(true, decide('show', false, [['type' => '404']]), 'administrator');
    $GLOBALS['wp']['caps'] = [];
    same(false, decide('show', false, [['type' => '404']]), 'visitor');
});

test('SEC-08 malformed stored rules cause no PHP warning', function () {
    visit(['is_page' => true], 1);
    same(false, decide('show', false, [['type' => 'taxonomy', 'taxonomy' => ['x'], 'value' => ['y']]]));
    same(false, decide('show', false, [['type' => 'page', 'value' => ['y']]]));
});

test('SEC-04 REST response hides widget settings from users without permission', function () {
    $frontend = new Cybawv_Visibility_Frontend();
    $data = ['id' => 'text-1', 'rendered' => '', 'rendered_form' => '<form>', 'instance' => ['encoded' => 'x']];
    same($data, $frontend->filter_rest_widget(new WP_REST_Response($data))->get_data(), 'administrator');
    $GLOBALS['wp']['caps'] = [];
    same(['id' => 'text-1', 'rendered' => ''], $frontend->filter_rest_widget(new WP_REST_Response($data))->get_data(), 'anonymous');
    same(1, count($GLOBALS['wp']['filters']['rest_prepare_widget']));
});

test('SEC-13/20 hidden widgets are removed from frontend sidebar lists', function () {
    $GLOBALS['wp']['options']['widget_nav_menu'] = [
        2 => ['nav_menu' => 7, 'cybawv_visibility' => rules_data([['type' => 'search']])],
        3 => ['nav_menu' => 8],
    ];
    foreach ([2, 3] as $number) {
        $GLOBALS['wp_registered_widgets']["nav_menu-$number"] = [
            'callback' => [new WP_Widget('nav_menu', $number), 'display_callback'],
            'params' => [['number' => $number]],
        ];
    }
    $GLOBALS['wp_registered_widgets']['old-widget'] = ['callback' => 'old_widget', 'params' => []];
    $sidebars = [
        'wp_inactive_widgets' => ['nav_menu-2'],
        'navbar' => ['nav_menu-2', 'nav_menu-3', 'old-widget', 'not-registered-4'],
        'only-hidden' => ['nav_menu-2'],
        'array_version' => 3,
    ];
    $frontend = new Cybawv_Visibility_Frontend();
    $expected = $sidebars;
    $expected['navbar'] = ['nav_menu-3', 'old-widget', 'not-registered-4'];
    $expected['only-hidden'] = [];
    same($expected, $frontend->filter_sidebars_widgets($sidebars));
    visit(['is_search' => true]);
    same($sidebars, $frontend->filter_sidebars_widgets($sidebars), 'search page');
});

test('SEC-13 sidebar lists are not filtered in admin, Customizer or before the main query', function () {
    foreach ([['is_admin' => true], ['is_customize_preview' => true]] as $context) {
        reset_wp();
        visit($context);
        (new Cybawv_Visibility_Frontend())->enable_sidebar_filter();
        same(false, isset($GLOBALS['wp']['filters']['sidebars_widgets']), json_encode($context));
    }
    reset_wp();
    $frontend = new Cybawv_Visibility_Frontend();
    same(false, isset($GLOBALS['wp']['filters']['sidebars_widgets']), 'before wp');
    $frontend->enable_sidebar_filter();
    same(true, isset($GLOBALS['wp']['filters']['sidebars_widgets']), 'frontend');
});

test('SEC-20 widget filter runs before the default priority used by themes', function () {
    new Cybawv_Visibility_Frontend();
    same(5, $GLOBALS['wp']['filters']['widget_display_callback'][0]['priority']);
});
