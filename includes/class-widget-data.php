<?php
/**
 * Stored widget data: legacy migration and uninstall cleanup
 *
 * @package CybokronAdvancedWidgetVisibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Widget Data Class
 *
 * @since 1.9.2
 */
class Cybawv_Widget_Data {

    /**
     * Option that marks the one-time migration as finished.
     */
    const VERSION_OPTION = 'cybawv_data_version';

    /**
     * Copy rules and settings stored by 1.7.0 and older to the keys used since 1.8.0.
     *
     * Runs once per site. The old keys are left in place, and a widget that was
     * already saved with the new key is never touched.
     */
    public static function maybe_migrate() {
        if (get_option(self::VERSION_OPTION)) {
            return;
        }

        foreach (self::get_widget_option_names() as $option_name) {
            $instances = get_option($option_name);
            if (!is_array($instances)) {
                continue;
            }

            $changed = false;
            foreach ($instances as $number => $instance) {
                if (is_array($instance)
                    && isset($instance['wvd_visibility'])
                    && !array_key_exists('cybawv_visibility', $instance)
                ) {
                    $instances[$number]['cybawv_visibility'] = $instance['wvd_visibility'];
                    $changed = true;
                }
            }

            if ($changed) {
                update_option($option_name, $instances);
            }
        }

        $old_settings = get_option('wvd_settings');
        if (is_array($old_settings) && false === get_option('cybawv_settings')) {
            update_option('cybawv_settings', $old_settings);
        }

        update_option(self::VERSION_OPTION, '1');
    }

    /**
     * Remove plugin data from the current site.
     *
     * Visibility rules are removed only when the site opted in on the settings page.
     */
    public static function uninstall_site() {
        $settings = get_option('cybawv_settings', []);

        if (is_array($settings) && !empty($settings['delete_data_on_uninstall'])) {
            foreach (self::get_widget_option_names() as $option_name) {
                $instances = get_option($option_name);
                if (!is_array($instances)) {
                    continue;
                }

                $changed = false;
                foreach ($instances as $number => $instance) {
                    if (is_array($instance)
                        && (array_key_exists('cybawv_visibility', $instance) || array_key_exists('wvd_visibility', $instance))
                    ) {
                        unset($instances[$number]['cybawv_visibility'], $instances[$number]['wvd_visibility']);
                        $changed = true;
                    }
                }

                if ($changed) {
                    update_option($option_name, $instances);
                }
            }
        }

        // Plugin settings are always removed on uninstall.
        delete_option('cybawv_settings');
        delete_option('wvd_settings');
        delete_option(self::VERSION_OPTION);
    }

    /**
     * Names of the options that hold widget instances, including widgets in no sidebar.
     *
     * @return string[]
     */
    private static function get_widget_option_names() {
        $names = [];

        foreach (array_keys(wp_load_alloptions()) as $option_name) {
            if (0 === strpos((string) $option_name, 'widget_')) {
                $names[$option_name] = true;
            }
        }

        // Covers widget options that are not autoloaded.
        $sidebars = get_option('sidebars_widgets', []);
        foreach (is_array($sidebars) ? $sidebars : [] as $widget_ids) {
            foreach (is_array($widget_ids) ? $widget_ids : [] as $widget_id) {
                // Widget ID format: id_base-number.
                if (is_string($widget_id) && preg_match('/^(.+)-\d+$/', $widget_id, $matches)) {
                    $names['widget_' . $matches[1]] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }
}
