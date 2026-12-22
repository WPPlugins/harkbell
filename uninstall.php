<?php
/**
 * Removes everything the plugin stored when it is deleted: on a network, from
 * every site.
 *
 * The main plugin file is not loaded during uninstall, so the option and
 * transient names are written out here rather than read from its constants.
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	// WordPress runs this file once, as the main site, however many sites
	// saved a key. Each site keeps the option and the transient in its own
	// options table, so deleting them here alone left every other site's key
	// and business name behind after a network admin deleted the plugin. The
	// plugin has no network-wide option: there is nothing to delete above the
	// sites. Every site is visited, not only those that saved a key, because
	// telling them apart would cost the same switch per site.
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $harkbell_site_id ) {
		switch_to_blog( (int) $harkbell_site_id );
		delete_option( 'harkbell_settings' );
		delete_transient( 'harkbell_connection_check' );
		restore_current_blog();
	}
} else {
	delete_option( 'harkbell_settings' );
	delete_transient( 'harkbell_connection_check' );
}
