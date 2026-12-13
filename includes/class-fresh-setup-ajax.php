<?php
/**
 * AJAX endpoints for step 1: search WordPress.org, install one item, upload one zip, save the list.
 *
 * Each install runs in its own request, so any number of items can be installed without
 * hitting the server's time limit.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX handlers.
 */
class Fresh_Setup_Ajax {

	const NONCE = 'fresh_setup_ajax';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_fresh_setup_search', array( __CLASS__, 'search' ) );
		add_action( 'wp_ajax_fresh_setup_install_one', array( __CLASS__, 'install_one' ) );
		add_action( 'wp_ajax_fresh_setup_upload_one', array( __CLASS__, 'upload_one' ) );
		add_action( 'wp_ajax_fresh_setup_save_list', array( __CLASS__, 'save_list' ) );
	}

	/**
	 * Searches the WordPress.org plugin or theme directory.
	 */
	public static function search() {
		$type = self::request_type();
		self::guard( 'theme' === $type ? 'install_themes' : 'install_plugins' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		if ( '' === $term ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		Fresh_Setup_Installer::load_dependencies();
		$args = array(
			'search'   => $term,
			'per_page' => 12,
			'fields'   => array(
				'short_description' => true,
				'description'       => false,
				'sections'          => false,
				'active_installs'   => true,
				'icons'             => false,
				'banners'           => false,
				'screenshots'       => false,
				'tags'              => false,
				'versions'          => false,
				'ratings'           => false,
				'compatibility'     => false,
				'contributors'      => false,
			),
		);
		$api  = 'theme' === $type ? themes_api( 'query_themes', $args ) : plugins_api( 'query_plugins', $args );

		if ( is_wp_error( $api ) ) {
			wp_send_json_error( array( 'message' => wp_strip_all_tags( $api->get_error_message() ) ) );
		}

		$items   = 'theme' === $type ? ( isset( $api->themes ) ? $api->themes : array() ) : ( isset( $api->plugins ) ? $api->plugins : array() );
		$results = array();
		foreach ( (array) $items as $item ) {
			$item = (array) $item;
			if ( empty( $item['slug'] ) ) {
				continue;
			}
			$slug      = sanitize_key( $item['slug'] );
			$results[] = array(
				'slug'     => $slug,
				'name'     => self::plain( isset( $item['name'] ) ? $item['name'] : $slug ),
				'desc'     => self::plain( isset( $item['short_description'] ) ? $item['short_description'] : '' ),
				'installs' => isset( $item['active_installs'] ) ? (int) $item['active_installs'] : 0,
				'status'   => self::status_label( Fresh_Setup_Packages::wporg_package( $type, $slug ) ),
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Installs one theme or plugin from WordPress.org.
	 */
	public static function install_one() {
		$type = self::request_type();
		self::guard( 'theme' === $type ? 'install_themes' : 'install_plugins' );
		self::require_filesystem();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in guard().
		$slug     = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$activate = ! empty( $_POST['activate'] );
		// phpcs:enable

		if ( '' === $slug ) {
			wp_send_json_error( array( 'message' => __( 'Missing slug.', 'fresh-install-setup' ) ) );
		}

		self::extend_time_limit();
		$package = Fresh_Setup_Packages::wporg_package( $type, $slug, $name );
		$log     = Fresh_Setup_Installer::install_from_wporg( $package, $activate );

		wp_send_json_success(
			array(
				'log'    => $log,
				'status' => self::status_label( $package ),
			)
		);
	}

	/**
	 * Installs one uploaded theme or plugin zip.
	 */
	public static function upload_one() {
		self::guard( 'install_plugins' );
		if ( ! current_user_can( 'install_themes' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to install themes.', 'fresh-install-setup' ) ), 403 );
		}
		self::require_filesystem();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		$activate = ! empty( $_POST['activate'] );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		if ( empty( $_FILES['zip'] ) || ! is_array( $_FILES['zip'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file was received. The file may be larger than the server allows.', 'fresh-install-setup' ) ) );
		}

		self::extend_time_limit();

		// $_FILES is not slashed; unslashing it would break Windows temp paths such as C:\Windows\Temp\php1.tmp.
		// The file is validated in Fresh_Setup_Installer::install_upload().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- See above.
		$result = Fresh_Setup_Installer::install_upload( $_FILES['zip'], $activate );

		$license  = '';
		$products = Fresh_Setup_Packages::known_products();
		if ( 'plugin' === $result['type'] && isset( $products[ $result['name'] ] ) && '' !== $products[ $result['name'] ]['license'] ) {
			$license = admin_url( $products[ $result['name'] ]['license'] );
		}

		wp_send_json_success(
			array(
				'log'     => $result['log'],
				'name'    => $result['name'],
				'license' => esc_url_raw( $license ),
			)
		);
	}

	/**
	 * Saves the list as the default for this site.
	 */
	public static function save_list() {
		self::guard( 'manage_options' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked in guard(); decoded and sanitized in save_list().
		$raw  = isset( $_POST['list'] ) ? wp_unslash( $_POST['list'] ) : '[]';
		$list = json_decode( (string) $raw, true );
		if ( ! is_array( $list ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid list.', 'fresh-install-setup' ) ) );
		}

		$saved = Fresh_Setup_Packages::save_list( $list );
		wp_send_json_success(
			array(
				/* translators: %d: number of items. */
				'message' => sprintf( _n( 'Saved %d item as your default list.', 'Saved %d items as your default list.', count( $saved ), 'fresh-install-setup' ), count( $saved ) ),
			)
		);
	}

	/**
	 * Human-readable status of a package.
	 *
	 * @param array $package Package.
	 * @return string
	 */
	public static function status_label( array $package ) {
		$status = Fresh_Setup_Installer::status( $package );
		if ( $status['active'] ) {
			/* translators: %s: version number. */
			return sprintf( __( 'Active (version %s)', 'fresh-install-setup' ), $status['version'] );
		}
		if ( $status['installed'] ) {
			/* translators: %s: version number. */
			return sprintf( __( 'Installed, not active (version %s)', 'fresh-install-setup' ), $status['version'] );
		}
		return __( 'Not installed', 'fresh-install-setup' );
	}

	/**
	 * Checks the nonce and capability, and stops on multisite.
	 *
	 * @param string $cap Capability.
	 */
	private static function guard( $cap ) {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'fresh-install-setup' ) ), 403 );
		}
		if ( is_multisite() ) {
			wp_send_json_error( array( 'message' => __( 'Multisite networks are not supported yet.', 'fresh-install-setup' ) ) );
		}
	}

	/**
	 * Stops when WordPress cannot write files directly.
	 */
	private static function require_filesystem() {
		if ( ! Fresh_Setup_Installer::filesystem_ready() ) {
			wp_send_json_error( array( 'message' => __( 'WordPress cannot write files directly on this server.', 'fresh-install-setup' ) ) );
		}
	}

	/**
	 * The requested type: 'theme' or 'plugin'.
	 *
	 * @return string
	 */
	private static function request_type() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only selects which capability guard() checks.
		return isset( $_POST['type'] ) && 'theme' === $_POST['type'] ? 'theme' : 'plugin';
	}

	/**
	 * Plain text from WordPress.org data, which may contain HTML and entities.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Gives slow downloads more time where the host allows it.
	 */
	private static function extend_time_limit() {
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Installs can take longer than the default limit.
		}
	}
}
