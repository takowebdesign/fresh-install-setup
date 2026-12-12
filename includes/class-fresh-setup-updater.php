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
		);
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
