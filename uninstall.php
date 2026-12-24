<?php
/**
 * Removes Role Right-Sizer's settings, report, change log, capability history,
 * background jobs and every user's recorded usage, on every site.
 *
 * Roles and capabilities stay as they are: changes you applied are not undone.
 *
 * @package RoleRightSizer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// WP-CLI can uninstall while the plugin is still loaded: nothing may write after this.
defined( 'ROLE_RIGHT_SIZER_UNINSTALLED' ) || define( 'ROLE_RIGHT_SIZER_UNINSTALLED', true );

/**
 * Removes Role Right-Sizer data from the current site.
 */
function role_right_sizer_uninstall_site(): void {
	global $wpdb;

	foreach ( array( 'role_right_sizer_settings', 'role_right_sizer_tracking_started', 'role_right_sizer_report', 'role_right_sizer_changes', 'role_right_sizer_capability_history', 'role_right_sizer_trials', 'role_right_sizer_reviews', 'role_right_sizer_alerts' ) as $role_right_sizer_option ) {
		delete_option( $role_right_sizer_option );
	}

	// Short-lived markers and results of "Why can't they?" checks.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of transients with this plugin's own prefix.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_role_right_sizer_probe_' ) . '%', $wpdb->esc_like( '_transient_timeout_role_right_sizer_probe_' ) . '%' ) );

	// The entries of each access review are stored in options of their own.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of options with this plugin's own prefix.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'role_right_sizer_review_' ) . '%' ) );

	wp_clear_scheduled_hook( 'role_right_sizer_build' );
	wp_clear_scheduled_hook( 'role_right_sizer_daily' );
	wp_clear_scheduled_hook( 'role_right_sizer_trial_check' );

	// Usage is kept per site, under this site's table prefix.
	$role_right_sizer_prefix = $wpdb->get_blog_prefix();
	foreach ( array( 'role_right_sizer_usage', 'role_right_sizer_elevated_usage', 'role_right_sizer_abilities', 'role_right_sizer_last_active', 'role_right_sizer_trial' ) as $role_right_sizer_key ) {
		delete_metadata( 'user', 0, $role_right_sizer_prefix . $role_right_sizer_key, '', true );
	}
}

if ( is_multisite() ) {
	$role_right_sizer_offset = 0;
	do {
		$role_right_sizer_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $role_right_sizer_offset,
			)
		);

		foreach ( $role_right_sizer_sites as $role_right_sizer_site ) {
			switch_to_blog( $role_right_sizer_site );
			role_right_sizer_uninstall_site();
			restore_current_blog();
		}

		$role_right_sizer_offset += 100;
	} while ( $role_right_sizer_sites );

	// A deleted site is no longer in the list, but the usage kept under its prefix is still in the user meta.
	global $wpdb;
	$role_right_sizer_pattern = '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '\d+_role_right_sizer_(usage|elevated_usage|abilities|last_active|trial)$/';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own keys.
	$role_right_sizer_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '%' . $wpdb->esc_like( '_role_right_sizer_' ) . '%' ) );
	foreach ( preg_grep( $role_right_sizer_pattern, (array) $role_right_sizer_keys ) as $role_right_sizer_key ) {
		delete_metadata( 'user', 0, $role_right_sizer_key, '', true );
	}
} else {
	role_right_sizer_uninstall_site();
}

// The last login is one key for the whole network.
delete_metadata( 'user', 0, 'role_right_sizer_last_login', '', true );
