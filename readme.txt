=== OnlySearch ===
Contributors: onlysearch
Tags: woocommerce, search, product search, instant search, ajax search
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free, instant WooCommerce product search. The catalog is indexed into a small static file and searched in the browser: no server request per keystroke.

== Description ==

Most search plugins ask your server for results on every keystroke. On shared hosting each of those requests takes seconds.

OnlySearch builds a small JSON index of your products, about 20 KB per 100 products. The visitor's browser downloads it once, and then results appear instantly while typing.

* Magnifier icon (full screen on phones) or an always-visible search bar.
* Ignores accents and case. Accepts words in any order, partial words and plurals.
* Searches name, SKU, GTIN and category.
* Shows photo, price, sale price and an "Out of stock" label. Out-of-stock products can go last, be mixed in or be hidden.
* The index updates by itself when products change, and every hour as a safety net.
* Works with page caches such as LiteSpeed and WP Rocket.
* Keyboard and screen reader friendly.
* No jQuery, no external services, no paid add-ons.

== Installation ==

1. Upload and activate the plugin. WooCommerce is required.
2. Add the shortcode `[onlysearch]` (icon) or `[onlysearch layout="bar"]` (bar) wherever you want the search.
3. Optional: adjust colors and texts in WooCommerce → OnlySearch.

== Changelog ==

= 0.1.1 =
* Fix: theme button styles (e.g. a black square submit button) no longer override the search buttons.

= 0.1.0 =
* First version.
