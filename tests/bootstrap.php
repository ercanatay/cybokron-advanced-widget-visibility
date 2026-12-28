<?php
/**
 * Minimal WordPress stubs, so the tests run with plain PHP and no database.
 *
 * Test state lives in $GLOBALS['wp'], see reset_wp().
 */

error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', __DIR__ . '/');
// CYBAWV_DIR runs the same tests against another copy of the plugin.
define('PLUGIN_ROOT', rtrim(getenv('CYBAWV_DIR') ?: dirname(__DIR__), '/'));

class WP_Term {
    public $term_id;
    public $parent;
    public $name;
    public $taxonomy;
    public function __construct($id, $parent = 0, $name = '', $taxonomy = 'category') {
        $this->term_id = $id;
        $this->parent = $parent;
        $this->name = $name;
        $this->taxonomy = $taxonomy;
    }
}
class WP_User {
    public $ID = 0;
    public $roles = [];
    public $caps = [];
}
class WP_Roles {
    public $roles = [];
}
class WP_REST_Response {
    private $data;
    public function __construct($data) {
        $this->data = $data;
    }
    public function get_data() {
        return $this->data;
    }
    public function set_data($data) {
        $this->data = $data;
    }
}
class WP_Widget {
    public $id;
    public $id_base;
    public function __construct($id_base, $number) {
        $this->id_base = $id_base;
        $this->id = $id_base . '-' . $number;
    }
    public function get_settings() {
        return get_option('widget_' . $this->id_base, []);
    }
    public function get_field_name($name) {
        return "widget-{$this->id_base}[1][$name]";
    }
}

function reset_wp() {
    $GLOBALS['wp'] = [
        'options' => [],
        'filters' => [],
        'caps' => ['edit_theme_options', 'manage_options'],
        'user' => null,
        'roles' => ['administrator' => ['name' => 'Administrator'], 'editor' => ['name' => 'Editor']],
        'taxonomies' => [],
        'terms' => [],
        'is' => [],
        'queried_id' => 0,
        'queried_object' => null,
        'parents' => [],
        'post_terms' => [],
        'menu' => [],
        'styles' => [],
        'term_queries' => 0,
        'sites' => null,
        'blog' => 1,
        'other_blogs' => [],
    ];
    $GLOBALS['wp_registered_widgets'] = [];
}
reset_wp();

// Options.
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['wp']['options']) ? $GLOBALS['wp']['options'][$name] : $default;
}
function update_option($name, $value) {
    $GLOBALS['wp']['options'][$name] = $value;
    return true;
}
function delete_option($name) {
    unset($GLOBALS['wp']['options'][$name]);
    return true;
}
function wp_load_alloptions() {
    return $GLOBALS['wp']['options'];
}

// Hooks.
function add_filter($hook, $callback, $priority = 10, $args = 1) {
    $GLOBALS['wp']['filters'][$hook][] = ['callback' => $callback, 'priority' => $priority];
    return true;
}
function add_action($hook, $callback, $priority = 10, $args = 1) {
    return add_filter($hook, $callback, $priority, $args);
}

// Users.
function current_user_can($capability) {
    return in_array($capability, $GLOBALS['wp']['caps'], true);
}
function is_user_logged_in() {
    return null !== $GLOBALS['wp']['user'];
}
function wp_get_current_user() {
    return $GLOBALS['wp']['user'] ?: new WP_User();
}
function wp_roles() {
    $roles = new WP_Roles();
    $roles->roles = $GLOBALS['wp']['roles'];
    return $roles;
}
function translate_user_role($name) {
    return $name;
}
/** Log in a user. Like WordPress, only registered roles end up in "roles". */
function log_in(array $assigned_roles) {
    $user = new WP_User();
    $user->ID = 5;
    $user->caps = array_fill_keys($assigned_roles, true);
    $user->roles = array_values(array_intersect($assigned_roles, array_keys($GLOBALS['wp']['roles'])));
    $GLOBALS['wp']['user'] = $user;
}

// Conditional tags.
function is_tag_true($name) {
    return !empty($GLOBALS['wp']['is'][$name]);
}
foreach (['is_admin', 'is_customize_preview', 'is_front_page', 'is_home', 'is_archive', 'is_search', 'is_404', 'is_single', 'is_category', 'is_page', 'is_shop', 'is_multisite'] as $tag) {
    eval("function $tag() { return is_tag_true('$tag'); }");
}
function is_tax($taxonomy = '') {
    return is_tag_true('is_tax');
}
function is_singular($type = '') {
    return is_tag_true('is_singular');
}
function is_post_type_archive($type = '') {
    return false;
}
function wc_get_page_id($page) {
    return $GLOBALS['wp']['is']['is_shop'];
}
/** Simulate a page view. */
function visit(array $tags, $queried_id = 0, $queried_object = null) {
    $GLOBALS['wp']['is'] = $tags;
    $GLOBALS['wp']['queried_id'] = $queried_id;
    $GLOBALS['wp']['queried_object'] = $queried_object;
}
function get_queried_object_id() {
    return $GLOBALS['wp']['queried_id'];
}
function get_queried_object() {
    return $GLOBALS['wp']['queried_object'];
}

// Content.
function get_ancestors($id, $type = '', $resource = '') {
    $ancestors = [];
    while (!empty($GLOBALS['wp']['parents'][$id])) {
        $id = $GLOBALS['wp']['parents'][$id];
        $ancestors[] = $id;
    }
    return $ancestors;
}
function get_post_ancestors($id) {
    return get_ancestors($id);
}
function get_post($id) {
    return (object) ['ID' => $id, 'post_parent' => isset($GLOBALS['wp']['parents'][$id]) ? $GLOBALS['wp']['parents'][$id] : 0];
}
function get_post_types($args = [], $output = 'names') {
    $types = [];
    foreach (['post' => 'Post', 'page' => 'Page'] as $name => $label) {
        $types[$name] = 'names' === $output ? $name : (object) ['name' => $name, 'labels' => (object) ['singular_name' => $label]];
    }
    return $types;
}
function post_type_exists($type) {
    return in_array($type, get_post_types(), true);
}
function taxonomy_exists($taxonomy) {
    return isset($GLOBALS['wp']['taxonomies'][$taxonomy]);
}
function get_taxonomy($taxonomy) {
    return taxonomy_exists($taxonomy) ? $GLOBALS['wp']['taxonomies'][$taxonomy] : false;
}
function get_taxonomies($args = [], $output = 'names') {
    return $GLOBALS['wp']['taxonomies'];
}
function register_test_taxonomy($name) {
    $GLOBALS['wp']['taxonomies'][$name] = (object) [
        'name' => $name,
        'label' => $name,
        'public' => true,
        'hierarchical' => true,
        'labels' => (object) ['singular_name' => $name],
    ];
}
function get_term($id, $taxonomy = '') {
    foreach ($GLOBALS['wp']['terms'] as $term) {
        if ($term->term_id === $id) {
            return $term;
        }
    }
    return null;
}
function get_terms($args) {
    $GLOBALS['wp']['term_queries']++;
    $terms = [];
    foreach ($GLOBALS['wp']['terms'] as $term) {
        if ($term->taxonomy === $args['taxonomy'] && (!isset($args['parent']) || $term->parent === $args['parent'])) {
            $terms[] = $term;
        }
    }
    return $terms;
}
function get_categories($args = []) {
    return get_terms(['taxonomy' => 'category']);
}
function get_pages($args = []) {
    return [(object) ['ID' => 12, 'post_title' => 'About', 'post_parent' => 0]];
}
function wp_get_post_terms($post_id, $taxonomy, $args = []) {
    return $GLOBALS['wp']['post_terms'];
}
function wp_get_post_categories($post_id) {
    return $GLOBALS['wp']['post_terms'];
}
function get_category($id) {
    return get_term($id, 'category');
}
function is_wp_error($thing) {
    return false;
}

// Formatting, simplified but with the same results for the values used here.
function absint($value) {
    return abs((int) $value);
}
function sanitize_key($key) {
    return is_scalar($key) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)) : '';
}
function sanitize_text_field($text) {
    return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $text)));
}
function wp_unslash($value) {
    return is_string($value) ? stripslashes($value) : $value;
}
function wp_json_encode($value) {
    return json_encode($value);
}
function esc_attr($text) {
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
function esc_html($text) {
    return esc_attr($text);
}
function __($text, $domain = '') {
    return $text;
}
function esc_html_e($text, $domain = '') {
    echo esc_html($text);
}
function esc_html__($text, $domain = '') {
    return esc_html($text);
}
function esc_url($url) {
    return esc_attr($url);
}
function checked($checked) {
    echo $checked ? " checked='checked'" : '';
}

// Admin.
define('CYBAWV_PLUGIN_URL', 'http://example.test/');
define('CYBAWV_VERSION', 'test');
function wp_enqueue_style($handle) {
    $GLOBALS['wp']['styles'][] = $handle;
}
function wp_enqueue_script() {
}
function wp_localize_script($handle, $name, $data) {
    $GLOBALS['wp']['localized'] = $data;
}
function add_menu_page($page_title, $menu_title, $capability) {
    $GLOBALS['wp']['menu'][] = $capability;
}
function admin_url($path) {
    return 'http://example.test/wp-admin/' . $path;
}
function settings_fields($group) {
    echo "<input type='hidden' name='option_page' value='" . esc_attr($group) . "'>";
}
function settings_errors() {
    echo '<div class="notice notice-success"></div>';
}
function submit_button() {
    echo '<p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary" value="Save Changes"></p>';
}

// Multisite.
function get_sites($args) {
    return array_slice($GLOBALS['wp']['sites'], $args['offset'], $args['number']);
}
function switch_to_blog($id) {
    $GLOBALS['wp']['other_blogs'][$GLOBALS['wp']['blog']] = $GLOBALS['wp']['options'];
    $GLOBALS['wp']['options'] = isset($GLOBALS['wp']['other_blogs'][$id]) ? $GLOBALS['wp']['other_blogs'][$id] : [];
    $GLOBALS['wp']['previous_blog'] = $GLOBALS['wp']['blog'];
    $GLOBALS['wp']['blog'] = $id;
}
function restore_current_blog() {
    $id = $GLOBALS['wp']['previous_blog'];
    $GLOBALS['wp']['other_blogs'][$GLOBALS['wp']['blog']] = $GLOBALS['wp']['options'];
    $GLOBALS['wp']['options'] = $GLOBALS['wp']['other_blogs'][$id];
    $GLOBALS['wp']['blog'] = $id;
}
