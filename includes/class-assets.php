<?php
/**
 * Frontend assets.
 *
 * Earlier versions only enqueued the stylesheet when a menu was rendered.
 * That fails whenever the menu is output after wp_head has already run —
 * which is exactly what happens inside Breakdance, Elementor templates and
 * most shortcode contexts. The result was an unstyled bullet list.
 *
 * The stylesheet is now enqueued normally on every front-end page, with a
 * direct-print fallback for the cases where even that is too late.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Assets
 */
class SEOMAUME_Assets {

	/**
	 * Menus rendered on this request.
	 *
	 * @var int[]
	 */
	private static $used = array();

	/**
	 * Has the fallback <link> already been printed?
	 *
	 * @var bool
	 */
	private static $printed_fallback = false;

	/**
	 * Menus whose variables have already been printed on this request.
	 *
	 * @var bool[]
	 */
	private static $css_printed = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );

		// Performance plugins may delay, merge or strip scripts and styles. The
		// menu is navigation — it has to work on the first paint.
		add_filter( 'script_loader_tag', array( __CLASS__, 'keep_script' ), 10, 2 );
		add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'keep_inline_script' ) );
		add_filter( 'style_loader_tag', array( __CLASS__, 'keep_style' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'attach_menu_css' ), 6 );
		add_action( 'wp_footer', array( __CLASS__, 'inline_css' ), 5 );

		// Builders render their canvas through their own request lifecycle.
		add_action( 'elementor/frontend/after_enqueue_styles', array( __CLASS__, 'enqueue' ) );
		add_action( 'breakdance_enqueue_frontend_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Register and enqueue.
	 *
	 * The CSS is one small cached file, so loading it site-wide costs far less
	 * than the class of bug that conditional loading kept producing. Sites that
	 * really want it conditional can filter it off.
	 */
	/**
	 * Attach the variables of the page's menus to the stylesheet.
	 *
	 * These used to be echoed as a <style> tag beside the markup, because a
	 * menu rendered after the head cannot enqueue anything. The directory asks
	 * for wp_add_inline_style instead, and the rules here are the ones that
	 * show a hamburger before the script runs — they cannot wait for the
	 * footer. So the menus are resolved up front: a site has a handful, each
	 * costs a few hundred bytes, and their CSS is cached.
	 */
	public static function attach_menu_css() {
		if ( ! wp_style_is( 'seomaume', 'enqueued' ) ) {
			return;
		}

		// A page cannot know which menus it will render before it renders
		// them, so the ones a site has are attached up front. That is only
		// reasonable while there are a few: beyond this, the rest arrive with
		// the menu itself rather than weighing down every page. And only the
		// ones pages really show: a backup's CSS has no business in a shop.
		$menus = get_posts(
			array(
				'post_type'              => 'seomaume_menu',
				'post_status'            => 'publish',
				'numberposts'            => 4,
				'post__in'               => SEOMAUME_Refresh::menus_in_use(),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $menus as $menu_id ) {
			if ( isset( self::$css_printed[ $menu_id ] ) ) {
				continue;
			}

			$css = self::menu_css( $menu_id );

			if ( '' === $css ) {
				continue;
			}

			self::$css_printed[ $menu_id ] = true;

			wp_add_inline_style( 'seomaume', $css );
		}
	}

	public static function enqueue() {
		if ( ! wp_style_is( 'seomaume', 'registered' ) ) {
			// The minified files are built from the readable ones beside them.
			$min = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

			wp_register_style( 'seomaume', SEOMAUME_URL . 'assets/css/frontend' . $min . '.css', array(), SEOMAUME_VERSION );
			wp_register_script( 'seomaume', SEOMAUME_URL . 'assets/js/frontend' . $min . '.js', array(), SEOMAUME_VERSION, true );

			// The back label is written by the script, so it needs translating
			// the same way every other visitor-facing string does.
			wp_localize_script(
				'seomaume',
				'SEOMAUMEi18n',
				array( 'back' => __( 'Back', 'seomedseb-auto-mega-menu' ) )
			);
		}

		/**
		 * Filter whether the frontend assets load on this page.
		 *
		 * @param bool $load Load assets.
		 */
		if ( ! apply_filters( 'seomaume_load_assets', true ) ) {
			return;
		}

		wp_enqueue_style( 'seomaume' );
		wp_enqueue_script( 'seomaume' );
	}

	/**
	 * The attributes that tell performance plugins to leave an asset alone.
	 *
	 * The menu is printed once and moved into whichever header the theme shows,
	 * which takes the script. On a live shop NitroPack held every script back
	 * until the visitor first touched the page, so on a phone the menu sat in
	 * the hidden desktop header and the mobile header had no hamburger at all
	 * until the visitor scrolled — or reloaded. The same plugin had merged the
	 * stylesheet into its own bundle, where rules for classes the script adds
	 * are at risk of being judged unused.
	 *
	 * Each of these is the documented opt-out of one plugin: nitro-exclude for
	 * NitroPack, data-no-optimize and data-no-defer for LiteSpeed, nowprocket
	 * for WP Rocket's delay, data-cfasync for Cloudflare's Rocket Loader. The
	 * cost is that these few kilobytes are not deferred; the menu appears on
	 * the first paint instead of the first touch.
	 *
	 * @return array
	 */
	public static function keep_attributes() {
		/**
		 * Filter the opt-out attributes put on the menu's assets.
		 *
		 * Return an empty array to let performance plugins handle them.
		 *
		 * @param array $attributes Attribute name => value (true for bare).
		 */
		return (array) apply_filters(
			'seomaume_asset_attributes',
			array(
				'nitro-exclude'    => true,
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
				'nowprocket'       => true,
				'data-cfasync'     => 'false',
			)
		);
	}

	/**
	 * The same attributes, as a string for a tag.
	 *
	 * @return string
	 */
	private static function keep_attribute_string() {
		$out = '';

		foreach ( self::keep_attributes() as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9_-]/i', '', (string) $name );

			if ( '' === $name ) {
				continue;
			}

			$out .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( $value ) . '"';
		}

		return $out;
	}

	/**
	 * Mark the menu's script.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function keep_script( $tag, $handle ) {
		if ( 'seomaume' !== $handle ) {
			return $tag;
		}

		return preg_replace( '/<script\b/i', '<script' . self::keep_attribute_string(), $tag );
	}

	/**
	 * Mark the menu's inline script too — the translated "Back" lives there,
	 * and a script that runs while its strings are held back says "Back" in
	 * English.
	 *
	 * @param array $attributes Attributes.
	 * @return array
	 */
	public static function keep_inline_script( $attributes ) {
		// WordPress names a script's inline blocks after its handle:
		// seomaume-js-extra (the localised strings), -before and -after. The
		// handle used to be "mmf"; after the rename this still looked for
		// "mmf-js", matched nothing, and NitroPack deferred the menu's strings
		// while the menu script itself ran at once — measured on a live shop.
		if ( empty( $attributes['id'] ) || 0 !== strpos( $attributes['id'], 'seomaume-js' ) ) {
			return $attributes;
		}

		return array_merge( $attributes, self::keep_attributes() );
	}

	/**
	 * Mark the menu's stylesheet.
	 *
	 * @param string $tag    Link tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function keep_style( $tag, $handle ) {
		if ( 'seomaume' !== $handle && 'seomaume-inline' !== $handle ) {
			return $tag;
		}

		if ( 'seomaume-inline' === $handle ) {
			return preg_replace( '/<style\b/i', '<style' . self::keep_attribute_string(), $tag );
		}

		return preg_replace( '/<link\b/i', '<link' . self::keep_attribute_string(), $tag );
	}

	/**
	 * Flag a menu as used, and make absolutely sure the CSS reaches the page.
	 *
	 * @param int $menu_id Menu id.
	 */
	public static function mark_used( $menu_id ) {
		self::$used[ $menu_id ] = $menu_id;

		self::enqueue();

		// If the head has already been sent, an enqueue is a no-op. Print the
		// tag inline instead — invalid nesting, but a rendered menu beats a
		// valid document with no styling.
		// Only print the fallback if the normal enqueue really did miss; on the
		// preview page both paths ran and the script ended up in the document
		// twice.
		if ( did_action( 'wp_head' ) && ! wp_style_is( 'seomaume', 'done' ) && ! wp_style_is( 'seomaume', 'enqueued' ) && ! self::$printed_fallback ) {
			self::$printed_fallback = true;

			// Enqueue rather than printing a raw tag: WordPress still emits
			// late styles in the footer, and this keeps dependency and version
			// handling in one place.
			wp_enqueue_style( 'seomaume' );
			wp_print_styles( 'seomaume' );
		}
	}

	/**
	 * One menu's variables as a style block, the first time it is asked for.
	 *
	 * The settings a person chooses — alignment, letter case, colours — live
	 * in these variables, not in the stylesheet. They used to be printed on
	 * wp_footer, which meant the menu only looked right when the whole page
	 * lifecycle ran around it. Inside a page builder's canvas it does not: the
	 * shortcode is rendered, the footer style never reaches the element, and
	 * the menu falls back to stylesheet defaults. Left aligned, no capitals,
	 * default colours — every setting apparently ignored.
	 *
	 * So the variables travel with the markup instead. Returned once per menu
	 * per request, because a menu placed in three headers should not print its
	 * variables three times.
	 *
	 * @param int $menu_id Menu id.
	 * @return string Style block, or '' if already emitted.
	 */
	public static function menu_css_block( $menu_id ) {
		$menu_id = (int) $menu_id;

		if ( isset( self::$css_printed[ $menu_id ] ) ) {
			return '';
		}

		$css = self::menu_css( $menu_id );

		if ( '' === $css ) {
			return '';
		}

		self::$css_printed[ $menu_id ] = true;

		// A menu that appears after the head — a shortcode in a late template,
		// a builder canvas — hands its CSS to a handle of its own instead of
		// printing a tag. WordPress prints it with the other footer styles.
		self::register_inline_handle();
		wp_add_inline_style( 'seomaume-inline', $css );

		return '';
	}

	/**
	 * Print the CSS variables for the menus used on this page.
	 */
	public static function inline_css() {
		if ( ! self::$used ) {
			return;
		}

		$css = '';

		foreach ( self::$used as $menu_id ) {
			// Anything already carried by its own markup is not repeated here.
			if ( isset( self::$css_printed[ $menu_id ] ) ) {
				continue;
			}

			self::$css_printed[ $menu_id ] = true;
			$css                          .= self::menu_css( $menu_id );
		}

		if ( $css ) {
			self::register_inline_handle();
			wp_add_inline_style( 'seomaume-inline', $css );
		}
	}

	/**
	 * Hand a block of CSS to WordPress for this page.
	 *
	 * The way in for integrations that render a menu outside the usual
	 * lifecycle — a builder's canvas, say — so that none of them has to build
	 * a style tag of its own.
	 *
	 * @param string $css CSS.
	 */
	public static function add_inline_css( $css ) {
		if ( '' === trim( (string) $css ) ) {
			return;
		}

		self::enqueue();
		self::register_inline_handle();

		wp_add_inline_style( 'seomaume-inline', $css );
		self::print_if_too_late();
	}

	/**
	 * Print what has been queued, when there is no later moment to print it.
	 *
	 * An enqueue is a promise that WordPress will print the thing at the right
	 * time. A menu rendered after the footer has gone out, or inside a builder
	 * canvas returned over AJAX, has no such moment: the promise would simply
	 * never be kept, and the menu would arrive without its variables and
	 * without its script. WordPress prints it here instead — through the same
	 * API, so dependencies, versions and the attributes that keep performance
	 * plugins off it are all still applied.
	 */
	private static function print_if_too_late() {
		$page_is_written = did_action( 'wp_print_footer_scripts' ) || ! did_action( 'wp_head' );

		if ( ! $page_is_written ) {
			return;
		}

		if ( wp_style_is( 'seomaume-inline', 'enqueued' ) ) {
			wp_print_styles( 'seomaume-inline' );
		}

		if ( wp_style_is( 'seomaume', 'enqueued' ) ) {
			wp_print_styles( 'seomaume' );
		}

		if ( wp_script_is( 'seomaume', 'enqueued' ) ) {
			wp_print_scripts( 'seomaume' );
		}
	}

	/**
	 * Start the menus inside a builder canvas that has no page load of its own.
	 *
	 * A fixed line, never assembled from anything: it asks the menu script to
	 * initialise whatever it finds.
	 */
	public static function add_init_script() {
		self::enqueue();

		wp_add_inline_script( 'seomaume', 'window.mmfInit && window.mmfInit();' );
		self::print_if_too_late();
	}

	/**
	 * A style handle that carries nothing but the menus' own variables.
	 */
	private static function register_inline_handle() {
		if ( ! wp_style_is( 'seomaume-inline', 'registered' ) ) {
			wp_register_style( 'seomaume-inline', false, array(), SEOMAUME_VERSION );
		}

		if ( ! wp_style_is( 'seomaume-inline', 'enqueued' ) ) {
			wp_enqueue_style( 'seomaume-inline' );
		}
	}

	/**
	 * Cached CSS for one menu.
	 *
	 * @param int $menu_id Menu id.
	 * @return string
	 */
	public static function menu_css( $menu_id ) {
		// Keyed on the same token as the markup cache, which carries the plugin
		// version. Without it an update leaves yesterday's CSS in place for a
		// day: the fix ships, the file on disk is right, and nothing on the
		// page changes.
		$key    = 'seomaume_css_' . sanitize_key( SEOMAUME_Cache::version() ) . '_' . $menu_id;
		$cached = get_transient( $key );

		if ( false === $cached ) {
			$cached = SEOMAUME_Css::build( SEOMAUME_Data::get( $menu_id ) );
			set_transient( $key, $cached, DAY_IN_SECONDS );
		}

		return $cached;
	}
}
