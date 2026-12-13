=== IntellectSight PHP Compatibility Scanner ===
Contributors: intellectsight
Tags: php, php 8, compatibility, upgrade, deprecated
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find out which plugins and themes will break before your host upgrades PHP. Checks PHP 7.4 to 8.5, in batches that never time out.

== Description ==

Hosts keep moving sites to newer PHP versions. When an old plugin calls a function that PHP removed, your site shows a fatal error, often the moment the upgrade happens.

**IntellectSight PHP Compatibility Scanner** reads the code of your plugins and themes and tells you, before the upgrade, what will break and what only needs updating later.

= What it finds =

* **Fatal problems**: functions removed from PHP (create_function, each, mysql_*, ereg, mcrypt_*, money_format, get_magic_quotes_gpc and more), curly brace offsets like `$str{0}`, the `(real)` and `(unset)` casts, a global `__autoload()`.
* **Deprecation notices** up to PHP 8.5: implicitly nullable parameters (PHP 8.4), `"${var}"` strings (8.2), strftime and utf8_encode (8.1/8.2), `get_class()` without arguments (8.3), `E_STRICT` and `E_USER_ERROR` in trigger_error (8.4), backticks, `(integer)`/`(boolean)` casts, `curl_close()` and `imagedestroy()` (8.5) and more.
* **Fewer false alarms**: when a plugin brings its own copy of a removed function (a polyfill), or checks `function_exists()` before calling it, the scanner knows and does not report a fatal error. Test folders are skipped.

= Why it is different =

* **Pick the PHP version** you are moving to: 7.4, 8.0, 8.1, 8.2, 8.3, 8.4 or 8.5.
* **Never times out**: files are scanned in small batches with a progress bar, so big plugins like WooCommerce are fine on shared hosting.
* **Clear results**: every plugin and theme is marked "Will break", "Deprecated code" or "Compatible", with the file, line and a suggested fix.
* **CSV export** to send to a developer or plugin author.
* **Warns when a plugin needs a newer PHP** than the one you selected.
* **Private**: reads the files on your own server with the PHP tokenizer. Code is never run and never sent anywhere. No account, no external requests.

Find it under **Tools → PHP Compatibility**.

= Good to know =

The scanner reads code without running it, so it cannot see everything. Code that only runs on old PHP versions behind a version check can still be listed, and problems that depend on the data a function receives at runtime are not detected. Use the report as a checklist, then test on a staging site before upgrading.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Go to **Tools → PHP Compatibility**, choose the PHP version and click **Scan now**.

== Pro add-on ==

[PHP Compatibility Scanner Pro](https://intellectsight.com/products/intellectsight-php-compatibility-scanner-pro) is a separate paid add-on that checks every PHP version at once, shows which version your site is ready for, runs scheduled scans and scans after every update, and sends alerts for new problems. Nothing in the free plugin is locked or limited.

== Frequently Asked Questions ==

= Does it slow down my site? =

No. It does nothing on the front end. The scan only runs when you click the button.

= What is the difference between "Will break" and "Deprecated code"? =

"Will break" means PHP will stop with a fatal error when that code runs. "Deprecated code" still works on that PHP version but writes notices to the log and has to be fixed before a later PHP release.

= Can I scan inactive plugins and themes? =

Yes. Active ones are selected by default; use "All" to select everything.

= Does it work on multisite? =

Yes. On multisite only network administrators can run the scan, because it reads the code of every plugin.

== Screenshots ==

1. Choose the PHP version to check and which plugins and themes to scan.
2. The report marks every plugin and theme as Will break, Deprecated code or Compatible.
3. Details show the file, the line and how to fix each problem.

== Changelog ==

= 1.0.1 =
* Added a link to the optional PHP Compatibility Scanner Pro add-on. The free plugin is unchanged and stays fully functional.

= 1.0.0 =
* First release.
