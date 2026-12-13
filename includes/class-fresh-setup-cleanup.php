<?php
/**
 * Removes default demo content from a fresh install.
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup.
 */
class Fresh_Setup_Cleanup {

	/**
	 * Most items of one kind removed in a single run. A fresh install has a handful.
	 */
	const BATCH = 200;

	/**
	 * Above this many posts, pages and media items, the site does not look fresh and the screen warns.
	 */
	const FRESH_LIMIT = 10;

	/**
	 * Post statuses removed, including drafts, trash and auto-drafts.
	 *
	 * @var string[]
	 */
	private static $statuses = array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' );

	/**
	 * Groups that can be removed. Each group lists what it would remove right now.
	 *
	 * @return array<string, array{label: string, items: array<int|string, string>, checked: bool, cap: string}>
	 */
	public static function plan() {
		Fresh_Setup_Installer::load_dependencies();

		$groups = array(
			'posts'    => array(
				'label'   => __( 'Posts', 'fresh-install-setup' ),
				'items'   => self::post_titles( 'post' ),
				'checked' => true,
				'cap'     => 'delete_others_posts',
			),
			'pages'    => array(
				'label'   => __( 'Pages (including the draft Privacy Policy)', 'fresh-install-setup' ),
				'items'   => self::post_titles( 'page' ),
				'checked' => true,
				'cap'     => 'delete_others_pages',
			),
			'media'    => array(
				'label'   => __( 'Media files', 'fresh-install-setup' ),
				'items'   => self::post_titles( 'attachment' ),
				'checked' => true,
				'cap'     => 'delete_others_posts',
			),
			'comments' => array(
				'label'   => __( 'Comments', 'fresh-install-setup' ),
				'items'   => self::comment_titles(),
				'checked' => true,
				'cap'     => 'moderate_comments',
			),
			'themes'   => array(
				'label'   => __( 'Inactive themes (the active theme, its parent and themes in your list are kept)', 'fresh-install-setup' ),
				'items'   => self::removable_themes(),
				'checked' => true,
				'cap'     => 'delete_themes',
			),
			'plugins'  => array(
				'label'   => __( 'Inactive default plugins (Hello Dolly, Akismet)', 'fresh-install-setup' ),
				'items'   => self::removable_plugins(),
				'checked' => false,
				'cap'     => 'delete_plugins',
			),
		);

		/**
		 * Filters the cleanup groups shown in the preview.
		 *
		 * @param array $groups Cleanup groups.
		 */
		return apply_filters( 'fresh_setup_cleanup_plan', $groups );
	}

	/**
	 * Whether the site looks like a fresh install.
	 *
	 * @param array $plan Result of plan().
	 * @return bool
	 */
	public static function looks_fresh( array $plan ) {
		$count = 0;
		foreach ( array( 'posts', 'pages', 'media' ) as $key ) {
			$count += isset( $plan[ $key ] ) ? count( $plan[ $key ]['items'] ) : 0;
		}
		return $count <= self::FRESH_LIMIT;
	}

	/**
	 * Removes the selected groups. Items are recomputed here, never taken from the request.
	 *
	 * @param string[] $selected Group keys.
	 * @return array[] Log entries.
	 */
	public static function run( array $selected ) {
		$plan = self::plan();
		$log  = array();

		foreach ( $selected as $key ) {
			if ( ! isset( $plan[ $key ] ) ) {
				continue;
			}
			$group = $plan[ $key ];

			if ( ! current_user_can( $group['cap'] ) ) {
				/* translators: %s: group name. */
				$log[] = Fresh_Setup_Installer::entry( 'error', sprintf( __( 'Skipped %s: you are not allowed to delete these.', 'fresh-install-setup' ), $group['label'] ) );
				continue;
			}
			if ( empty( $group['items'] ) ) {
				continue;
			}

			$removed = 0;
			$failed  = 0;

			foreach ( array_keys( $group['items'] ) as $id ) {
				if ( self::remove( $key, $id ) ) {
					++$removed;
				} else {
					++$failed;
				}
			}

			if ( $removed ) {
				/* translators: 1: number of items, 2: group name. */
				$log[] = Fresh_Setup_Installer::entry( 'success', sprintf( __( 'Removed %1$d from %2$s.', 'fresh-install-setup' ), $removed, $group['label'] ) );
			}
			if ( $failed ) {
				/* translators: 1: number of items, 2: group name. */
				$log[] = Fresh_Setup_Installer::entry( 'error', sprintf( __( 'Could not remove %1$d from %2$s.', 'fresh-install-setup' ), $failed, $group['label'] ) );
			}
		}

		if ( in_array( 'pages', $selected, true ) ) {
			self::reset_page_options();
		}

		if ( empty( $log ) ) {
			$log[] = Fresh_Setup_Installer::entry( 'info', __( 'Nothing to remove.', 'fresh-install-setup' ) );
		}

		return $log;
	}

	/**
	 * Removes one item.
	 *
	 * @param string     $group Group key.
	 * @param int|string $id    Item ID, theme stylesheet or plugin file.
	 * @return bool
	 */
	private static function remove( $group, $id ) {
		switch ( $group ) {
			case 'posts':
			case 'pages':
				// Already gone counts as removed.
				return ! get_post( (int) $id ) || (bool) wp_delete_post( (int) $id, true );
			case 'media':
				return ! get_post( (int) $id ) || (bool) wp_delete_attachment( (int) $id, true );
			case 'comments':
				// Deleting a post also deletes its comments.
				return ! get_comment( (int) $id ) || (bool) wp_delete_comment( (int) $id, true );
			case 'themes':
				$result = delete_theme( (string) $id );
				return true === $result;
			case 'plugins':
				$result = delete_plugins( array( (string) $id ) );
				return true === $result;
		}

		/**
		 * Removes an item of a custom cleanup group added with the fresh_setup_cleanup_plan filter.
		 *
		 * @param bool       $removed Whether the item was removed.
		 * @param string     $group   Group key.
		 * @param int|string $id      Item ID.
		 */
		return (bool) apply_filters( 'fresh_setup_cleanup_remove_item', false, $group, $id );
	}

	/**
	 * After pages are removed, stop options from pointing at pages that no longer exist.
	 */
	private static function reset_page_options() {
		foreach ( array( 'wp_page_for_privacy_policy', 'page_on_front', 'page_for_posts' ) as $option ) {
			$page_id = (int) get_option( $option );
			if ( $page_id && ! get_post( $page_id ) ) {
				update_option( $option, 0 );
			}
		}
		if ( 'page' === get_option( 'show_on_front' ) && ! (int) get_option( 'page_on_front' ) ) {
			update_option( 'show_on_front', 'posts' );
		}
	}

	/**
	 * Titles of all posts of a type, keyed by ID.
	 *
	 * @param string $post_type Post type.
	 * @return array<int, string>
	 */
	private static function post_titles( $post_type ) {
		$ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => self::$statuses,
				'numberposts'      => self::BATCH,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$titles = array();
		foreach ( $ids as $id ) {
			$title         = get_the_title( $id );
			$titles[ $id ] = '' !== $title ? $title : sprintf( '#%d', $id );
		}
		return $titles;
	}

	/**
	 * All comments, including spam and trash, keyed by ID.
	 *
	 * @return array<int, string>
	 */
	private static function comment_titles() {
		$comments = get_comments(
			array(
				'status' => 'any',
				'number' => self::BATCH,
				'type'   => 'all',
			)
		);

		$titles = array();
		foreach ( $comments as $comment ) {
			/* translators: 1: comment author, 2: post title. */
			$titles[ (int) $comment->comment_ID ] = sprintf( __( '%1$s on "%2$s"', 'fresh-install-setup' ), $comment->comment_author, get_the_title( (int) $comment->comment_post_ID ) );
		}
		return $titles;
	}

	/**
	 * Installed themes that are safe to delete, keyed by stylesheet.
	 *
	 * @return array<string, string>
	 */
	private static function removable_themes() {
		$keep = array_merge( array( get_stylesheet(), get_template() ), Fresh_Setup_Packages::theme_slugs() );

		$themes = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			if ( ! in_array( $stylesheet, $keep, true ) ) {
				$themes[ $stylesheet ] = $theme->get( 'Name' );
			}
		}
		return $themes;
	}

	/**
	 * Default plugins that are installed and inactive, keyed by plugin file.
	 *
	 * @return array<string, string>
	 */
	private static function removable_plugins() {
		$defaults = array( 'hello.php', 'hello-dolly/hello.php', 'akismet/akismet.php' );
		$all      = get_plugins();

		$plugins = array();
		foreach ( $defaults as $file ) {
			if ( isset( $all[ $file ] ) && ! is_plugin_active( $file ) ) {
				$plugins[ $file ] = $all[ $file ]['Name'];
			}
		}
		return $plugins;
	}
}
