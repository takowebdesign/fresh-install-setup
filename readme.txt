=== Fresh Install Setup ===
Contributors: takowebdesign
Tags: setup, cleanup, starter, blocksy
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.6.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Removes the demo content from a fresh WordPress install and installs your standard theme and plugin stack.

== Description ==

Go to Tools > Fresh Install Setup.

Step 1 installs and activates themes and plugins:

* From WordPress.org: search for plugins or themes and add them to a list. The list starts with Blocksy, Blocksy Companion, SEOPress and Site Kit by Google, and you can save your own list as the default. Items install one at a time, so the list can be any length.
* From your PC: choose one or more theme or plugin zips, for example ACPT Pro, SEOPress PRO, Novamira and Novamira Pro, and click "Upload Plugins from Your PC". Each zip installs in its own request; theme zips are recognised automatically. Uploading a newer zip updates an installed copy. Enter license keys in each Pro plugin's own License screen afterwards.

Step 2 shows exactly what will be deleted, then permanently deletes the selected groups after you type DELETE:

* Posts, pages (including the draft Privacy Policy), media files and comments.
* Inactive themes. The active theme, its parent theme and themes in your list are always kept.
* Optional, off by default: the inactive Hello Dolly and Akismet plugins.

Step 3 applies common settings for a new site: comments, pingbacks and trackbacks off for new and existing content, avatars off, post name permalinks, an empty tagline and, optionally, asking search engines not to index the site while you build it. These are normal WordPress settings, so they stay after the plugin is removed.

Developers can change the starting list with the `fresh_setup_default_list` filter, the License-screen links with `fresh_setup_known_products`, and the cleanup groups with `fresh_setup_cleanup_plan`.

= Security =

* Only administrators can open the screen; every action also checks the specific capability (install_plugins, delete_themes and so on) and a nonce.
* What gets deleted is worked out again on the server, never taken from the form.
* Uploaded zips are checked and installed straight from PHP's temporary folder. They are never copied into the public uploads folder.
* No license keys or passwords are stored by this plugin.

= Updates =

The plugin updates from GitHub releases of takowebdesign/fresh-install-setup through the WordPress "Update URI" header, so updates show on Dashboard > Updates. The "Check for updates" link in the plugin's row on the Plugins screen checks right away. Publishing a release with a version tag (v1.2.3) is enough; attaching a zip is optional.

== Changelog ==

= 0.6.1 =
* Plugin icon on the Plugins and Updates screens.

= 0.6.0 =
* New step 3, Site settings: turn off comments and avatars, set post name permalinks, clear the tagline and more.

= 0.5.1 =
* Removed the fixed "Get your zips" links, since the paid plugins vary from site to site.

= 0.5.0 =
* Search WordPress.org for any plugin or theme and build your own install list; save it as your default.
* Items install one at a time with progress, so there is no limit on how many.
* Upload any number of theme or plugin zips at once; theme zips are detected automatically.
* Fixed: a failed install could end in a PHP error instead of showing the reason.

= 0.4.0 =
* New "Check for updates" link on the Plugins screen checks GitHub right away.

= 0.3.0 =
* New "Upload Plugins from Your PC" button installs all chosen zips at once.

= 0.2.0 =
* Each paid package now has its own upload button, so packages can be installed one at a time, in any order, on later visits.
* Fixed: uploads failed with "Invalid upload" on Windows servers (for example Local on Windows).

= 0.1.1 =
* Updates now work without an attached zip: GitHub's source zip is used and its folder renamed.

= 0.1.0 =
* First version.
