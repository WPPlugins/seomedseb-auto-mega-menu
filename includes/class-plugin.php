<?php
/**
 * Plugin bootstrap / service container.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Plugin
 */
final class SEOMAUME_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SEOMAUME_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return SEOMAUME_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// No load_plugin_textdomain() call: since WordPress 4.6 translations for
		// a plugin hosted on WordPress.org load automatically from the plugin
		// slug, and calling it is discouraged. The bundled /languages files are
		// still picked up for installs outside the directory.

		// Before anything reads the menus: a site updating from the old
		// three-letter names still has them under those names.
		SEOMAUME_Upgrade::init();

		SEOMAUME_Post_Type::init();
		SEOMAUME_Rest::init();
		SEOMAUME_Assets::init();
		SEOMAUME_Cache::init();
		SEOMAUME_Preview::init();
		SEOMAUME_Locations::init();

		if ( is_admin() ) {
			SEOMAUME_Admin::init();
		}

		add_action( 'elementor/widgets/register', array( $this, 'register_elementor' ) );
		add_action( 'init', array( $this, 'register_breakdance' ), 20 );
	}

	/**
	 * Register the Elementor widget when Elementor is present.
	 *
	 * @param \Elementor\Widgets_Manager $manager Widget manager.
	 */
	public function register_elementor( $manager ) {
		require_once SEOMAUME_PATH . 'integrations/elementor/class-elementor-widget.php';
		$manager->register( new SEOMAUME_Elementor_Widget() );
	}

	/**
	 * Register the Breakdance element when Breakdance is present.
	 */
	public function register_breakdance() {
		if ( ! function_exists( '\Breakdance\ElementStudio\registerElement' ) && ! class_exists( '\Breakdance\Elements\Element' ) ) {
			return;
		}
		require_once SEOMAUME_PATH . 'integrations/breakdance/element.php';
	}
}
