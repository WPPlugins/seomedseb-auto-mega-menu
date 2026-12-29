=== SEOmedSEB Auto Mega Menu ===
Contributors: seomedseb
Tags: mega menu, woocommerce, navigation, menu, megamenu
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A mega menu that builds itself from your WooCommerce categories and keeps itself up to date.

== Description ==

SEOmedSEB Auto Mega Menu builds your navigation from the categories you already have. Point a menu item at a product category and the panel fills itself with that category's sub-categories, their images and their links. Add a category in WooCommerce and it appears in the menu on its own. Rename one and the menu follows.

The panel works out its own shape. Two sub-categories give two columns, not four with gaps. Many short lists spread wide; a few long ones go taller instead. Columns pack rather than lining up in rows, so a short category never leaves a hole beneath it.

= Built for real shops =

* Panels fill from WooCommerce categories and stay current
* Category thumbnails are used automatically, with a per-item override or none at all
* Coloured badges ("POPULAR", "SALE") on any item, with your own text and colours
* A "See all 18" link when a list is capped, so nothing is silently hidden
* Panels never grow past the screen: they scroll, with a soft edge marking there is more

= Designed, not just configured =

Over 230 style settings across 20 areas, each available globally, per area, per item, and per breakpoint. Set a typeface and colour once under Global typography and the whole menu follows.

Seven hamburger animations, nine arrow shapes, four panel layouts, seven opening animations, and four mobile opening effects.

= Mobile is its own design, not a squeezed desktop =

The drawer opens full width with your shop logo. Tapping a category opens the level below rather than navigating away, so sub-categories are reachable on a phone. The default pattern is hybrid: the first tap moves to a screen for that department, and everything inside opens in place.

= Accessible =

Full keyboard navigation, a focus trap in the mobile drawer, correct ARIA state, visible focus rings for keyboard users only, and 44px touch targets. Touch devices are handled properly: the first tap opens, the second follows the link.

= Works with your builder =

Shortcode, Gutenberg block, Elementor widget, a Breakdance element, or by taking over one of your theme's menu locations. Menus export and import between sites, matching categories by slug rather than by database id.

== Installation ==

1. Upload the folder to `/wp-content/plugins/`
2. Activate the plugin
3. Open **SEOmedSEB Auto Mega Menu** in wp-admin and press **Build menu automatically**

Built and maintained by SEOmedSEB.

== Frequently Asked Questions ==

= Do I have to rebuild the menu when I add a category? =

No. Panels store a rule, not a copy. New sub-categories appear on their own.

= Can I still arrange things by hand? =

Yes. A curated menu tree always wins over the raw category tree, and any panel can be built entirely by hand from blocks instead.

= Does it slow the site down? =

Menus are rendered server side and cached per menu and language. The cache clears when a category changes, and only clears on product changes if a menu actually shows product data.

== Screenshots ==

1. A panel built from WooCommerce categories, with their own images and badges
2. Category images and badges, close up
3. The builder: menu items, the groups of a mega panel, and the design panel
4. The live preview: your own front page inside the builder
5. The mobile drawer, with the hamburger left in view as the cross that closes it

== Changelog ==

= 1.2.1 =
* Fixed: the page could be scrolled sideways while the menu was closed. A closed panel was invisible but still took up room, so a full-width one reached past the edge by half a scrollbar, and a fixed-width one near the right side by much more. Closed panels are no longer laid out at all.
* Fixed: a bar set to full screen width was wider than the page by the width of the scrollbar.

= 1.2.0 =
* New: "Load panels: from a separate file" in the menu's settings. The page then carries the bar and a plain list of links, and the finished panels are fetched from one static file once the page is done, or the moment someone reaches for the menu. Off by default; nothing changes until you choose it.
* New: with that setting on, a category added, moved or renamed inside a panel updates the file and nothing else. The page cache is left alone, because no cached page has changed.
* New: with that setting on, thumbnails are cut to the size they are shown and saved as WebP, in the background.
* Without JavaScript, or when the file cannot be fetched, the plain links are there: the menu still leads everywhere, and crawlers read the same links.
* Changed: the stylesheet and script are minified, less than half the size to download. The readable sources are included and are used when SCRIPT_DEBUG is on.
* Changed: a menu no page shows, such as a backup, no longer adds its CSS to every page or causes a page cache refresh when it is edited.
* Fixed: Escape closed an open panel and it opened again at once.
* Fixed: a page view landing in the middle of a save could keep the old menu for up to a day.

= 1.1.0 =
* Changed: a menu change no longer purges the NitroPack cache. NitroPack is now invalidated instead, so visitors keep getting the optimised pages while the new ones are built in the background, and no rebuild of the whole site starts at once.
* Changed: changes are collected for 10 minutes and sent to the page caches as one refresh. Creating twenty categories in a row is one refresh, not twenty.
* Changed: the page caches are only told when the menu visitors see has actually changed. A save that changes nothing visible, or a plugin update that leaves the markup as it was, sends nothing.
* Changed: if the installed NitroPack cannot invalidate, it is not called at all, rather than purged.
* New: a page cache log on the plugin's admin page shows the last 20 checks, what triggered them and what was sent.
* New: the seomaume_refresh_delay and seomaume_refresh_page_caches filters.

= 1.0.11 =
* Tested with WordPress 7.2.
* Fixed: a menu placed in a content column narrower than the breakpoint (for example the page content of Twenty Twenty-Five) switched between the bar and the hamburger many times a second and could not be used. It now settles on one, the same one every time. Menus that were already steady look and behave exactly as before.

= 1.0.10 =
* Each top-level item can now have its own text colour and background for the current page, set in the item's own design panel next to the hover colours.
* An item with its own text colour or background keeps them on its own page, instead of taking the menu-wide accent colour. A campaign or sale item styled as a coloured button no longer turns, say, orange on its own page. A current-page colour set on the item still wins.

= 1.0.9 =
* First public release.
* The menu builds itself from your WooCommerce categories: point a menu item at a category and the panel fills with its sub-categories, their images and their links, and follows along as you add or rename them. Without WooCommerce it builds from ordinary categories.
* The panel works out its own shape — two sub-categories give two columns, not four with gaps — and columns pack instead of lining up ragged.
* A builder for everything else: rows and columns by hand, badges, icons, images per link, custom headings, and a design panel for type, colour, spacing and breakpoints.
* A mobile drawer with drill-down panels, its own group order, and motion you can set: how it arrives, how fast, and how softly.
* One picture per group, if you prefer that to a picture on every category — from the category the heading points at, from the group's own first category, or one you choose.
* Images are fetched when their panel is opened, not on page load, and at the size they are shown: a 44px thumbnail fetches a 150px file on a Retina screen and a 64px file on a standard one.
* Works with the block editor, a shortcode, Elementor and Breakdance, and keeps NitroPack, WP Rocket, LiteSpeed, W3TC and WP Super Cache up to date when a menu changes, with one deferred refresh and only when the menu visitors see has changed.

== Upgrade Notice ==

= 1.2.1 =
Fixes a sideways scrollbar on pages with the menu, most visible on Windows.
