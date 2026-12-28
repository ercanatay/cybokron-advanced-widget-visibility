<?php
/**
 * Migration, uninstall, settings page and admin lists.
 */

function run_uninstall() {
    if (!defined('WP_UNINSTALL_PLUGIN')) {
        define('WP_UNINSTALL_PLUGIN', 'x');
    }
    require PLUGIN_ROOT . '/uninstall.php';
}

test('SEC-06 rules and settings from 1.7.0 are carried over once', function () {
    $old = rules_data([role_rule(['editor'])]);
    $new = rules_data([]);
    $GLOBALS['wp']['options'] = [
        'widget_text' => [1 => ['wvd_visibility' => $old], 2 => ['wvd_visibility' => $old, 'cybawv_visibility' => $new], '_multiwidget' => 1],
        'widget_other' => 'not an array',
        'wvd_settings' => ['max_rules' => 7],
    ];
    Cybawv_Widget_Data::maybe_migrate();
    $widgets = get_option('widget_text');
    same($old, $widgets[1]['cybawv_visibility'], 'migrated');
    same($new, $widgets[2]['cybawv_visibility'], 'newer choice wins');
    same(['max_rules' => 7], get_option('cybawv_settings'));
    same(false, visible($widgets[1]['cybawv_visibility']), 'guest');

    $after_first_run = $GLOBALS['wp']['options'];
    Cybawv_Widget_Data::maybe_migrate();
    same($after_first_run, $GLOBALS['wp']['options'], 'second run');
});

test('SEC-09 uninstall keeps rules by default', function () {
    $widgets = [1 => ['cybawv_visibility' => rules_data([])]];
    $GLOBALS['wp']['options'] = ['widget_text' => $widgets, 'cybawv_settings' => ['max_rules' => 5]];
    run_uninstall();
    same(['widget_text' => $widgets], $GLOBALS['wp']['options']);
});

test('SEC-09 uninstall with opt-in cleans orphaned widgets and old keys', function () {
    $data = rules_data([]);
    $GLOBALS['wp']['options'] = [
        'sidebars_widgets' => 'corrupt',
        'widget_text' => [1 => ['title' => 'a', 'cybawv_visibility' => $data], 9 => ['wvd_visibility' => $data], '_multiwidget' => 1],
        'cybawv_settings' => ['delete_data_on_uninstall' => true],
        'wvd_settings' => [],
        'cybawv_data_version' => '1',
    ];
    run_uninstall();
    same([
        'sidebars_widgets' => 'corrupt',
        'widget_text' => [1 => ['title' => 'a'], 9 => [], '_multiwidget' => 1],
    ], $GLOBALS['wp']['options']);
});

test('SEC-09 uninstall visits every site and follows its own setting', function () {
    $widgets = [1 => ['cybawv_visibility' => rules_data([])]];
    $GLOBALS['wp']['is'] = ['is_multisite' => true];
    $GLOBALS['wp']['sites'] = range(1, 150);
    $GLOBALS['wp']['options'] = ['widget_text' => $widgets, 'cybawv_settings' => []];
    $GLOBALS['wp']['other_blogs'][150] = ['widget_text' => $widgets, 'cybawv_settings' => ['delete_data_on_uninstall' => true]];
    run_uninstall();
    same(['widget_text' => $widgets], $GLOBALS['wp']['options'], 'site 1');
    same(['widget_text' => [1 => []]], $GLOBALS['wp']['other_blogs'][150], 'site 150');
});

test('SEC-15 settings page requires manage_options', function () {
    $page = new Cybawv_Admin_Page();
    $page->add_menu_page();
    same(['manage_options'], $GLOBALS['wp']['menu']);
    $GLOBALS['wp']['caps'] = ['edit_theme_options'];
    ob_start();
    try {
        $page->render_page();
    } finally {
        $output = ob_get_clean();
    }
    same('', $output);
});

test('Settings form posts the same fields to options.php and shows the saved notice', function () {
    $GLOBALS['wp']['options']['cybawv_settings'] = ['global_bypass' => true, 'max_rules' => 999];
    ob_start();
    try {
        (new Cybawv_Admin_Page())->render_page();
    } finally {
        $html = ob_get_clean();
    }
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $form = $xpath->query('//form[@method="post"][@action="options.php"]');
    same(1, $form->length, 'form');

    $fields = [];
    foreach ($xpath->query('.//input', $form->item(0)) as $input) {
        $fields[$input->getAttribute('name')] = [$input->getAttribute('type'), $input->getAttribute('value'), $input->hasAttribute('checked')];
    }
    same([
        'option_page' => ['hidden', 'cybawv_settings_group', false],
        'cybawv_settings[global_bypass]' => ['checkbox', '1', true],
        'cybawv_settings[max_rules]' => ['number', '200', false],
        'cybawv_settings[delete_data_on_uninstall]' => ['checkbox', '1', false],
        'submit' => ['submit', 'Save Changes', false],
    ], $fields);

    same(1, $xpath->query('//*[contains(@class, "notice-success")]')->length, 'saved notice');
    foreach (['aria-describedby', 'aria-labelledby', 'for'] as $attribute) {
        foreach ($xpath->query("//*[@$attribute]") as $element) {
            $id = $element->getAttribute($attribute);
            same(1, $xpath->query("//*[@id='$id']")->length, "$attribute $id");
        }
    }
});

test('Stylesheet of the settings page is loaded only there', function () {
    $page = new Cybawv_Admin_Page();
    foreach (['index.php', 'widgets.php', 'toplevel_page_cybawv-settings'] as $hook) {
        $page->enqueue_assets($hook);
    }
    same(['cybawv-admin-css'], $GLOBALS['wp']['styles']);
});

test('SEC-16 number of term queries does not grow with the number of terms', function () {
    register_test_taxonomy('genre');
    for ($i = 1; $i <= 100; $i++) {
        $GLOBALS['wp']['terms'][] = new WP_Term($i, $i - 1, "T$i", 'genre');
    }
    (new Cybawv_Visibility_Admin())->enqueue_assets('widgets.php');
    // One query for categories and one for the taxonomy.
    same(2, $GLOBALS['wp']['term_queries']);
    same('— — T3', $GLOBALS['wp']['localized']['taxonomyTerms']['genre'][2]['title']);
});

test('SEC-22 names are sent as plain text', function () {
    $GLOBALS['wp']['terms'] = [new WP_Term(1, 0, 'R&amp;D'), new WP_Term(2, 0, '&lt;img src=x onerror=1&gt;X')];
    (new Cybawv_Visibility_Admin())->enqueue_assets('widgets.php');
    same(['R&D', 'X'], array_column($GLOBALS['wp']['localized']['categories'], 'title'));
});

test('SEC-11 rule limit reaches the admin script', function () {
    $GLOBALS['wp']['options']['cybawv_settings'] = ['max_rules' => 5];
    (new Cybawv_Visibility_Admin())->enqueue_assets('widgets.php');
    same(5, $GLOBALS['wp']['localized']['maxRules']);
});
