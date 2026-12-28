<?php
/**
 * Admin functionality for Cybokron Advanced Widget Visibility
 *
 * @package CybokronAdvancedWidgetVisibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Class
 */
class Cybawv_Visibility_Admin {

    /**
     * Upper bound for rules per widget and roles per rule.
     */
    const HARD_LIMIT = 200;

    /**
     * Messages for widgets whose submitted rules could not be saved, keyed by widget ID.
     *
     * @var array<string, string>
     */
    private $save_notices = [];

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('in_widget_form', [$this, 'render_visibility_ui'], 10, 3);
        add_filter('widget_update_callback', [$this, 'save_visibility_settings'], 10, 4);
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_assets($hook) {
        if ('widgets.php' !== $hook && 'customize.php' !== $hook) {
            return;
        }

        $taxonomies = $this->get_hierarchical_taxonomies();

        wp_enqueue_style(
            'cybawv-admin-css',
            CYBAWV_PLUGIN_URL . 'assets/css/admin.css',
            ['dashicons'],
            CYBAWV_VERSION
        );

        wp_enqueue_script(
            'cybawv-admin-js',
            CYBAWV_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            CYBAWV_VERSION,
            true
        );

        // Localize script
        wp_localize_script('cybawv-admin-js', 'cybawvData', [
            'pages' => $this->get_hierarchical_pages(),
            'categories' => $this->get_categories(),
            'postTypes' => $this->get_post_types(),
            'taxonomies' => $taxonomies,
            'taxonomyTerms' => $this->get_taxonomy_terms($taxonomies),
            'roles' => $this->get_user_roles(),
            'maxRules' => $this->get_max_rules(),
            'i18n' => [
                'visibility' => __('Visibility', 'cybokron-advanced-widget-visibility'),
                'show' => __('Show', 'cybokron-advanced-widget-visibility'),
                'hide' => __('Hide', 'cybokron-advanced-widget-visibility'),
                'if' => __('if', 'cybokron-advanced-widget-visibility'),
                'is' => __('is', 'cybokron-advanced-widget-visibility'),
                'page' => __('Page', 'cybokron-advanced-widget-visibility'),
                'category' => __('Category', 'cybokron-advanced-widget-visibility'),
                'postType' => __('Post Type', 'cybokron-advanced-widget-visibility'),
                'taxonomy' => __('Taxonomy', 'cybokron-advanced-widget-visibility'),
                'userRole' => __('User Role', 'cybokron-advanced-widget-visibility'),
                'frontPage' => __('Front Page', 'cybokron-advanced-widget-visibility'),
                'blog' => __('Blog', 'cybokron-advanced-widget-visibility'),
                'archive' => __('Archive', 'cybokron-advanced-widget-visibility'),
                'search' => __('Search', 'cybokron-advanced-widget-visibility'),
                'notFound' => __('404', 'cybokron-advanced-widget-visibility'),
                'single' => __('Single Post', 'cybokron-advanced-widget-visibility'),
                'loggedIn' => __('Logged In', 'cybokron-advanced-widget-visibility'),
                'loggedOut' => __('Logged Out', 'cybokron-advanced-widget-visibility'),
                'selectPostType' => __('Select a post type...', 'cybokron-advanced-widget-visibility'),
                'selectTaxonomy' => __('Select a taxonomy...', 'cybokron-advanced-widget-visibility'),
                'selectTerm' => __('Select a term...', 'cybokron-advanced-widget-visibility'),
                'selectRoles' => __('Select one or more roles...', 'cybokron-advanced-widget-visibility'),
                'configured' => __('Configured', 'cybokron-advanced-widget-visibility'),
                'includeChildren' => __('Include children', 'cybokron-advanced-widget-visibility'),
                'includeDescendants' => __('Include all descendants', 'cybokron-advanced-widget-visibility'),
                'matchAll' => __('Match all conditions', 'cybokron-advanced-widget-visibility'),
                'addCondition' => __('Add condition', 'cybokron-advanced-widget-visibility'),
                'remove' => __('Remove', 'cybokron-advanced-widget-visibility'),
                'done' => __('Done', 'cybokron-advanced-widget-visibility'),
                'delete' => __('Delete', 'cybokron-advanced-widget-visibility'),
                'selectPage' => __('Select a page...', 'cybokron-advanced-widget-visibility'),
                'selectCategory' => __('Select a category...', 'cybokron-advanced-widget-visibility'),
                'conditionType' => __('Condition type', 'cybokron-advanced-widget-visibility'),
                'unavailable' => __('currently unavailable', 'cybokron-advanced-widget-visibility'),
                'incomplete' => __('Select a value for every condition or remove the empty ones.', 'cybokron-advanced-widget-visibility'),
                'limitReached' => __('The maximum number of conditions has been reached.', 'cybokron-advanced-widget-visibility'),
                'noConditions' => __('No conditions. This widget is always shown.', 'cybokron-advanced-widget-visibility'),
                'roleHint' => __('Logged-out visitors have no role, so they never match this condition.', 'cybokron-advanced-widget-visibility'),
            ]
        ]);
    }

    /**
     * Get hierarchical pages with depth indicator
     */
    private function get_hierarchical_pages() {
        $pages = get_pages([
            'sort_column' => 'menu_order,post_title',
            'hierarchical' => true,
        ]);

        $options = [];
        foreach ($pages as $page) {
            $depth = count(get_post_ancestors($page->ID));
            $prefix = str_repeat('— ', $depth);
            $options[] = [
                'id' => $page->ID,
                'title' => $prefix . $this->clean_label($page->post_title),
                'parent' => $page->post_parent,
            ];
        }

        return $options;
    }

    /**
     * Get categories
     */
    private function get_categories() {
        $categories = get_categories([
            'hide_empty' => false,
            'hierarchical' => true,
        ]);

        return $this->build_term_options($categories);
    }

    /**
     * Build select options with a depth indicator from a full list of terms.
     */
    private function build_term_options($terms) {
        // Depth comes from a lookup map, so no query runs per term.
        $terms_by_id = [];
        foreach ($terms as $term) {
            if (is_object($term) && isset($term->term_id)) {
                $terms_by_id[$term->term_id] = $term;
            }
        }

        $options = [];
        foreach ($terms_by_id as $term) {
            $depth = 0;
            $parent = $term->parent;
            $seen = [];
            // Guard against circular references.
            while ($parent > 0 && isset($terms_by_id[$parent]) && !isset($seen[$parent])) {
                $seen[$parent] = true;
                $depth++;
                $parent = $terms_by_id[$parent]->parent;
            }

            $options[] = [
                'id' => $term->term_id,
                'title' => str_repeat('— ', $depth) . $this->clean_label($term->name),
                'parent' => $term->parent,
            ];
        }

        return $options;
    }

    /**
     * Turn a stored name into plain text for the admin UI.
     *
     * WordPress stores term names HTML-encoded and admin.js escapes on output, so
     * decoding here prevents "R&amp;D". Tags are stripped after decoding.
     */
    private function clean_label($text) {
        return sanitize_text_field(html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Get public post types
     */
    private function get_post_types() {
        $post_types = get_post_types(['public' => true], 'objects');
        $options = [];

        foreach ($post_types as $pt) {
            if ($pt->name === 'attachment') continue;
            $options[] = [
                'id' => $pt->name,
                'title' => $this->clean_label($pt->labels->singular_name),
            ];
        }

        return $options;
    }

    /**
     * Get hierarchical public taxonomies, excluding built-in category.
     */
    private function get_hierarchical_taxonomies() {
        $taxonomies = get_taxonomies([
            'public' => true,
            'hierarchical' => true,
        ], 'objects');

        $options = [];
        foreach ($taxonomies as $taxonomy) {
            if ($taxonomy->name === 'category') {
                continue;
            }

            $label = isset($taxonomy->labels->singular_name)
                ? $taxonomy->labels->singular_name
                : $taxonomy->label;

            $options[] = [
                'id' => sanitize_key($taxonomy->name),
                'title' => $this->clean_label($label),
            ];
        }

        usort($options, static function($a, $b) {
            return strcmp($a['title'], $b['title']);
        });

        return $options;
    }

    /**
     * Get taxonomy terms grouped by taxonomy slug.
     */
    private function get_taxonomy_terms($taxonomies) {
        $terms_by_taxonomy = [];

        if (!is_array($taxonomies)) {
            return $terms_by_taxonomy;
        }

        foreach ($taxonomies as $taxonomy_option) {
            if (empty($taxonomy_option['id']) || !is_scalar($taxonomy_option['id'])) {
                continue;
            }

            $taxonomy = sanitize_key((string) $taxonomy_option['id']);
            if (!$this->is_valid_hierarchical_taxonomy($taxonomy)) {
                continue;
            }

            $terms = get_terms([
                'taxonomy' => $taxonomy,
                'hide_empty' => false,
                'orderby' => 'name',
                'order' => 'ASC',
            ]);

            if (is_wp_error($terms) || !is_array($terms)) {
                $terms_by_taxonomy[$taxonomy] = [];
                continue;
            }

            $terms_by_taxonomy[$taxonomy] = $this->build_term_options($terms);
        }

        return $terms_by_taxonomy;
    }

    /**
     * Get user roles.
     */
    private function get_user_roles() {
        $wp_roles = wp_roles();
        $options = [];

        if (!($wp_roles instanceof WP_Roles) || !is_array($wp_roles->roles)) {
            return $options;
        }

        foreach ($wp_roles->roles as $slug => $role_data) {
            if (!is_string($slug) || !is_array($role_data)) {
                continue;
            }

            $label = isset($role_data['name']) && is_string($role_data['name'])
                ? translate_user_role($role_data['name'])
                : $slug;

            $options[] = [
                'id' => sanitize_key($slug),
                'title' => $this->clean_label($label),
            ];
        }

        usort($options, static function($a, $b) {
            return strcmp($a['title'], $b['title']);
        });

        return $options;
    }

    /**
     * Validate hierarchical public taxonomy slug.
     */
    private function is_valid_hierarchical_taxonomy($taxonomy) {
        if (!is_string($taxonomy) || $taxonomy === '' || $taxonomy === 'category') {
            return false;
        }

        $taxonomy_obj = get_taxonomy($taxonomy);

        if (!is_object($taxonomy_obj)) {
            return false;
        }

        return !empty($taxonomy_obj->public) && !empty($taxonomy_obj->hierarchical);
    }

    /**
     * Render visibility UI in widget form
     */
    public function render_visibility_ui($widget, $return, $instance) {
        // Security: Only render UI for users who can manage widgets
        if (!current_user_can('edit_theme_options')) {
            return;
        }

        $visibility = isset($instance['cybawv_visibility']) && is_array($instance['cybawv_visibility'])
            ? $instance['cybawv_visibility']
            : [];
        $widget_id = $widget->id;
        $panel_id = 'cybawv-panel-' . $widget_id;
        ?>
        <div class="cybawv-visibility-wrapper awv-app" data-widget-id="<?php echo esc_attr($widget_id); ?>">
            <p class="cybawv-visibility-toggle">
                <button type="button" class="button cybawv-visibility-button" aria-expanded="false" aria-controls="<?php echo esc_attr($panel_id); ?>">
                    <span class="awv-i dashicons dashicons-visibility" aria-hidden="true"></span>
                    <span><?php esc_html_e('Visibility', 'cybokron-advanced-widget-visibility'); ?></span>
                    <span class="awv-i awv-chev dashicons dashicons-arrow-down" aria-hidden="true"></span>
                </button>
                <?php if (!empty($visibility['rules'])): ?>
                    <span class="cybawv-visibility-status cybawv-has-rules" role="status"><span class="awv-i dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e('Configured', 'cybokron-advanced-widget-visibility'); ?></span>
                <?php endif; ?>
            </p>

            <?php if (isset($this->save_notices[$widget_id])): ?>
                <p class="cybawv-visibility-message" role="alert"><span class="awv-i dashicons dashicons-warning" aria-hidden="true"></span><span><?php echo esc_html($this->save_notices[$widget_id]); ?></span></p>
            <?php endif; ?>

            <div class="cybawv-visibility-panel" id="<?php echo esc_attr($panel_id); ?>" style="display: none;">
                <input type="hidden"
                       name="<?php echo esc_attr($widget->get_field_name('cybawv_visibility')); ?>"
                       class="cybawv-visibility-data"
                       value="<?php echo esc_attr(wp_json_encode($visibility)); ?>">

                <div class="cybawv-visibility-content">
                    <!-- JavaScript will render the UI here -->
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Save visibility settings
     *
     * A widget without rules is public, so stored rules are only replaced by a
     * complete, readable submission. Everything else keeps the stored rules.
     */
    public function save_visibility_settings($instance, $new_instance, $old_instance, $widget) {
        // Defensive check: avoid offset assignment on non-array instances.
        if (!is_array($instance)) {
            return $instance;
        }

        $visibility = is_array($old_instance) && isset($old_instance['cybawv_visibility'])
            ? $old_instance['cybawv_visibility']
            : null;

        // Security: Only users who can manage widgets may change the rules.
        if (current_user_can('edit_theme_options')
            && is_array($new_instance)
            && isset($new_instance['cybawv_visibility'])
        ) {
            $widget_id = is_object($widget) && isset($widget->id) ? (string) $widget->id : '';
            $visibility = $this->prepare_visibility($new_instance['cybawv_visibility'], $visibility, $widget_id);
        }

        // Never let the raw value through: some widgets return the submitted data as is.
        unset($instance['cybawv_visibility']);
        if (null !== $visibility) {
            $instance['cybawv_visibility'] = $visibility;
        }

        return $instance;
    }

    /**
     * Turn submitted visibility data into the value to store.
     *
     * @param mixed      $data      Submitted value, a JSON string or an array.
     * @param mixed|null $stored    Currently stored value, null if there is none.
     * @param string     $widget_id Widget ID, used to show a notice in the widget form.
     * @return mixed|null
     */
    private function prepare_visibility($data, $stored, $widget_id) {
        if (is_string($data)) {
            // WordPress already removed the slashes before calling the widget update.
            $data = json_decode($data, true);
        }

        // Rules are cleared only by an explicit empty "rules" list.
        if (!is_array($data) || !isset($data['rules']) || !is_array($data['rules'])) {
            return $stored;
        }

        $stored_count = is_array($stored) && isset($stored['rules']) && is_array($stored['rules'])
            ? count($stored['rules'])
            : 0;

        // Lowering the limit must not cut rules that are already stored.
        $max_rules = min(self::HARD_LIMIT, max($this->get_max_rules(), $stored_count));
        $submitted_rules = array_slice($data['rules'], 0, $max_rules);

        $rules = [];
        foreach ($submitted_rules as $submitted_rule) {
            $rule = $this->sanitize_rule($submitted_rule);
            if (null !== $rule) {
                $rules[] = $rule;
            }
        }

        if (count($rules) < count($data['rules'])) {
            // Dropping a rule can make the widget visible to more people.
            if ($stored_count > 0) {
                $this->save_notices[$widget_id] = __('The visibility conditions were incomplete or over the limit. The previous conditions were kept.', 'cybokron-advanced-widget-visibility');
                return $stored;
            }
            $this->save_notices[$widget_id] = __('Visibility conditions that were incomplete or over the limit were not saved.', 'cybokron-advanced-widget-visibility');
        }

        return [
            'action' => isset($data['action']) && 'hide' === $data['action'] ? 'hide' : 'show',
            'match_all' => !empty($data['match_all']),
            'rules' => $rules,
        ];
    }

    /**
     * Maximum number of rules per widget from the settings.
     */
    private function get_max_rules() {
        $settings = get_option('cybawv_settings', []);
        $max_rules = isset($settings['max_rules']) ? absint($settings['max_rules']) : 50;

        return max(1, min(self::HARD_LIMIT, $max_rules));
    }

    /**
     * Sanitize a single rule
     *
     * Checks the format only. A role, taxonomy, post type, page or term that does
     * not exist right now is kept, because its plugin may be inactive or it may
     * belong to another language. The frontend decides how to treat it.
     *
     * @param mixed $rule Submitted rule.
     * @return array|null Sanitized rule, null if it is malformed or has no value.
     */
    private function sanitize_rule($rule) {
        // Maximum value length to prevent database bloat
        $max_value_length = 100;

        if (!is_array($rule) || !isset($rule['type']) || !is_scalar($rule['type'])) {
            return null;
        }

        $type = sanitize_key((string) $rule['type']);
        $value = isset($rule['value']) && is_scalar($rule['value'])
            ? sanitize_text_field((string) $rule['value'])
            : '';

        // A shortened value would point to a different target.
        if (strlen($value) > $max_value_length) {
            return null;
        }

        $sanitized = [
            'type' => $type,
            'include_children' => false,
            'include_descendants' => false,
            'value' => '',
        ];

        switch ($type) {
            case 'user_role':
                // Backward-compatible fallback if a single scalar role value is provided.
                $candidates = isset($rule['values']) && is_array($rule['values']) ? $rule['values'] : [$value];
                if (count($candidates) > self::HARD_LIMIT) {
                    return null;
                }

                $roles = [];
                foreach ($candidates as $candidate) {
                    $role = is_scalar($candidate) ? sanitize_key((string) $candidate) : '';
                    if (strlen($role) > $max_value_length) {
                        return null;
                    }
                    if ($role !== '') {
                        $roles[] = $role;
                    }
                }

                if (empty($roles)) {
                    return null;
                }

                $sanitized['values'] = array_values(array_unique($roles));
                return $sanitized;

            case 'post_type':
                $sanitized['value'] = sanitize_key($value);
                return $sanitized['value'] !== '' ? $sanitized : null;

            case 'taxonomy':
                $taxonomy = isset($rule['taxonomy']) && is_scalar($rule['taxonomy'])
                    ? sanitize_key((string) $rule['taxonomy'])
                    : '';
                // Categories have their own rule type.
                if ($taxonomy === '' || $taxonomy === 'category' || strlen($taxonomy) > $max_value_length) {
                    return null;
                }
                $sanitized['taxonomy'] = $taxonomy;
                // Fall through: the term ID is handled like a page or category ID.

            case 'page':
            case 'category':
                $id = absint($value);
                if ($id <= 0) {
                    return null;
                }
                $sanitized['value'] = (string) $id;
                $sanitized['include_children'] = !empty($rule['include_children']);
                $sanitized['include_descendants'] = !empty($rule['include_descendants']);
                return $sanitized;

            case 'front_page':
            case 'blog':
            case 'archive':
            case 'search':
            case '404':
            case 'single':
            case 'logged_in':
            case 'logged_out':
                return $sanitized;

            default:
                return null;
        }
    }
}
