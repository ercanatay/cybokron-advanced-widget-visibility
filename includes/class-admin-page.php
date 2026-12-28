<?php
/**
 * Admin settings page for Cybokron Advanced Widget Visibility
 *
 * @package CybokronAdvancedWidgetVisibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Page Class
 *
 * @since 1.7.0
 */
class Cybawv_Admin_Page {

    /**
     * Option name for plugin settings.
     *
     * @var string
     */
    private $option_name = 'cybawv_settings';

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Add top-level admin menu page with dashicon.
     */
    public function add_menu_page() {
        add_menu_page(
            __('Widget Visibility', 'cybokron-advanced-widget-visibility'),
            __('Widget Visibility', 'cybokron-advanced-widget-visibility'),
            'manage_options',
            'cybawv-settings',
            [$this, 'render_page'],
            'dashicons-visibility',
            59
        );
    }

    /**
     * Enqueue the stylesheet on the settings page.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_assets($hook) {
        if ('toplevel_page_cybawv-settings' !== $hook) {
            return;
        }

        wp_enqueue_style(
            'cybawv-admin-css',
            CYBAWV_PLUGIN_URL . 'assets/css/admin.css',
            ['dashicons'],
            CYBAWV_VERSION
        );
    }

    /**
     * Register settings using the Settings API.
     */
    public function register_settings() {
        register_setting(
            'cybawv_settings_group',
            $this->option_name,
            ['sanitize_callback' => [$this, 'sanitize_settings']]
        );
    }

    /**
     * Sanitize settings before saving.
     *
     * @param mixed $input Raw input from the form.
     * @return array Sanitized settings.
     */
    public function sanitize_settings($input) {
        if (!is_array($input)) {
            $input = [];
        }

        $sanitized = [];

        $sanitized['global_bypass'] = !empty($input['global_bypass']);

        $max_rules = isset($input['max_rules']) ? absint($input['max_rules']) : 50;
        $sanitized['max_rules'] = max(1, min(200, $max_rules));

        $sanitized['delete_data_on_uninstall'] = !empty($input['delete_data_on_uninstall']);

        return $sanitized;
    }

    /**
     * Render the global bypass row.
     */
    private function render_global_bypass_row($settings) {
        ?>
        <div class="awv-row awv-bypass">
            <h3 id="cybawv-bypass-title"><?php esc_html_e('Global Bypass', 'cybokron-advanced-widget-visibility'); ?></h3>
            <div role="group" aria-labelledby="cybawv-bypass-title">
                <label class="awv-check">
                    <input type="checkbox"
                           name="<?php echo esc_attr($this->option_name); ?>[global_bypass]"
                           value="1"
                           aria-describedby="cybawv-bypass-description"
                           <?php checked(!empty($settings['global_bypass'])); ?>>
                    <span><?php esc_html_e('Temporarily disable all visibility rules for administrators', 'cybokron-advanced-widget-visibility'); ?></span>
                </label>
                <p class="description" id="cybawv-bypass-description">
                    <span class="awv-i dashicons dashicons-warning" aria-hidden="true"></span>
                    <span><?php esc_html_e('Users who can manage widgets see every widget. Visitors are not affected. Useful for debugging.', 'cybokron-advanced-widget-visibility'); ?></span>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the max rules row.
     */
    private function render_max_rules_row($settings) {
        $max_rules = isset($settings['max_rules']) ? absint($settings['max_rules']) : 50;
        $max_rules = max(1, min(200, $max_rules));
        ?>
        <div class="awv-row">
            <h3><label for="cybawv-max-rules"><?php esc_html_e('Maximum Rules Per Widget', 'cybokron-advanced-widget-visibility'); ?></label></h3>
            <div>
                <p class="awv-num">
                    <input type="number"
                           id="cybawv-max-rules"
                           name="<?php echo esc_attr($this->option_name); ?>[max_rules]"
                           value="<?php echo esc_attr($max_rules); ?>"
                           min="1"
                           max="200"
                           step="1"
                           class="small-text"
                           aria-describedby="cybawv-max-rules-description">
                    <span>1–200</span>
                </p>
                <p class="description" id="cybawv-max-rules-description">
                    <?php esc_html_e('Maximum number of visibility rules allowed per widget.', 'cybokron-advanced-widget-visibility'); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the delete data on uninstall row.
     */
    private function render_delete_data_row($settings) {
        ?>
        <div class="awv-row">
            <h3 id="cybawv-uninstall-title"><?php esc_html_e('Uninstall', 'cybokron-advanced-widget-visibility'); ?></h3>
            <div role="group" aria-labelledby="cybawv-uninstall-title">
                <label class="awv-check">
                    <input type="checkbox"
                           name="<?php echo esc_attr($this->option_name); ?>[delete_data_on_uninstall]"
                           value="1"
                           aria-describedby="cybawv-uninstall-description"
                           <?php checked(!empty($settings['delete_data_on_uninstall'])); ?>>
                    <span><?php esc_html_e('Delete visibility data when plugin is uninstalled', 'cybokron-advanced-widget-visibility'); ?></span>
                </label>
                <p class="description is-warn" id="cybawv-uninstall-description">
                    <span class="awv-i dashicons dashicons-warning" aria-hidden="true"></span>
                    <strong><?php esc_html_e('Warning: This action cannot be undone.', 'cybokron-advanced-widget-visibility'); ?></strong>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the settings page.
     */
    public function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = get_option($this->option_name, []);
        ?>
        <div class="wrap awv-app awv-wrap">
            <div class="awv-head">
                <img src="<?php echo esc_url(CYBAWV_PLUGIN_URL . 'assets/images/icon-128x128.png'); ?>"
                     alt=""
                     width="48"
                     height="48">
                <div>
                    <h1><?php echo esc_html('Cybokron Advanced Widget Visibility'); ?></h1>
                    <p><?php
                        /* translators: %s: version number */
                        printf(esc_html__('Version %s', 'cybokron-advanced-widget-visibility'), esc_html(CYBAWV_VERSION));
                    ?></p>
                </div>
            </div>
            <hr class="wp-header-end">
            <?php
            // WordPress prints "Settings saved." only on pages under the Settings menu.
            settings_errors();
            ?>

            <div class="awv-cols">
                <form method="post" action="options.php">
                    <?php settings_fields('cybawv_settings_group'); ?>
                    <section class="awv-sheet">
                        <h2><?php esc_html_e('Settings', 'cybokron-advanced-widget-visibility'); ?></h2>
                        <?php
                        $this->render_global_bypass_row($settings);
                        $this->render_max_rules_row($settings);
                        ?>
                    </section>
                    <section class="awv-sheet awv-danger">
                        <?php $this->render_delete_data_row($settings); ?>
                    </section>
                    <?php submit_button(); ?>
                </form>

                <aside class="awv-links" aria-labelledby="cybawv-links-title">
                    <h2 id="cybawv-links-title"><?php esc_html_e('Quick Links', 'cybokron-advanced-widget-visibility'); ?></h2>
                    <ul>
                        <li>
                            <a href="<?php echo esc_url(admin_url('widgets.php')); ?>">
                                <span><?php esc_html_e('Manage Widgets', 'cybokron-advanced-widget-visibility'); ?></span>
                                <span class="awv-arr" aria-hidden="true"></span>
                            </a>
                        </li>
                        <li>
                            <a href="https://github.com/ercanatay/cybokron-advanced-widget-visibility/issues" target="_blank" rel="noopener noreferrer">
                                <span><?php esc_html_e('Support', 'cybokron-advanced-widget-visibility'); ?>
                                    <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress core text. ?></span></span>
                                <span class="awv-i dashicons dashicons-external" aria-hidden="true"></span>
                            </a>
                        </li>
                    </ul>
                </aside>
            </div>
        </div>
        <?php
    }
}
