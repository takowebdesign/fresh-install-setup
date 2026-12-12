<?php
/**
 * The list of themes and plugins the setup installs.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Package registry.
 */
class Fresh_Setup_Packages {

	/**
	 * Returns the packages, in install order.
	 *
	 * Each package has:
	 * - label:       Name shown in the admin screen.
	 * - type:        'theme' or 'plugin'.
	 * - source:      'wporg' (downloaded from WordPress.org) or 'upload' (zip uploaded by the admin).
	 * - slug:        WordPress.org slug (wporg packages only).
	 * - plugin_name: Exact "Plugin Name" header, used to detect an uploaded plugin that is already installed.
	 * - url:         Where to get the zip (upload packages only).
	 *
	 * Free plugins come before their Pro add-ons so that the add-on can find its base plugin on activation.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get() {
		$packages = array(
			'blocksy'           => array(
				'label'  => 'Blocksy (theme)',
				'type'   => 'theme',
				'source' => 'wporg',
				'slug'   => 'blocksy',
			),
			'blocksy_companion' => array(
				'label'  => 'Blocksy Companion',
				'type'   => 'plugin',
				'source' => 'wporg',
				'slug'   => 'blocksy-companion',
			),
			'acpt_pro'          => array(
				'label'       => 'ACPT Pro',
				'type'        => 'plugin',
				'source'      => 'upload',
				'plugin_name' => 'ACPT',
				'url'         => 'https://acpt.io/',
			),
			'seopress'          => array(
				'label'  => 'SEOPress',
				'type'   => 'plugin',
				'source' => 'wporg',
				'slug'   => 'wp-seopress',
			),
			'seopress_pro'      => array(
				'label'       => 'SEOPress PRO',
				'type'        => 'plugin',
				'source'      => 'upload',
				'plugin_name' => 'SEOPress PRO',
				'url'         => 'https://www.seopress.org/account/',
			),
			'novamira'          => array(
				'label'       => 'Novamira',
				'type'        => 'plugin',
				'source'      => 'upload',
				'plugin_name' => 'Novamira',
				'url'         => 'https://novamira.ai/download/',
			),
			'novamira_pro'      => array(
				'label'       => 'Novamira Pro',
				'type'        => 'plugin',
				'source'      => 'upload',
				'plugin_name' => 'Novamira Pro',
				'url'         => 'https://novamira.ai/pro/',
			),
			'site_kit'          => array(
				'label'  => 'Site Kit by Google',
				'type'   => 'plugin',
				'source' => 'wporg',
				'slug'   => 'google-site-kit',
			),
		);

		/**
		 * Filters the packages the setup installs.
		 *
		 * @param array $packages Packages keyed by ID, in install order.
		 */
		$packages = apply_filters( 'fresh_setup_packages', $packages );

		return is_array( $packages ) ? $packages : array();
	}

	/**
	 * Theme slugs in the package list. The cleanup never deletes these.
	 *
	 * @return string[]
	 */
	public static function theme_slugs() {
		$slugs = array();
		foreach ( self::get() as $package ) {
			if ( 'theme' === $package['type'] && ! empty( $package['slug'] ) ) {
				$slugs[] = $package['slug'];
			}
		}
		return $slugs;
	}
}
