<?php
/**
 * Admin screen: Tools > Fresh Install Setup.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen and form handlers.
 */
class Fresh_Setup_Admin {

	const PAGE         = 'fresh-install-setup';
	const CONFIRM_WORD = 'DELETE';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_fresh_setup_install', array( __CLASS__, 'handle_install' ) );
		add_action( 'admin_post_fresh_setup_cleanup', array( __CLASS__, 'handle_cleanup' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FRESH_SETUP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the screen under Tools.
	 */
	public static function add_page() {
		add_management_page(
			__( 'Fresh Install Setup', 'fresh-install-setup' ),
			__( 'Fresh Install Setup', 'fresh-install-setup' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Adds a link to the screen on the Plugins list.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'tools.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open setup', 'fresh-install-setup' ) . '</a>' );
		return $links;
	}

	/**
	 * Renders the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to use this screen.', 'fresh-install-setup' ), 403 );
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Fresh Install Setup', 'fresh-install-setup' ) . '</h1>';

		self::render_log();

		if ( is_multisite() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Multisite networks are not supported yet.', 'fresh-install-setup' ) . '</p></div></div>';
			return;
		}

		if ( ! Fresh_Setup_Installer::filesystem_ready() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'WordPress cannot write files directly on this server (it asks for FTP details). Installing and deleting themes and plugins is disabled.', 'fresh-install-setup' ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Run step 1 first, so that Blocksy is active before step 2 removes the other themes.', 'fresh-install-setup' ) . '</p>';

		self::render_install();
		self::render_cleanup();

		echo '</div>';
	}

	/**
	 * Step 1: install form.
	 */
	private static function render_install() {
		$can_install = current_user_can( 'install_plugins' ) && current_user_can( 'install_themes' );
		?>
		<h2><?php esc_html_e( 'Step 1: Install themes and plugins', 'fresh-install-setup' ); ?></h2>
		<?php if ( ! $can_install ) : ?>
			<p><?php esc_html_e( 'You are not allowed to install themes and plugins.', 'fresh-install-setup' ); ?></p>
			<?php
			return;
		endif;
		?>
		<p>
			<?php esc_html_e( 'Tick the free packages and click the blue button to install them from WordPress.org. For paid packages, download the zips from your accounts with the vendors and choose them in their rows. Then click \'Upload Plugins from Your PC\' to install all chosen zips at once, or a row\'s own button to install just that one. Uploading a newer zip for an installed package updates it. You can come back and install the rest at any time.', 'fresh-install-setup' ); ?>
			<?php
			/* translators: %s: maximum upload size, e.g. 64 MB. */
			printf( esc_html__( 'Maximum upload size on this server: %s.', 'fresh-install-setup' ), esc_html( size_format( wp_max_upload_size() ) ) );
			?>
		</p>
		<?php $has_uploads = false; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fresh_setup_install" />
			<?php wp_nonce_field( 'fresh_setup_install', 'fresh_setup_install_nonce' ); ?>
			<table class="widefat striped" style="max-width:960px">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Package', 'fresh-install-setup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'fresh-install-setup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Install', 'fresh-install-setup' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( Fresh_Setup_Packages::get() as $id => $package ) : ?>
					<?php
					$status = Fresh_Setup_Installer::status( $package );
					$field  = 'fresh_setup_upload_' . $id;
					?>
					<tr>
						<td><strong><?php echo esc_html( $package['label'] ); ?></strong></td>
						<td>
							<?php
							if ( $status['active'] ) {
								/* translators: %s: version number. */
								printf( esc_html__( 'Active (version %s)', 'fresh-install-setup' ), esc_html( $status['version'] ) );
							} elseif ( $status['installed'] ) {
								/* translators: %s: version number. */
								printf( esc_html__( 'Installed, not active (version %s)', 'fresh-install-setup' ), esc_html( $status['version'] ) );
							} else {
								esc_html_e( 'Not installed', 'fresh-install-setup' );
							}
							?>
						</td>
						<td>
							<?php if ( 'wporg' === $package['source'] ) : ?>
								<label>
									<input type="checkbox" name="fresh_setup_packages[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( ! $status['active'] ); ?> />
									<?php esc_html_e( 'From WordPress.org', 'fresh-install-setup' ); ?>
								</label>
							<?php else : ?>
								<label class="screen-reader-text" for="<?php echo esc_attr( $field ); ?>">
									<?php
									/* translators: %s: package name. */
									printf( esc_html__( 'Zip file for %s', 'fresh-install-setup' ), esc_html( $package['label'] ) );
									?>
								</label>
								<?php $has_uploads = true; ?>
								<input type="file" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" form="fresh-setup-upload-form" accept=".zip,application/zip" />
								<button type="submit" class="button" form="fresh-setup-upload-form" name="fresh_setup_upload_only" value="<?php echo esc_attr( $id ); ?>">
									<?php $status['installed'] ? esc_html_e( 'Upload and update', 'fresh-install-setup' ) : esc_html_e( 'Upload and install', 'fresh-install-setup' ); ?>
								</button>
								<?php if ( ! empty( $package['url'] ) ) : ?>
									<br /><a href="<?php echo esc_url( $package['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get the zip', 'fresh-install-setup' ); ?></a>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<label>
					<input type="checkbox" name="fresh_setup_activate" value="1" checked="checked" />
					<?php esc_html_e( 'Activate after installing (Blocksy becomes the active theme)', 'fresh-install-setup' ); ?>
				</label>
			</p>
			<?php submit_button( __( 'Install selected from WordPress.org', 'fresh-install-setup' ), 'primary', 'fresh_setup_install_submit', false ); ?>
			<?php if ( $has_uploads ) : ?>
				<button type="submit" class="button button-primary" form="fresh-setup-upload-form"><?php esc_html_e( 'Upload Plugins from Your PC', 'fresh-install-setup' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
		// The file inputs and upload buttons in the table belong to this form through their form attribute.
		// "Upload Plugins from Your PC" sends every chosen zip; a row's button sends only that row's zip.
		if ( $has_uploads ) :
			?>
			<form id="fresh-setup-upload-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="fresh_setup_install" />
				<input type="hidden" name="fresh_setup_uploads" value="1" />
				<input type="hidden" name="fresh_setup_activate" value="1" />
				<input type="hidden" name="fresh_setup_install_nonce" value="<?php echo esc_attr( wp_create_nonce( 'fresh_setup_install' ) ); ?>" />
				<?php wp_referer_field(); ?>
			</form>
			<?php
		endif;
	}

	/**
	 * Step 2: cleanup preview and form.
	 */
	private static function render_cleanup() {
		$plan  = Fresh_Setup_Cleanup::plan();
		$fresh = Fresh_Setup_Cleanup::looks_fresh( $plan );
		?>
		<h2 style="margin-top:2em"><?php esc_html_e( 'Step 2: Clean up demo content', 'fresh-install-setup' ); ?></h2>
		<p><?php esc_html_e( 'This is what will be permanently deleted. It does not go to the trash and cannot be undone.', 'fresh-install-setup' ); ?></p>
		<?php if ( ! $fresh ) : ?>
			<div class="notice notice-error inline"><p><strong><?php esc_html_e( 'This site does not look like a fresh install: it has more content than WordPress creates by default. Check the list carefully before you continue.', 'fresh-install-setup' ); ?></strong></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fresh_setup_cleanup" />
			<?php wp_nonce_field( 'fresh_setup_cleanup', 'fresh_setup_cleanup_nonce' ); ?>
			<table class="widefat striped" style="max-width:960px">
				<tbody>
				<?php foreach ( $plan as $key => $group ) : ?>
					<?php
					$count   = count( $group['items'] );
					$allowed = current_user_can( $group['cap'] );
					?>
					<tr>
						<td style="width:40%">
							<label>
								<input type="checkbox" name="fresh_setup_groups[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $group['checked'] && $count > 0 && $allowed ); ?> <?php disabled( ! $count || ! $allowed ); ?> />
								<strong><?php echo esc_html( $group['label'] ); ?></strong>
								(<?php echo esc_html( number_format_i18n( $count ) ); ?>)
							</label>
						</td>
						<td>
							<?php
							if ( ! $count ) {
								esc_html_e( 'Nothing to remove.', 'fresh-install-setup' );
							} else {
								$shown = array_slice( $group['items'], 0, 20 );
								echo esc_html( implode( ', ', $shown ) );
								if ( $count > 20 ) {
									/* translators: %s: number of items not listed. */
									echo ' ' . esc_html( sprintf( __( 'and %s more', 'fresh-install-setup' ), number_format_i18n( $count - 20 ) ) );
								}
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<label for="fresh_setup_confirm">
					<?php
					/* translators: %s: the word to type, DELETE. */
					printf( esc_html__( 'Type %s to confirm:', 'fresh-install-setup' ), '<code>' . esc_html( self::CONFIRM_WORD ) . '</code>' );
					?>
				</label>
				<input type="text" id="fresh_setup_confirm" name="fresh_setup_confirm" value="" autocomplete="off" class="regular-text" style="max-width:12em" required="required" />
			</p>
			<?php submit_button( __( 'Delete selected content', 'fresh-install-setup' ), 'delete', 'fresh_setup_cleanup_submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Handles the install form.
	 */
	public static function handle_install() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'install_plugins' ) || ! current_user_can( 'install_themes' ) ) {
			wp_die( esc_html__( 'You are not allowed to install themes and plugins.', 'fresh-install-setup' ), 403 );
		}
		check_admin_referer( 'fresh_setup_install', 'fresh_setup_install_nonce' );

		if ( is_multisite() || ! Fresh_Setup_Installer::filesystem_ready() ) {
			self::finish( array( Fresh_Setup_Installer::entry( 'error', __( 'Installing is not available on this site.', 'fresh-install-setup' ) ) ) );
		}

		self::extend_time_limit();

		$selected    = isset( $_POST['fresh_setup_packages'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fresh_setup_packages'] ) ) : array();
		$upload_only = isset( $_POST['fresh_setup_upload_only'] ) ? sanitize_key( wp_unslash( $_POST['fresh_setup_upload_only'] ) ) : '';
		$activate    = ! empty( $_POST['fresh_setup_activate'] );
		$log         = array();

		foreach ( Fresh_Setup_Packages::get() as $id => $package ) {
			// A row's upload button sends only that package.
			if ( '' !== $upload_only && $id !== $upload_only ) {
				continue;
			}
			if ( 'wporg' === $package['source'] ) {
				if ( in_array( $id, $selected, true ) ) {
					$log = array_merge( $log, Fresh_Setup_Installer::install_from_wporg( $package, $activate ) );
				}
				continue;
			}

			$field = 'fresh_setup_upload_' . $id;
			// Upload fields are validated in Fresh_Setup_Installer::install_from_upload(); the nonce is checked above.
			if ( empty( $_FILES[ $field ]['name'] ) ) {
				continue;
			}
			// $_FILES is not slashed; unslashing it would break Windows temp paths such as C:\Windows\Temp\php1.tmp.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- File array: name is sanitized, tmp_name is checked with is_uploaded_file().
			$file = $_FILES[ $field ];
			$log  = array_merge( $log, Fresh_Setup_Installer::install_from_upload( $package, (array) $file, $activate ) );
		}

		if ( empty( $log ) ) {
			$log[] = Fresh_Setup_Installer::entry( 'info', __( 'Nothing was selected.', 'fresh-install-setup' ) );
		}

		self::finish( $log );
	}

	/**
	 * Handles the cleanup form.
	 */
	public static function handle_cleanup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fresh-install-setup' ), 403 );
		}
		check_admin_referer( 'fresh_setup_cleanup', 'fresh_setup_cleanup_nonce' );

		$confirm = isset( $_POST['fresh_setup_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['fresh_setup_confirm'] ) ) : '';
		if ( self::CONFIRM_WORD !== $confirm ) {
			/* translators: %s: the word to type, DELETE. */
			self::finish( array( Fresh_Setup_Installer::entry( 'error', sprintf( __( 'Nothing was deleted: type %s to confirm.', 'fresh-install-setup' ), self::CONFIRM_WORD ) ) ) );
		}

		if ( is_multisite() ) {
			self::finish( array( Fresh_Setup_Installer::entry( 'error', __( 'Multisite networks are not supported yet.', 'fresh-install-setup' ) ) ) );
		}

		$groups = isset( $_POST['fresh_setup_groups'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fresh_setup_groups'] ) ) : array();

		// Themes and plugins need file access.
		if ( array_intersect( $groups, array( 'themes', 'plugins' ) ) && ! Fresh_Setup_Installer::filesystem_ready() ) {
			$groups = array_diff( $groups, array( 'themes', 'plugins' ) );
		}

		self::extend_time_limit();
		self::finish( Fresh_Setup_Cleanup::run( $groups ) );
	}

	/**
	 * Stores the log for the current user and returns to the screen.
	 *
	 * @param array[] $log Log entries.
	 */
	private static function finish( array $log ) {
		set_transient( 'fresh_setup_log_' . get_current_user_id(), $log, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Shows and clears the stored log.
	 */
	private static function render_log() {
		$key = 'fresh_setup_log_' . get_current_user_id();
		$log = get_transient( $key );
		if ( ! is_array( $log ) ) {
			return;
		}
		delete_transient( $key );

		$allowed = array( 'success', 'info', 'warning', 'error' );
		foreach ( $log as $entry ) {
			$type = isset( $entry['type'] ) && in_array( $entry['type'], $allowed, true ) ? $entry['type'] : 'info';
			$text = isset( $entry['message'] ) ? (string) $entry['message'] : '';
			echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $text ) . '</p></div>';
		}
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
