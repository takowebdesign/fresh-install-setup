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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_fresh_setup_cleanup', array( __CLASS__, 'handle_cleanup' ) );
		add_action( 'admin_post_fresh_setup_settings', array( __CLASS__, 'handle_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FRESH_SETUP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Loads the script for step 1 on this screen only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'tools_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'fresh-setup-admin',
			plugins_url( 'assets/admin.js', FRESH_SETUP_FILE ),
			array( 'wp-i18n' ),
			FRESH_SETUP_VERSION,
			true
		);
		wp_set_script_translations( 'fresh-setup-admin', 'fresh-install-setup', FRESH_SETUP_DIR . 'languages' );
		wp_localize_script(
			'fresh-setup-admin',
			'freshSetup',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Fresh_Setup_Ajax::NONCE ),
			)
		);
		wp_enqueue_style( 'fresh-setup-admin', plugins_url( 'assets/admin.css', FRESH_SETUP_FILE ), array(), FRESH_SETUP_VERSION );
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

		echo '<p>' . esc_html__( 'Run step 1 first, so that your theme is installed and active before step 2 removes the other themes.', 'fresh-install-setup' ) . '</p>';

		self::render_install();
		self::render_cleanup();
		self::render_settings();

		echo '</div>';
	}

	/**
	 * Step 1: search WordPress.org, the install list and uploads. The buttons are driven by assets/admin.js.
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
		<div id="fresh-setup-step1">
			<h3><?php esc_html_e( 'From WordPress.org', 'fresh-install-setup' ); ?></h3>
			<p><?php esc_html_e( 'Search for plugins or themes and add them to the list. Items install one at a time, so the list can be as long as you like. Save the list to have it ready next time.', 'fresh-install-setup' ); ?></p>

			<div class="fresh-setup-search">
				<label class="screen-reader-text" for="fresh-setup-search-type"><?php esc_html_e( 'Search for', 'fresh-install-setup' ); ?></label>
				<select id="fresh-setup-search-type">
					<option value="plugin"><?php esc_html_e( 'Plugins', 'fresh-install-setup' ); ?></option>
					<option value="theme"><?php esc_html_e( 'Themes', 'fresh-install-setup' ); ?></option>
				</select>
				<label class="screen-reader-text" for="fresh-setup-search-term"><?php esc_html_e( 'Search WordPress.org', 'fresh-install-setup' ); ?></label>
				<input type="search" id="fresh-setup-search-term" class="regular-text" placeholder="<?php esc_attr_e( 'Search WordPress.org', 'fresh-install-setup' ); ?>" />
				<button type="button" id="fresh-setup-search-button" class="button"><?php esc_html_e( 'Search', 'fresh-install-setup' ); ?></button>
				<ul id="fresh-setup-search-results" class="fresh-setup-results" aria-live="polite"></ul>
			</div>

			<table class="widefat striped fresh-setup-table" id="fresh-setup-list">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'fresh-install-setup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Type', 'fresh-install-setup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'fresh-install-setup' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'fresh-install-setup' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( Fresh_Setup_Packages::get_list() as $item ) : ?>
					<?php $package = Fresh_Setup_Packages::wporg_package( $item['type'], $item['slug'], $item['name'] ); ?>
					<tr data-type="<?php echo esc_attr( $item['type'] ); ?>" data-slug="<?php echo esc_attr( $item['slug'] ); ?>" data-name="<?php echo esc_attr( $item['name'] ); ?>">
						<td><strong><?php echo esc_html( $item['name'] ); ?></strong></td>
						<td><?php echo 'theme' === $item['type'] ? esc_html__( 'Theme', 'fresh-install-setup' ) : esc_html__( 'Plugin', 'fresh-install-setup' ); ?></td>
						<td class="fresh-setup-status"><?php echo esc_html( Fresh_Setup_Ajax::status_label( $package ) ); ?></td>
						<td><button type="button" class="button-link fresh-setup-remove"><?php esc_html_e( 'Remove', 'fresh-install-setup' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p>
				<label>
					<input type="checkbox" id="fresh-setup-activate" checked="checked" />
					<?php esc_html_e( 'Activate after installing (an installed theme becomes the active theme)', 'fresh-install-setup' ); ?>
				</label>
			</p>
			<p>
				<button type="button" id="fresh-setup-install-list" class="button button-primary"><?php esc_html_e( 'Install list from WordPress.org', 'fresh-install-setup' ); ?></button>
				<button type="button" id="fresh-setup-save-list" class="button"><?php esc_html_e( 'Save as my default list', 'fresh-install-setup' ); ?></button>
			</p>

			<h3><?php esc_html_e( 'From your PC', 'fresh-install-setup' ); ?></h3>
			<p>
				<?php esc_html_e( 'Choose one or more theme or plugin zips, for example the Pro versions you bought. Each zip is installed on its own. Uploading a newer zip of an installed plugin updates it.', 'fresh-install-setup' ); ?>
				<?php
				/* translators: %s: maximum upload size, e.g. 64 MB. */
				printf( esc_html__( 'Maximum size per zip on this server: %s.', 'fresh-install-setup' ), esc_html( size_format( wp_max_upload_size() ) ) );
				?>
			</p>
			<p>
				<label class="screen-reader-text" for="fresh-setup-files"><?php esc_html_e( 'Zip files', 'fresh-install-setup' ); ?></label>
				<input type="file" id="fresh-setup-files" accept=".zip,application/zip" multiple="multiple" />
				<button type="button" id="fresh-setup-upload" class="button button-primary"><?php esc_html_e( 'Upload Plugins from Your PC', 'fresh-install-setup' ); ?></button>
			</p>

			<div id="fresh-setup-log" class="fresh-setup-log" aria-live="polite"></div>
		</div>
		<?php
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
	 * Step 3: site settings.
	 */
	private static function render_settings() {
		?>
		<h2 style="margin-top:2em"><?php esc_html_e( 'Step 3: Site settings', 'fresh-install-setup' ); ?></h2>
		<p><?php esc_html_e( 'These change normal WordPress settings, so they stay after you remove this plugin and can be changed back under Settings.', 'fresh-install-setup' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fresh_setup_settings" />
			<?php wp_nonce_field( 'fresh_setup_settings', 'fresh_setup_settings_nonce' ); ?>
			<table class="widefat striped" style="max-width:960px">
				<tbody>
				<?php foreach ( Fresh_Setup_Settings::items() as $id => $item ) : ?>
					<tr>
						<td style="width:60%">
							<label>
								<input type="checkbox" name="fresh_setup_settings[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $item['checked'] && ! $item['done'] ); ?> />
								<strong><?php echo esc_html( $item['label'] ); ?></strong>
							</label>
						</td>
						<td>
							<?php echo $item['done'] ? '<strong>' . esc_html__( 'Already set.', 'fresh-install-setup' ) . '</strong> ' : ''; ?>
							<?php echo esc_html( $item['help'] ); ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php submit_button( __( 'Apply selected settings', 'fresh-install-setup' ), 'primary', 'fresh_setup_settings_submit', false ); ?></p>
		</form>
		<?php
	}

	/**
	 * Handles the settings form.
	 */
	public static function handle_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fresh-install-setup' ), 403 );
		}
		check_admin_referer( 'fresh_setup_settings', 'fresh_setup_settings_nonce' );

		$selected = isset( $_POST['fresh_setup_settings'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fresh_setup_settings'] ) ) : array();
		self::finish( Fresh_Setup_Settings::apply( $selected ) );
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
