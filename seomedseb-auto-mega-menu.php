<?php
/**
 * Plugin Name:       SEOmedSEB Auto Mega Menu
 * Description:       A mega menu that builds itself from WooCommerce. Categories, images and icons are pulled in automatically and stay up to date, with full styling and breakpoint control.
 * Version:           1.2.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            SEOmedSEB
 * Author URI:        https://profiles.wordpress.org/seomedseb/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seomedseb-auto-mega-menu
 * Domain Path:       /languages
 *
 * @package MegaMenuForge
 *
 * Changes in 1.2.1
 * - Fixed: closed panels made the page wider than the window. They are now off
 *   the page until they open, and the bar and panels use the measured width.
 *
 * Changes in 1.2.0
 * - Optional: a menu's panels are kept in one static file (SEOMAUME_Panels).
 *   The page carries the bar and a plain list of links.
 * - Optional with it: small WebP thumbnails (SEOMAUME_Thumbs).
 * - Minified frontend files; the readable sources are beside them.
 * - A menu no page shows no longer costs CSS or page cache refreshes.
 * - Fixed: Escape reopened the panel it closed. Fixed: a page view during a
 *   save could keep the old menu.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Refuse to load rather than crash.
 *
 * Two situations used to produce a fatal error on activation: an older build
 * of this plugin still being active (duplicate class declarations), and a host
 * running an unsupported PHP version. Both now show a notice instead.
 */
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p><strong>SEOmedSEB Auto Mega Menu:</strong> requires PHP 7.4 or newer. This server runs PHP ' . esc_html( PHP_VERSION ) . '.</p></div>';
		}
	);
	return;
}

/*
 * An earlier build of this plugin — "Auto Mega Menu", in a folder of its own
 * and with the class names AMM_ — may still be active. The two must not run
 * side by side: both would register the menu and neither would work.
 *
 * Only the site owner switches plugins on or off. So while the older build is
 * active this one does nothing but say so, with a link to the Plugins screen;
 * once it has been deactivated, this one starts and moves its menus across.
 */
if ( class_exists( 'AMM_Plugin' ) || class_exists( 'MMF_Plugin' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'SEOmedSEB Auto Mega Menu is waiting: an earlier build, "Auto Mega Menu", is still active. Deactivate it and this plugin takes over, bringing your menus and settings with it.', 'seomedseb-auto-mega-menu' ),
				esc_url( admin_url( 'plugins.php' ) ),
				esc_html__( 'Go to Plugins', 'seomedseb-auto-mega-menu' )
			);
		}
	);

	return;
}

if ( class_exists( 'SEOMAUME_Plugin' ) ) {
	// A second copy of this same build; the first one already runs.
	return;
}

define( 'SEOMAUME_VERSION', '1.2.1' );
define( 'SEOMAUME_FILE', __FILE__ );
define( 'SEOMAUME_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEOMAUME_URL', plugin_dir_url( __FILE__ ) );

/**
 * Very small PSR-4-ish autoloader for the MMF_ prefixed classes.
 */
spl_autoload_register(
	function ( $class ) {
		if ( strpos( $class, 'SEOMAUME_' ) !== 0 ) {
			return;
		}
		// The prefix's own length, not a number that quietly stops matching it.
		$slug = strtolower( str_replace( '_', '-', substr( $class, strlen( 'SEOMAUME_' ) ) ) );
		$candidates = array(
			SEOMAUME_PATH . 'includes/class-' . $slug . '.php',
			SEOMAUME_PATH . 'integrations/elementor/class-' . $slug . '.php',
			SEOMAUME_PATH . 'integrations/breakdance/class-' . $slug . '.php',
		);
		foreach ( $candidates as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
);

require_once SEOMAUME_PATH . 'integrations/shortcode.php';
require_once SEOMAUME_PATH . 'integrations/block/block.php';

/**
 * Boot the plugin.
 *
 * @return SEOMAUME_Plugin
 */
function seomaume() {
	return SEOMAUME_Plugin::instance();
}
add_action( 'plugins_loaded', 'seomaume', 5 );

register_activation_hook(
	__FILE__,
	function () {
		SEOMAUME_Post_Type::register();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		// A refresh left scheduled would fire against a plugin that is off.
		SEOMAUME_Refresh::unschedule();
		flush_rewrite_rules();
	}
);
