<?php
/**
 * Installs and activates themes and plugins with the core upgrader classes.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Fresh_Setup_Installer {

	/**
	 * Loads the core admin files the upgraders need.
	 */
	public static function load_dependencies() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	/**
	 * Whether WordPress can write files without asking for FTP credentials.
	 *
	 * Version 0.1 supports direct file access only, which is what nearly all hosts use.
	 *
	 * @return bool
	 */
	public static function filesystem_ready() {
		self::load_dependencies();
		return 'direct' === get_filesystem_method() && WP_Filesystem();
	}

	/**
	 * Current state of a package.
	 *
	 * @param array $package Package from Fresh_Setup_Packages::get().
	 * @return array{installed: bool, active: bool, version: string, file: string}
	 */
	public static function status( array $package ) {
		self::load_dependencies();

		$status = array(
			'installed' => false,
			'active'    => false,
			'version'   => '',
			'file'      => '',
		);

		if ( 'theme' === $package['type'] ) {
			$theme = wp_get_theme( $package['slug'] );
			if ( $theme->exists() ) {
				$status['installed'] = true;
				$status['active']    = get_stylesheet() === $package['slug'];
				$status['version']   = (string) $theme->get( 'Version' );
				$status['file']      = $package['slug'];
			}
			return $status;
		}

		foreach ( get_plugins() as $file => $data ) {
			$match = 'wporg' === $package['source']
				? 0 === strpos( $file, $package['slug'] . '/' )
				: ( ! empty( $package['plugin_name'] ) && $data['Name'] === $package['plugin_name'] );

			if ( $match ) {
				$status['installed'] = true;
				$status['active']    = is_plugin_active( $file );
				$status['version']   = (string) $data['Version'];
				$status['file']      = $file;
				break;
			}
		}

		return $status;
	}

	/**
	 * Installs a package from WordPress.org, then activates it if asked.
	 *
	 * @param array $package  Package.
	 * @param bool  $activate Activate after install.
	 * @return array[] Log entries.
	 */
	public static function install_from_wporg( array $package, $activate ) {
		self::load_dependencies();
		$log    = array();
		$status = self::status( $package );

		if ( $status['installed'] ) {
			/* translators: %s: package name. */
			$log[] = self::entry( 'info', sprintf( __( '%s is already installed.', 'fresh-install-setup' ), $package['label'] ) );
		} else {
			$args = array(
				'slug'   => $package['slug'],
				'fields' => array( 'sections' => false ),
			);
			$api  = 'theme' === $package['type']
				? themes_api( 'theme_information', $args )
				: plugins_api( 'plugin_information', $args );

			if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
				$message = is_wp_error( $api ) ? $api->get_error_message() : __( 'No download link returned.', 'fresh-install-setup' );
				/* translators: 1: package name, 2: error message. */
				return array( self::entry( 'error', sprintf( __( 'Could not look up %1$s on WordPress.org: %2$s', 'fresh-install-setup' ), $package['label'], $message ) ) );
			}

			$result = self::run_upgrader( $package['type'], $api->download_link, false );
			if ( true !== $result['ok'] ) {
				/* translators: 1: package name, 2: error message. */
				return array( self::entry( 'error', sprintf( __( 'Installing %1$s failed: %2$s', 'fresh-install-setup' ), $package['label'], $result['error'] ) ) );
			}
			/* translators: %s: package name. */
			$log[] = self::entry( 'success', sprintf( __( 'Installed %s.', 'fresh-install-setup' ), $package['label'] ) );
		}

		if ( $activate ) {
			$log[] = self::activate( $package );
		}

		return $log;
	}

	/**
	 * Installs an uploaded theme or plugin zip, then activates it if asked.
	 *
	 * Whether the zip is a theme or a plugin is read from the zip itself. The zip is read
	 * straight from PHP's temporary upload folder and is never copied into the public
	 * uploads folder, so a licensed zip can't be downloaded by anyone else.
	 *
	 * @param array $file     One entry of $_FILES.
	 * @param bool  $activate Activate after install.
	 * @return array{log: array[], name: string, type: string, file: string}
	 */
	public static function install_upload( array $file, $activate ) {
		self::load_dependencies();

		$label = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$out   = array(
			'log'  => array(),
			'name' => '',
			'type' => '',
			'file' => '',
		);

		$error = self::validate_upload( $file );
		if ( '' !== $error ) {
			/* translators: 1: file name, 2: error message. */
			$out['log'][] = self::entry( 'error', sprintf( __( '%1$s: %2$s', 'fresh-install-setup' ), $label, $error ) );
			return $out;
		}

		$zip = self::inspect_zip( $file['tmp_name'] );
		if ( '' === $zip['folder'] ) {
			/* translators: %s: file name. */
			$out['log'][] = self::entry( 'error', sprintf( __( '%s does not look like a WordPress theme or plugin zip.', 'fresh-install-setup' ), $label ) );
			return $out;
		}

		$was_installed = 'theme' === $zip['type']
			? wp_get_theme( $zip['folder'] )->exists()
			: is_dir( WP_PLUGIN_DIR . '/' . $zip['folder'] );

		// Overwrite lets the same upload update an installed copy to the uploaded version.
		$result = self::run_upgrader( $zip['type'], $file['tmp_name'], true );

		if ( true !== $result['ok'] ) {
			/* translators: 1: file name, 2: error message. */
			$out['log'][] = self::entry( 'error', sprintf( __( 'Installing %1$s failed: %2$s', 'fresh-install-setup' ), $label, $result['error'] ) );
			return $out;
		}

		$name         = '' !== $result['name'] ? $result['name'] : $label;
		$out['name']  = $name;
		$out['type']  = $zip['type'];
		$out['file']  = $result['file'];
		$out['log'][] = self::entry(
			'success',
			$was_installed
				/* translators: %s: theme or plugin name. */
				? sprintf( __( 'Updated %s from the uploaded zip.', 'fresh-install-setup' ), $name )
				/* translators: %s: theme or plugin name. */
				: sprintf( __( 'Installed %s from the uploaded zip.', 'fresh-install-setup' ), $name )
		);

		if ( $activate && '' !== $result['file'] ) {
			$package      = array(
				'label'  => $name,
				'type'   => $zip['type'],
				'source' => 'upload',
				'slug'   => $result['file'],
			);
			$out['log'][] = self::activate( $package, $result['file'] );
		}

		return $out;
	}

	/**
	 * Finds the top folder of a zip and whether it holds a theme or a plugin.
	 *
	 * A theme has a style.css with a "Theme Name:" header in its top folder.
	 *
	 * @param string $path Zip path.
	 * @return array{type: string, folder: string}
	 */
	private static function inspect_zip( $path ) {
		$out = array(
			'type'   => 'plugin',
			'folder' => '',
		);
		if ( ! class_exists( 'ZipArchive' ) ) {
			// Without ZipArchive, let the plugin upgrader decide; it rejects non-plugins.
			$out['folder'] = '?';
			return $out;
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return $out;
		}

		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive property.
			$entry = (string) $zip->getNameIndex( $i );
			$parts = explode( '/', $entry );
			if ( count( $parts ) < 2 || '' === $parts[0] || '__MACOSX' === $parts[0] ) {
				continue;
			}
			if ( '' === $out['folder'] ) {
				$out['folder'] = $parts[0];
			}
			if ( 2 === count( $parts ) && 'style.css' === $parts[1] ) {
				$css = (string) $zip->getFromIndex( $i, 8192 );
				if ( preg_match( '/^[ \t\/*#@]*Theme Name:/mi', $css ) ) {
					$out['type']   = 'theme';
					$out['folder'] = $parts[0];
					break;
				}
			}
		}
		$zip->close();

		return $out;
	}

	/**
	 * Checks an uploaded file before it is handed to the upgrader.
	 *
	 * @param array $file One entry of $_FILES.
	 * @return string Error message, or '' when the file is fine.
	 */
	private static function validate_upload( array $file ) {
		if ( ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return __( 'The upload failed. Check the server upload size limit.', 'fresh-install-setup' );
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return __( 'Invalid upload.', 'fresh-install-setup' );
		}
		if ( 'zip' !== strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) ) ) {
			return __( 'Please upload a .zip file.', 'fresh-install-setup' );
		}
		if ( (int) $file['size'] <= 0 ) {
			return __( 'The uploaded file is empty.', 'fresh-install-setup' );
		}

		// A zip file starts with the bytes "PK\x03\x04".
		$handle = fopen( $file['tmp_name'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading 4 bytes of a temp upload.
		$magic  = $handle ? fread( $handle, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( "PK\x03\x04" !== $magic ) {
			return __( 'The file is not a valid zip archive.', 'fresh-install-setup' );
		}

		return '';
	}

	/**
	 * Runs the core theme or plugin upgrader.
	 *
	 * @param string $type      'theme' or 'plugin'.
	 * @param string $package   Download URL or local zip path.
	 * @param bool   $overwrite Replace an existing copy.
	 * @return array{ok: bool, error: string, file: string, name: string}
	 */
	private static function run_upgrader( $type, $package, $overwrite ) {
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = 'theme' === $type ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $package, array( 'overwrite_package' => $overwrite ) );

		$out = array(
			'ok'    => true === $result,
			'error' => '',
			'file'  => '',
			'name'  => '',
		);

		if ( true !== $result ) {
			$errors = is_wp_error( $result ) ? $result : $skin->get_errors();
			$text   = is_wp_error( $errors ) && $errors->has_errors() ? implode( ' ', $errors->get_error_messages() ) : '';
			if ( '' === $text ) {
				$text = implode( ' ', array_map( 'wp_strip_all_tags', $skin->get_upgrade_messages() ) );
			}
			$out['error'] = '' !== $text ? $text : __( 'Unknown error.', 'fresh-install-setup' );
			return $out;
		}

		if ( 'theme' === $type ) {
			$theme = $upgrader->theme_info();
			if ( $theme instanceof WP_Theme ) {
				$out['file'] = $theme->get_stylesheet();
				$out['name'] = (string) $theme->get( 'Name' );
			}
		} else {
			$file = $upgrader->plugin_info();
			if ( $file ) {
				wp_clean_plugins_cache();
				$out['file'] = $file;
				$data        = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
				$out['name'] = (string) $data['Name'];
			}
		}

		return $out;
	}

	/**
	 * Activates a theme or plugin.
	 *
	 * @param array  $package Package.
	 * @param string $file    Plugin file or theme stylesheet. Looked up when empty.
	 * @return array Log entry.
	 */
	private static function activate( array $package, $file = '' ) {
		if ( '' === $file ) {
			$file = self::status( $package )['file'];
		}

		if ( 'theme' === $package['type'] ) {
			if ( ! current_user_can( 'switch_themes' ) ) {
				return self::entry( 'error', __( 'You are not allowed to switch themes.', 'fresh-install-setup' ) );
			}
			if ( get_stylesheet() !== $file ) {
				switch_theme( $file );
			}
			/* translators: %s: theme name. */
			return self::entry( 'success', sprintf( __( 'Activated %s.', 'fresh-install-setup' ), $package['label'] ) );
		}

		if ( '' === $file ) {
			/* translators: %s: plugin name. */
			return self::entry( 'error', sprintf( __( 'Could not find %s to activate it.', 'fresh-install-setup' ), $package['label'] ) );
		}
		if ( is_plugin_active( $file ) ) {
			/* translators: %s: plugin name. */
			return self::entry( 'info', sprintf( __( '%s is already active.', 'fresh-install-setup' ), $package['label'] ) );
		}

		// Some plugins print output or redirect on activation; keep the screen clean.
		ob_start();
		$result = activate_plugin( $file );
		ob_end_clean();

		if ( is_wp_error( $result ) ) {
			/* translators: 1: plugin name, 2: error message. */
			return self::entry( 'error', sprintf( __( 'Activating %1$s failed: %2$s', 'fresh-install-setup' ), $package['label'], $result->get_error_message() ) );
		}

		/* translators: %s: plugin name. */
		return self::entry( 'success', sprintf( __( 'Activated %s.', 'fresh-install-setup' ), $package['label'] ) );
	}

	/**
	 * Builds a log entry.
	 *
	 * @param string $type    success, info, warning or error.
	 * @param string $message Plain text message.
	 * @return array{type: string, message: string}
	 */
	public static function entry( $type, $message ) {
		return array(
			'type'    => $type,
			'message' => wp_strip_all_tags( $message ),
		);
	}
}
