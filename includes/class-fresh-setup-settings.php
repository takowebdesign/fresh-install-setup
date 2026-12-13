<?php
/**
 * Step 3: common settings for a new site, such as turning off comments and avatars.
 *
 * Every item changes normal WordPress settings, so the result stays after this plugin is
 * deactivated or deleted, and each item can be changed back under Settings.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site settings.
 */
class Fresh_Setup_Settings {

	/**
	 * Available settings.
	 *
	 * @return array<string, array{label: string, help: string, checked: bool, done: bool}>
	 */
	public static function items() {
		$items = array(
			'comments_new'      => array(
				'label'   => __( 'Turn off comments, pingbacks and trackbacks on new posts and pages', 'fresh-install-setup' ),
				'help'    => __( 'Settings > Discussion.', 'fresh-install-setup' ),
				'checked' => true,
				'done'    => 'closed' === get_option( 'default_comment_status' ) && 'closed' === get_option( 'default_ping_status' ) && ! get_option( 'default_pingback_flag' ),
			),
			'comments_existing' => array(
				'label'   => __( 'Close comments on existing posts and pages', 'fresh-install-setup' ),
				'help'    => __( 'Every post, page and media item.', 'fresh-install-setup' ),
				'checked' => true,
				'done'    => 0 === self::open_count(),
			),
			'avatars'           => array(
				'label'   => __( 'Turn off avatars (Gravatar)', 'fresh-install-setup' ),
				'help'    => __( 'Settings > Discussion. Also stops requests to gravatar.com in the admin.', 'fresh-install-setup' ),
				'checked' => true,
				'done'    => ! get_option( 'show_avatars' ),
			),
			'permalinks'        => array(
				'label'   => __( 'Use post name permalinks (/sample-post/)', 'fresh-install-setup' ),
				'help'    => __( 'Settings > Permalinks.', 'fresh-install-setup' ),
				'checked' => true,
				'done'    => '/%postname%/' === get_option( 'permalink_structure' ),
			),
			'tagline'           => array(
				'label'   => __( 'Clear the default tagline', 'fresh-install-setup' ),
				/* translators: %s: current tagline. */
				'help'    => '' === get_option( 'blogdescription' ) ? __( 'Settings > General.', 'fresh-install-setup' ) : sprintf( __( 'Now: "%s".', 'fresh-install-setup' ), get_option( 'blogdescription' ) ),
				'checked' => true,
				'done'    => '' === get_option( 'blogdescription' ),
			),
			'search_engines'    => array(
				'label'   => __( 'Ask search engines not to index the site while you build it', 'fresh-install-setup' ),
				'help'    => __( 'Settings > Reading. Remember to turn this off at launch.', 'fresh-install-setup' ),
				'checked' => false,
				'done'    => '0' === (string) get_option( 'blog_public' ),
			),
		);

		/**
		 * Filters the site settings offered in step 3. Add an item here and apply it with
		 * the fresh_setup_apply_setting filter.
		 *
		 * @param array $items Settings keyed by ID.
		 */
		return apply_filters( 'fresh_setup_settings', $items );
	}

	/**
	 * Applies the selected settings.
	 *
	 * @param string[] $selected Item IDs.
	 * @return array[] Log entries.
	 */
	public static function apply( array $selected ) {
		$items = self::items();
		$log   = array();

		foreach ( $selected as $id ) {
			if ( ! isset( $items[ $id ] ) ) {
				continue;
			}
			if ( self::apply_one( $id ) ) {
				/* translators: %s: setting name. */
				$log[] = Fresh_Setup_Installer::entry( 'success', sprintf( __( 'Done: %s.', 'fresh-install-setup' ), $items[ $id ]['label'] ) );
			} else {
				/* translators: %s: setting name. */
				$log[] = Fresh_Setup_Installer::entry( 'error', sprintf( __( 'Could not apply: %s.', 'fresh-install-setup' ), $items[ $id ]['label'] ) );
			}
		}

		if ( empty( $log ) ) {
			$log[] = Fresh_Setup_Installer::entry( 'info', __( 'Nothing was selected.', 'fresh-install-setup' ) );
		}
		return $log;
	}

	/**
	 * Applies one setting.
	 *
	 * @param string $id Item ID.
	 * @return bool
	 */
	private static function apply_one( $id ) {
		switch ( $id ) {
			case 'comments_new':
				update_option( 'default_comment_status', 'closed' );
				update_option( 'default_ping_status', 'closed' );
				update_option( 'default_pingback_flag', '' );
				return true;

			case 'comments_existing':
				return self::close_existing();

			case 'avatars':
				update_option( 'show_avatars', '' );
				return true;

			case 'permalinks':
				global $wp_rewrite;
				$wp_rewrite->set_permalink_structure( '/%postname%/' );
				flush_rewrite_rules();
				return true;

			case 'tagline':
				update_option( 'blogdescription', '' );
				return true;

			case 'search_engines':
				update_option( 'blog_public', '0' );
				return true;
		}

		/**
		 * Applies a setting added with the fresh_setup_settings filter.
		 *
		 * @param bool   $applied Whether it was applied.
		 * @param string $id      Item ID.
		 */
		return (bool) apply_filters( 'fresh_setup_apply_setting', false, $id );
	}

	/**
	 * Number of posts of any type that still accept comments or pings.
	 *
	 * @return int
	 */
	private static function open_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A single count on the admin screen.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE comment_status <> 'closed' OR ping_status <> 'closed'" );
	}

	/**
	 * Closes comments and pings on all existing posts in one query, then clears the post cache.
	 *
	 * @return bool
	 */
	private static function close_existing() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One bulk update instead of saving every post; caches are cleared below.
		$result = $wpdb->query( "UPDATE {$wpdb->posts} SET comment_status = 'closed', ping_status = 'closed' WHERE comment_status <> 'closed' OR ping_status <> 'closed'" );

		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'posts' );
		} else {
			wp_cache_flush();
		}

		return false !== $result;
	}
}
