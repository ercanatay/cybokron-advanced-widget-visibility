<?php
/**
 * Uninstall script for Cybokron Advanced Widget Visibility
 *
 * @package CybokronAdvancedWidgetVisibility
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-widget-data.php';

if ( is_multisite() ) {
	$cybawv_offset = 0;
	do {
		$cybawv_site_ids = get_sites(
			[
				'fields'  => 'ids',
				'number'  => 100,
				'offset'  => $cybawv_offset,
				'orderby' => 'id',
			]
		);
		foreach ( $cybawv_site_ids as $cybawv_site_id ) {
			// Each site follows its own "delete data" setting.
			switch_to_blog( $cybawv_site_id );
			Cybawv_Widget_Data::uninstall_site();
			restore_current_blog();
		}
		$cybawv_offset += 100;
	} while ( count( $cybawv_site_ids ) === 100 );
} else {
	Cybawv_Widget_Data::uninstall_site();
}
