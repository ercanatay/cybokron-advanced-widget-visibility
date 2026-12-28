<?php
/**
 * Static checks for workflows, versions, translations and package contents.
 */

/** Translatable strings used in the plugin. */
function source_strings() {
    $strings = [];
    foreach (array_merge(glob(PLUGIN_ROOT . '/*.php'), glob(PLUGIN_ROOT . '/includes/*.php')) as $file) {
        preg_match_all("/(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\\('((?:[^'\\\\]|\\\\.)*)', 'cybokron-advanced-widget-visibility'\\)/", file_get_contents($file), $matches);
        foreach ($matches[1] as $string) {
            $strings[stripslashes($string)] = true;
        }
    }
    return array_keys($strings);
}
/** Entries of a .po or .pot file, without the header. */
function po_entries($file) {
    $entries = [];
    preg_match_all('/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)msgstr ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/m', file_get_contents($file), $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $parts = [];
        foreach ([1, 2] as $index) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $match[$index], $lines);
            $parts[] = stripcslashes(implode('', $lines[1]));
        }
        if ($parts[0] !== '') {
            $entries[$parts[0]] = $parts[1];
        }
    }
    return $entries;
}

test('SEC-02 workflows pin every action to a commit and use minimal permissions', function () {
    $files = glob(PLUGIN_ROOT . '/.github/workflows/*.yml');
    same(true, count($files) > 0);
    foreach ($files as $file) {
        $name = basename($file);
        $yaml = file_get_contents($file);
        preg_match_all('/^\s*(?:-\s*)?uses:\s*(.+)$/m', $yaml, $uses);
        same(true, count($uses[1]) > 0, $name);
        foreach ($uses[1] as $use) {
            same(1, preg_match('/^[\w.-]+\/[\w.\/-]+@[0-9a-f]{40} # v?\d+\.\d+\.\d+$/', trim($use)), "$name: $use");
        }
        same(1, preg_match('/^permissions:\n  contents: read\n(?! )/m', $yaml), "$name permissions");
        same(0, preg_match('/pull_request_target|workflow_run|:\s*write(-all)?\s*$/m', $yaml), "$name triggers and write access");
        same(substr_count($yaml, 'actions/checkout@'), substr_count($yaml, 'persist-credentials: false'), "$name checkout credentials");
        same(0, preg_match('/run:.*\$\{\{|^\s{10,}[^#\n]*\$\{\{\s*github\.event/m', preg_replace('/^\s*[A-Z_]+: \$\{\{.*$/m', '', $yaml)), "$name expression in script");
    }
});

test('SEC-02/14 deploy job is gated', function () {
    $yaml = file_get_contents(PLUGIN_ROOT . '/.github/workflows/deploy.yml');
    list($before, $deploy) = explode("\n  deploy:\n", $yaml);
    same(1, preg_match('/^    environment: wordpress-org$/m', $deploy), 'environment');
    same(1, preg_match('/^    needs: validate$/m', $deploy), 'needs');
    same(false, strpos($before, 'secrets.'), 'secrets outside the deploy job');
    same(1, preg_match('/^    if: \$\{\{ !github\.event\.release\.prerelease \}\}$/m', $before), 'pre-release');
    same(true, false !== strpos($before, '"${TAG#v}"'), 'tag check');
});

test('Versions match', function () {
    $main = file_get_contents(PLUGIN_ROOT . '/cybokron-advanced-widget-visibility.php');
    $readme = file_get_contents(PLUGIN_ROOT . '/readme.txt');
    $markdown = file_get_contents(PLUGIN_ROOT . '/README.md');
    preg_match('/Version:\s*([\d.]+)/', $main, $header);
    preg_match("/CYBAWV_VERSION', '([\d.]+)'/", $main, $constant);
    preg_match('/^Stable tag: ([\d.]+)$/m', $readme, $stable);
    preg_match('/== Changelog ==\s+= ([\d.]+) =/', $readme, $changelog);
    preg_match('/^\*\*Stable tag:\*\* ([\d.]+)$/m', $markdown, $markdown_stable);
    preg_match('/^## Changelog\s+### ([\d.]+) /m', $markdown, $markdown_changelog);
    foreach ([$constant, $stable, $changelog, $markdown_stable, $markdown_changelog] as $index => $match) {
        same($header[1], $match[1], "version $index");
    }
    preg_match('/^Tested up to: ([\d.]+)$/m', $readme, $tested);
    preg_match('/^\*\*Tested up to:\*\* ([\d.]+)$/m', $markdown, $markdown_tested);
    same($tested[1], $markdown_tested[1], 'tested up to');
});

test('Development files are excluded from the package', function () {
    $ignored = file(PLUGIN_ROOT . '/.distignore', FILE_IGNORE_NEW_LINES);
    foreach (['.git', '.github', 'tests', 'composer.json', 'composer.lock', 'README.md', 'blueprint.json', '.DS_Store', 'Backup', '*.zip', '.distignore'] as $pattern) {
        same(true, in_array($pattern, $ignored, true), $pattern);
    }
});

test('SEC-23 images are small', function () {
    foreach (glob(PLUGIN_ROOT . '/assets/images/*.png') as $file) {
        same(true, filesize($file) < 100 * 1024, basename($file));
    }
    same([128, 128], array_slice(getimagesize(PLUGIN_ROOT . '/assets/images/icon-128x128.png'), 0, 2));
});

test('SEC-24 blueprint installs this plugin and each plugin once', function () {
    $blueprint = json_decode(file_get_contents(PLUGIN_ROOT . '/blueprint.json'), true);
    $slugs = isset($blueprint['plugins']) ? $blueprint['plugins'] : [];
    foreach ($blueprint['steps'] as $step) {
        $slugs[] = $step['pluginData']['slug'];
    }
    same(['cybokron-advanced-widget-visibility', 'plugin-check'], $slugs);
});

test('SEC-17 template and all translations match the source strings', function () {
    $source = source_strings();
    same(true, count($source) > 40, 'strings found');
    // "wp i18n make-pot" also adds the plugin header, which translations may leave empty.
    $main = file_get_contents(PLUGIN_ROOT . '/cybokron-advanced-widget-visibility.php');
    preg_match_all('/^ \* (?:Plugin Name|Plugin URI|Description|Author|Author URI):\s*(.+)$/m', $main, $header);
    $catalog_strings = array_unique(array_merge($source, $header[1]));
    sort($catalog_strings, SORT_STRING);

    $template = array_keys(po_entries(PLUGIN_ROOT . '/languages/cybokron-advanced-widget-visibility.pot'));
    sort($template, SORT_STRING);
    same([], array_values(array_diff($catalog_strings, $template)), 'missing in .pot:');
    same([], array_values(array_diff($template, $catalog_strings)), 'obsolete in .pot:');

    $files = glob(PLUGIN_ROOT . '/languages/*.po');
    same(30, count($files));
    foreach ($files as $file) {
        $entries = po_entries($file);
        same([], array_values(array_diff($template, array_keys($entries))), basename($file) . ' missing:');
        foreach ($source as $id) {
            $translation = $entries[$id];
            same(true, trim($translation) !== '', basename($file) . ": $id");
            same(substr_count($id, '%s'), substr_count($translation, '%s'), basename($file) . ": $id");
        }
        same(true, is_file(substr($file, 0, -2) . 'mo'), basename($file) . ' .mo');
    }
});
