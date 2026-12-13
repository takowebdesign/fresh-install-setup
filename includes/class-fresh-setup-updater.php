<?php
/**
 * Updates from GitHub releases, through the core Update URI mechanism (WordPress 5.8+).
 *
 * WordPress asks this class about updates because the plugin header has
 * "Update URI: https://github.com/takowebdesign/fresh-install-setup". A release counts when
 * its tag is a version number (for example v0.2.0). An attached fresh-install-setup.zip is used if
 * present; otherwise GitHub's source zip is used and its folder is renamed on install.
 * Updates then show on Dashboard > Updates like any other plugin.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Update checker.
 */
class Fresh_Setup_Updater {

	const REPO      = 'takowebdesign/fresh-install-setup';
	const ASSET     = 'fresh-install-setup.zip';
	const TRANSIENT = 'fresh_setup_latest_release';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder_name' ), 10, 4 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_fresh_setup_check_updates', array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_notices', array( __CLASS__, 'check_notice' ) );
	}

	/**
	 * Adds "Check for updates" to the plugin's row on the Plugins screen.
	 *
	 * @param string[] $meta Row links.
	 * @param string   $file Plugin file.
	 * @return string[]
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( FRESH_SETUP_FILE ) !== $file || ! current_user_can( 'update_plugins' ) ) {
			return $meta;
		}

		$url    = wp_nonce_url( admin_url( 'admin-post.php?action=fresh_setup_check_updates' ), 'fresh_setup_check_updates' );
		$meta[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'fresh-install-setup' ) . '</a>';
		return $meta;
	}

	/**
	 * Asks GitHub for the latest release right away, then returns to the Plugins screen.
	 */
	public static function handle_check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to update plugins.', 'fresh-install-setup' ), 403 );
		}
		check_admin_referer( 'fresh_setup_check_updates' );

		delete_site_transient( self::TRANSIENT );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$release = self::latest_release();
		if ( empty( $release ) ) {
			$result = array(
				'type'    => 'error',
				'message' => __( 'Fresh Install Setup: could not reach GitHub to check for updates. Try again later.', 'fresh-install-setup' ),
			);
		} elseif ( version_compare( $release['version'], FRESH_SETUP_VERSION, '>' ) ) {
			$result = array(
				'type'    => 'warning',
				/* translators: 1: new version, 2: installed version. */
				'message' => sprintf( __( 'Fresh Install Setup: version %1$s is available (you have %2$s). Click "update now" in its row.', 'fresh-install-setup' ), $release['version'], FRESH_SETUP_VERSION ),
			);
		} else {
			$result = array(
				'type'    => 'success',
				/* translators: %s: installed version. */
				'message' => sprintf( __( 'Fresh Install Setup is up to date (version %s).', 'fresh-install-setup' ), FRESH_SETUP_VERSION ),
			);
		}

		set_transient( 'fresh_setup_update_check_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Shows the result of "Check for updates" once.
	 */
	public static function check_notice() {
		$key    = 'fresh_setup_update_check_' . get_current_user_id();
		$result = get_transient( $key );
		if ( ! is_array( $result ) || empty( $result['message'] ) ) {
			return;
		}
		delete_transient( $key );

		$type = in_array( $result['type'], array( 'success', 'warning', 'error' ), true ) ? $result['type'] : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $result['message'] ) . '</p></div>';
	}

	/**
	 * GitHub's source zip unpacks to "owner-repo-<commit>/". Rename it to the plugin's folder
	 * so that an update replaces the installed copy instead of adding a second one.
	 *
	 * @param string|WP_Error $source        Unpacked folder.
	 * @param string          $remote_source Parent folder.
	 * @param WP_Upgrader     $upgrader      Upgrader.
	 * @param array           $hook_extra    Extra data; holds 'plugin' on plugin updates.
	 * @return string|WP_Error
	 */
	public static function fix_folder_name( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		$basename = plugin_basename( FRESH_SETUP_FILE );
		if ( is_wp_error( $source ) || empty( $hook_extra['plugin'] ) || $basename !== $hook_extra['plugin'] || ! $wp_filesystem ) {
			return $source;
		}

		$wanted = trailingslashit( $remote_source ) . dirname( $basename ) . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) ) {
			return $source;
		}

		if ( ! $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $wanted ), true ) ) {
			return new WP_Error( 'fresh_setup_rename_failed', __( 'Could not rename the downloaded plugin folder.', 'fresh-install-setup' ) );
		}

		return $wanted;
	}

	/**
	 * Answers the core update check for this plugin.
	 *
	 * @param array|false $update      Update data from other filters.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin file.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( FRESH_SETUP_FILE ) !== $plugin_file ) {
			return $update;
		}

		$release = self::latest_release();
		if ( empty( $release ) ) {
			return $update;
		}

		return array(
			'id'      => 'https://github.com/' . self::REPO,
			'slug'    => dirname( $plugin_file ),
			'version' => $release['version'],
			'url'     => $release['url'],
			'package' => $release['package'],
			'icons'   => self::icons(),
		);
	}

	/**
	 * Plugin icons shown on the Updates and Plugins screens.
	 *
	 * @return array
	 */
	public static function icons() {
		$icons = array(
			'1x' => plugins_url( 'assets/images/icon-128x128.png', FRESH_SETUP_FILE ),
			'2x' => plugins_url( 'assets/images/icon-256x256.png', FRESH_SETUP_FILE ),
		);

		/**
		 * Filters the plugin icons used in update data.
		 *
		 * @param array $icons Icon URLs keyed by 1x and 2x.
		 */
		return (array) apply_filters( 'fresh_setup_icons', $icons );
	}

	/**
	 * Latest release, cached for 12 hours (1 hour after an error).
	 *
	 * @return array
	 */
	private static function latest_release() {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$release  = array();
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);

		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$data    = json_decode( wp_remote_retrieve_body( $response ), true );
			$version = is_array( $data ) && isset( $data['tag_name'] ) ? ltrim( (string) $data['tag_name'], 'vV' ) : '';

			if ( preg_match( '/^\d+\.\d+(\.\d+)?$/', $version ) ) {
				// Prefer an attached fresh-install-setup.zip; otherwise use GitHub's source zip.
				$package = isset( $data['zipball_url'] ) ? (string) $data['zipball_url'] : '';
				foreach ( isset( $data['assets'] ) ? (array) $data['assets'] : array() as $asset ) {
					if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === $asset['name'] ) {
						$package = (string) $asset['browser_download_url'];
						break;
					}
				}
				if ( '' !== $package ) {
					$release = array(
						'version' => $version,
						'url'     => isset( $data['html_url'] ) ? esc_url_raw( (string) $data['html_url'] ) : '',
						'package' => esc_url_raw( $package ),
					);
				}
			}
		}

		set_site_transient( self::TRANSIENT, $release, empty( $release ) ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $release;
	}
}
