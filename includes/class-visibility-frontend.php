<?php
/**
 * Frontend functionality for Cybokron Advanced Widget Visibility
 *
 * @package CybokronAdvancedWidgetVisibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend Class
 */
class Cybawv_Visibility_Frontend {

    /**
     * Cached term ancestors to avoid repeated taxonomy lookups.
     *
     * @var array<string, int[]>
     */
    private $term_ancestor_cache = [];

    /**
     * Constructor
     */
    public function __construct() {
        // Runs before themes that render the widget themselves on this hook at priority 10.
        add_filter('widget_display_callback', [$this, 'filter_widget_display'], 5, 3);
        // Conditional tags are only reliable once the main query has run.
        add_action('wp', [$this, 'enable_sidebar_filter']);
        add_filter('rest_prepare_widget', [$this, 'filter_rest_widget']);
    }

    /**
     * Remove hidden widgets from the sidebar lists on frontend page views.
     *
     * Covers themes that read the lists directly, and lets a sidebar with only
     * hidden widgets count as inactive. It must not run where the lists are edited
     * and saved: admin, Customizer. REST requests end before the "wp" action.
     */
    public function enable_sidebar_filter() {
        if (!is_admin() && !is_customize_preview()) {
            add_filter('sidebars_widgets', [$this, 'filter_sidebars_widgets'], 20);
        }
    }

    /**
     * Drop hidden widgets from each registered sidebar.
     */
    public function filter_sidebars_widgets($sidebars) {
        global $wp_registered_widgets;

        if (!is_array($sidebars)) {
            return $sidebars;
        }

        foreach ($sidebars as $sidebar_id => $widget_ids) {
            if ('wp_inactive_widgets' === $sidebar_id || !is_array($widget_ids)) {
                continue;
            }

            $visible = [];
            foreach ($widget_ids as $widget_id) {
                $registered = is_scalar($widget_id) && isset($wp_registered_widgets[$widget_id])
                    ? $wp_registered_widgets[$widget_id]
                    : [];
                $widget = isset($registered['callback']) && is_array($registered['callback']) && isset($registered['callback'][0])
                    ? $registered['callback'][0]
                    : null;

                if ($widget instanceof WP_Widget && isset($registered['params'][0]['number'])) {
                    $number = $registered['params'][0]['number'];
                    $instances = $widget->get_settings();
                    if (isset($instances[$number]) && $this->is_hidden($instances[$number])) {
                        continue;
                    }
                }

                $visible[] = $widget_id;
            }

            $sidebars[$sidebar_id] = $visible;
        }

        return $sidebars;
    }

    /**
     * Remove widget settings from REST responses for users who cannot manage widgets.
     *
     * Core returns them to anonymous requests when a sidebar uses "show_in_rest".
     */
    public function filter_rest_widget($response) {
        if ($response instanceof WP_REST_Response && !current_user_can('edit_theme_options')) {
            $data = $response->get_data();
            if (is_array($data)) {
                unset($data['instance'], $data['rendered_form']);
                $response->set_data($data);
            }
        }

        return $response;
    }

    /**
     * Filter widget display based on visibility rules
     */
    public function filter_widget_display($instance, $widget, $args) {
        return $this->is_hidden($instance) ? false : $instance;
    }

    /**
     * Whether the visibility rules hide a widget instance for the current request.
     */
    private function is_hidden($instance) {
        // No instance or no visibility rules
        if (!is_array($instance) || empty($instance['cybawv_visibility']['rules'])) {
            return false;
        }

        // Global bypass: show everything, but only to users who can manage widgets
        $settings = get_option('cybawv_settings', []);
        if (!empty($settings['global_bypass']) && current_user_can('edit_theme_options')) {
            return false;
        }

        $visibility = $instance['cybawv_visibility'];
        $action = isset($visibility['action']) ? $visibility['action'] : 'show';
        $match_all = !empty($visibility['match_all']);
        $rules = is_array($visibility['rules']) ? $visibility['rules'] : [];
        $supported_rule_types = $this->get_supported_rule_types();

        // Ignore unsupported/legacy rule types before evaluating visibility.
        $rules = array_values(array_filter($rules, function($rule) use ($supported_rule_types) {
            return is_array($rule)
                && !empty($rule['type'])
                && in_array($rule['type'], $supported_rule_types, true);
        }));

        // Keep widget visible when no valid rules remain after filtering.
        if (empty($rules)) {
            return false;
        }

        // Evaluate all rules
        $results = [];
        foreach ($rules as $rule) {
            $results[] = $this->evaluate_rule($rule);
        }

        // One result can settle the outcome: a failed rule for AND, a matching rule for OR.
        if (in_array(!$match_all, $results, true)) {
            $conditions_met = !$match_all;
        } elseif (in_array(null, $results, true)) {
            // The outcome depends on a rule that cannot be checked right now: hide the widget.
            return true;
        } else {
            $conditions_met = $match_all;
        }

        return ($action === 'show') ? !$conditions_met : $conditions_met;
    }

    /**
     * Supported visibility rule types.
     */
    private function get_supported_rule_types() {
        return [
            'page',
            'category',
            'post_type',
            'front_page',
            'blog',
            'archive',
            'search',
            '404',
            'single',
            'logged_in',
            'logged_out',
            'taxonomy',
            'user_role',
        ];
    }

    /**
     * Evaluate a single rule
     *
     * @return bool|null Null if the rule cannot be checked, for example because the
     *                   plugin that registers the role or taxonomy is inactive.
     */
    private function evaluate_rule($rule) {
        $type = isset($rule['type']) ? $rule['type'] : '';
        $value = isset($rule['value']) && is_scalar($rule['value']) ? $rule['value'] : '';
        $taxonomy = isset($rule['taxonomy']) && is_scalar($rule['taxonomy']) ? sanitize_key((string) $rule['taxonomy']) : '';
        $values = isset($rule['values']) && is_array($rule['values']) ? $rule['values'] : [];
        $include_children = !empty($rule['include_children']);
        $include_descendants = !empty($rule['include_descendants']);

        switch ($type) {
            case 'page':
                return $this->evaluate_page_rule($value, $include_children, $include_descendants);

            case 'category':
                return $this->evaluate_category_rule($value, $include_children, $include_descendants);

            case 'post_type':
                return $this->evaluate_post_type_rule($value);

            case 'taxonomy':
                return $this->evaluate_taxonomy_rule($taxonomy, $value, $include_children, $include_descendants);

            case 'front_page':
                return is_front_page();

            case 'blog':
                return is_home();

            case 'archive':
                return is_archive();

            case 'search':
                return is_search();

            case '404':
                return is_404();

            case 'single':
                return is_single();

            case 'logged_in':
                return is_user_logged_in();

            case 'logged_out':
                return !is_user_logged_in();

            case 'user_role':
                return $this->evaluate_user_role_rule($values);

            default:
                return false;
        }
    }

    /**
     * Evaluate page rule with descendant support
     */
    private function evaluate_page_rule($page_id, $include_children, $include_descendants) {
        $page_id = absint($page_id);
        $current_page_id = $this->get_current_page_id();
        if ($page_id <= 0 || $current_page_id <= 0) {
            return false;
        }

        // Exact match
        if ($current_page_id === $page_id) {
            return true;
        }

        // Include all descendants (grandchildren, great-grandchildren, etc.)
        if ($include_descendants) {
            $ancestors = get_post_ancestors($current_page_id);
            $ancestors = array_map('absint', $ancestors);
            return in_array($page_id, $ancestors, true);
        }

        // Include only direct children
        if ($include_children) {
            $current_page = get_post($current_page_id);
            return $current_page && absint($current_page->post_parent) === $page_id;
        }

        return false;
    }

    /**
     * ID of the page being viewed, 0 if the request is not a page.
     *
     * Includes pages that WordPress treats as archives: the posts page and the
     * WooCommerce shop page.
     */
    private function get_current_page_id() {
        if (is_page() || (is_home() && !is_front_page())) {
            return absint(get_queried_object_id());
        }

        if (function_exists('is_shop') && function_exists('wc_get_page_id') && is_shop()) {
            return max(0, (int) wc_get_page_id('shop'));
        }

        return 0;
    }

    /**
     * Evaluate category rule with descendant support
     */
    private function evaluate_category_rule($cat_id, $include_children, $include_descendants) {
        $cat_id = absint($cat_id);
        if ($cat_id <= 0) {
            return false;
        }

        // Check if viewing category archive
        if (is_category()) {
            $current_cat = get_queried_object();

            // Security: Ensure valid term object to prevent property access on non-objects
            if (!($current_cat instanceof WP_Term)) {
                return false;
            }

            // Exact match
            if ($current_cat->term_id === $cat_id) {
                return true;
            }

            // Include descendants
            if ($include_descendants) {
                $ancestors = get_ancestors($current_cat->term_id, 'category');
                $ancestors = array_map('absint', $ancestors);
                return in_array($cat_id, $ancestors, true);
            }

            // Include children
            if ($include_children) {
                return absint($current_cat->parent) === $cat_id;
            }
        }

        // Check if viewing single post in category
        if (is_single()) {
            $post_id = get_queried_object_id();
            if (!$post_id) {
                return false;
            }

            $post_categories = wp_get_post_categories($post_id);
            if (is_wp_error($post_categories) || !is_array($post_categories) || empty($post_categories)) {
                return false;
            }

            $post_categories = array_map('absint', $post_categories);
            if (in_array($cat_id, $post_categories, true)) {
                return true;
            }

            // Check descendants
            if ($include_children || $include_descendants) {
                foreach ($post_categories as $post_cat_id) {
                    $ancestors = get_ancestors($post_cat_id, 'category');
                    $ancestors = array_map('absint', $ancestors);

                    if ($include_descendants && in_array($cat_id, $ancestors, true)) {
                        return true;
                    }

                    if ($include_children) {
                        $cat = get_category($post_cat_id);
                        // Security: Check for WP_Error and ensure object validity
                        if ($cat && !is_wp_error($cat) && absint($cat->parent) === $cat_id) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Evaluate post type rule
     */
    private function evaluate_post_type_rule($post_type) {
        if (!is_string($post_type) || $post_type === '' || !post_type_exists($post_type)) {
            return false;
        }

        if (is_singular($post_type)) {
            return true;
        }

        if (is_post_type_archive($post_type)) {
            return true;
        }

        return false;
    }

    /**
     * Evaluate custom taxonomy rule with descendant support.
     */
    private function evaluate_taxonomy_rule($taxonomy, $term_id, $include_children, $include_descendants) {
        if (!is_string($taxonomy) || $taxonomy === '') {
            return false;
        }

        if (!taxonomy_exists($taxonomy)) {
            // Its archives are gone, but a single post may still belong to the term.
            return is_singular() ? null : false;
        }

        $term_id = absint($term_id);
        if ($term_id <= 0) {
            return false;
        }

        if (is_tax($taxonomy)) {
            $current_term = get_queried_object();
            if (!($current_term instanceof WP_Term) || $current_term->taxonomy !== $taxonomy) {
                return false;
            }

            if ((int) $current_term->term_id === $term_id) {
                return true;
            }

            if ($include_descendants) {
                $ancestors = $this->get_term_ancestors($current_term->term_id, $taxonomy);
                if (in_array($term_id, $ancestors, true)) {
                    return true;
                }
            }

            if ($include_children && (int) $current_term->parent === $term_id) {
                return true;
            }
        }

        if (is_singular()) {
            $post_id = get_queried_object_id();
            if (!$post_id) {
                return false;
            }

            $post_terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
            if (is_wp_error($post_terms) || !is_array($post_terms) || empty($post_terms)) {
                return false;
            }

            $post_terms = array_map('intval', $post_terms);
            if (in_array($term_id, $post_terms, true)) {
                return true;
            }

            if ($include_children || $include_descendants) {
                foreach ($post_terms as $post_term_id) {
                    if ($include_descendants) {
                        $ancestors = $this->get_term_ancestors($post_term_id, $taxonomy);
                        if (in_array($term_id, $ancestors, true)) {
                            return true;
                        }
                    }

                    if ($include_children) {
                        $post_term = get_term($post_term_id, $taxonomy);
                        if ($post_term instanceof WP_Term && !is_wp_error($post_term) && (int) $post_term->parent === $term_id) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Evaluate user role rule (any selected role).
     */
    private function evaluate_user_role_rule($selected_roles) {
        if (!is_user_logged_in() || !is_array($selected_roles) || empty($selected_roles)) {
            return false;
        }

        $user = wp_get_current_user();
        if (!($user instanceof WP_User) || empty($user->ID) || !is_array($user->roles)) {
            return false;
        }

        $user_roles = array_map('sanitize_key', $user->roles);
        // Assigned roles stay in "caps" even while no plugin registers them.
        $assigned = array_map('sanitize_key', array_keys(array_filter((array) $user->caps)));
        $known_roles = array_map('sanitize_key', array_keys(wp_roles()->roles));
        $has_unregistered_role = false;
        foreach ($selected_roles as $selected_role) {
            if (!is_scalar($selected_role)) {
                continue;
            }

            $selected_role = sanitize_key((string) $selected_role);
            if ($selected_role === '') {
                continue;
            }
            if (in_array($selected_role, $user_roles, true)) {
                return true;
            }
            if (!in_array($selected_role, $known_roles, true) && in_array($selected_role, $assigned, true)) {
                $has_unregistered_role = true;
            }
        }

        // The user was given this role, but it is not active: neither grant nor deny it.
        return $has_unregistered_role ? null : false;
    }

    /**
     * Get cached term ancestors as integers.
     *
     * @return int[]
     */
    private function get_term_ancestors($term_id, $taxonomy) {
        $term_id = absint($term_id);
        $taxonomy = sanitize_key((string) $taxonomy);

        if ($term_id <= 0 || $taxonomy === '') {
            return [];
        }

        $cache_key = $taxonomy . ':' . $term_id;
        if (isset($this->term_ancestor_cache[$cache_key])) {
            return $this->term_ancestor_cache[$cache_key];
        }

        $ancestors = get_ancestors($term_id, $taxonomy, 'taxonomy');
        $ancestors = is_array($ancestors) ? array_map('intval', $ancestors) : [];

        $this->term_ancestor_cache[$cache_key] = $ancestors;
        return $ancestors;
    }
}
