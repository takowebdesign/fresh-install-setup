<?php
/**
 * Removes the plugin's stored data when it is deleted.
 *
 * The plugin keeps no settings; it only caches the latest release info and short-lived result logs.
 *
 * @package FreshInstallSetup
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_site_transient( 'fresh_setup_latest_release' );
delete_option( 'fresh_setup_default_list' );

foreach ( get_users( array( 'fields' => 'ID' ) ) as $fresh_setup_user_id ) {
	delete_transient( 'fresh_setup_log_' . $fresh_setup_user_id );
	delete_transient( 'fresh_setup_update_check_' . $fresh_setup_user_id );
}
