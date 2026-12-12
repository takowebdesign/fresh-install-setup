=== Fresh Install Setup ===
Contributors: takowebdesign
Tags: setup, cleanup, starter, blocksy
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Removes the demo content from a fresh WordPress install and installs your standard theme and plugin stack.

== Description ==

Go to Tools > Fresh Install Setup.

Step 1 installs and activates:

* Blocksy theme and Blocksy Companion, SEOPress and Site Kit by Google, downloaded from WordPress.org.
* ACPT Pro, SEOPress PRO, Novamira and Novamira Pro, from zip files you download from each vendor. Choose the zips and click "Upload Plugins from Your PC" to install them all at once, or use a row's own button to install one at a time and come back for the rest later. Uploading a newer zip updates an installed copy.

Step 2 shows exactly what will be deleted, then permanently deletes the selected groups after you type DELETE:

* Posts, pages (including the draft Privacy Policy), media files and comments.
* Inactive themes. The active theme, its parent theme and Blocksy are always kept.
* Optional, off by default: the inactive Hello Dolly and Akismet plugins.

Developers can change the package list with the `fresh_setup_packages` filter and the cleanup groups with `fresh_setup_cleanup_plan`.

= Security =

* Only administrators can open the screen; every action also checks the specific capability (install_plugins, delete_themes and so on) and a nonce.
* What gets deleted is worked out again on the server, never taken from the form.
* Uploaded zips are checked and installed straight from PHP's temporary folder. They are never copied into the public uploads folder.
* No license keys or passwords are stored by this plugin.

= Updates =

The plugin updates from GitHub releases of takowebdesign/fresh-install-setup through the WordPress "Update URI" header, so updates show on Dashboard > Updates. The "Check for updates" link in the plugin's row on the Plugins screen checks right away. Publishing a release with a version tag (v1.2.3) is enough; attaching a zip is optional.

== Changelog ==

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
