<?php
/**
 * The saved default list of WordPress.org themes and plugins, and the known paid products.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Package lists.
 */
class Fresh_Setup_Packages {

	const OPTION   = 'fresh_setup_default_list';
	const MAX_LIST = 50;

	/**
	 * The list a new install starts with, until the admin saves their own.
	 *
	 * @return array[]
	 */
	public static function defaults() {
		$list = array(
			array(
				'type' => 'theme',
				'slug' => 'blocksy',
				'name' => 'Blocksy',
			),
			array(
				'type' => 'plugin',
				'slug' => 'blocksy-companion',
				'name' => 'Blocksy Companion',
			),
			array(
				'type' => 'plugin',
				'slug' => 'wp-seopress',
				'name' => 'SEOPress',
			),
			array(
				'type' => 'plugin',
				'slug' => 'google-site-kit',
				'name' => 'Site Kit by Google',
			),
		);

		/**
		 * Filters the default list used until the admin saves their own.
		 *
		 * @param array[] $list Items with type ('plugin' or 'theme'), slug and name.
		 */
		return apply_filters( 'fresh_setup_default_list', $list );
	}

	/**
	 * The saved list, or the defaults.
	 *
	 * @return array[]
	 */
	public static function get_list() {
		$list = get_option( self::OPTION, null );
		return self::sanitize_list( is_array( $list ) ? $list : self::defaults() );
	}

	/**
	 * Saves the default list.
	 *
	 * @param array $items Items.
	 * @return array[] The saved, sanitized list.
	 */
	public static function save_list( $items ) {
		$items = self::sanitize_list( $items );
		update_option( self::OPTION, $items, false );
		return $items;
	}

	/**
	 * Keeps only valid, unique items.
	 *
	 * @param mixed $items Items.
	 * @return array[]
	 */
	public static function sanitize_list( $items ) {
		$clean = array();
		$seen  = array();

		foreach ( (array) $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['type'] ) || empty( $item['slug'] ) ) {
				continue;
			}
			$type = 'theme' === $item['type'] ? 'theme' : 'plugin';
			$slug = sanitize_key( $item['slug'] );
			$name = isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $slug;

			if ( '' === $slug || isset( $seen[ $type . ':' . $slug ] ) ) {
				continue;
			}
			$seen[ $type . ':' . $slug ] = true;
			$clean[]                     = array(
				'type' => $type,
				'slug' => $slug,
				'name' => '' !== $name ? $name : $slug,
			);

			if ( count( $clean ) >= self::MAX_LIST ) {
				break;
			}
		}

		return $clean;
	}

	/**
	 * Turns a list item into a package for Fresh_Setup_Installer.
	 *
	 * @param string $type 'plugin' or 'theme'.
	 * @param string $slug WordPress.org slug.
	 * @param string $name Display name.
	 * @return array
	 */
	public static function wporg_package( $type, $slug, $name = '' ) {
		return array(
			'label'  => '' !== $name ? $name : $slug,
			'type'   => 'theme' === $type ? 'theme' : 'plugin',
			'source' => 'wporg',
			'slug'   => sanitize_key( $slug ),
		);
	}

	/**
	 * Theme slugs in the default list. The cleanup never deletes these.
	 *
	 * @return string[]
	 */
	public static function theme_slugs() {
		$slugs = array();
		foreach ( self::get_list() as $item ) {
			if ( 'theme' === $item['type'] ) {
				$slugs[] = $item['slug'];
			}
		}
		return $slugs;
	}

	/**
	 * Paid products: where to download the zip, and where to enter the license after installing.
	 *
	 * Keyed by the exact "Plugin Name" header. A license URL is relative to wp-admin/.
	 *
	 * @return array<string, array{label: string, zip: string, license: string}>
	 */
	public static function known_products() {
		$products = array(
			'ACPT'         => array(
				'label'   => 'ACPT Pro',
				'zip'     => 'https://acpt.io/',
				'license' => '',
			),
			'SEOPress PRO' => array(
				'label'   => 'SEOPress PRO',
				'zip'     => 'https://www.seopress.org/account/',
				'license' => 'admin.php?page=seopress-license',
			),
			'Novamira'     => array(
				'label'   => 'Novamira',
				'zip'     => 'https://novamira.ai/download/',
				'license' => '',
			),
			'Novamira Pro' => array(
				'label'   => 'Novamira Pro',
				'zip'     => 'https://novamira.ai/pro/',
				'license' => '',
			),
		);

		/**
		 * Filters the known paid products.
		 *
		 * @param array $products Products keyed by their exact Plugin Name header.
		 */
		return apply_filters( 'fresh_setup_known_products', $products );
	}
}
