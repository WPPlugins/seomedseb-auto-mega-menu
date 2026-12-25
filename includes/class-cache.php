<?php
/**
 * Render cache.
 *
 * Auto panels are built from live queries, which is what keeps them in sync
 * with WooCommerce — but running those queries on every page view of a large
 * catalogue is not acceptable. The rendered HTML is therefore cached and
 * invalidated whenever anything it depends on changes.
 *
 * The cached HTML must be page-independent, which is why "current page"
 * highlighting is applied client-side rather than baked into the markup.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Cache
 */
class SEOMAUME_Cache {

	const GROUP         = 'seomaume';
	const VERSION_KEY   = 'seomaume_cache_version';
	const DEFAULT_TTL   = DAY_IN_SECONDS;

	/**
	 * Hook the invalidation triggers.
	 */
	public static function init() {
		// A taxonomy change can alter an auto panel, so these always flush.
		add_action( 'created_term', array( __CLASS__, 'flush' ) );
		add_action( 'edited_term', array( __CLASS__, 'flush' ) );
		add_action( 'delete_term', array( __CLASS__, 'flush' ) );

		// Product saves only matter if a menu actually shows products. On a
		// busy shop, flushing on every stock change rebuilt every menu for
		// nothing, so check first.
		add_action( 'save_post_product', array( __CLASS__, 'maybe_flush_products' ) );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_flush_products' ), 10, 2 );

		// Menu edits, and anything that changes how URLs are built.
		add_action( 'seomaume_menu_saved', array( __CLASS__, 'flush' ) );
		add_action( 'permalink_structure_changed', array( __CLASS__, 'flush' ) );
		add_action( 'switch_theme', array( __CLASS__, 'flush' ) );

		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_post_seomaume_flush', array( __CLASS__, 'handle_flush' ) );

		// A page cache holds the menu inside every page it has stored, so the
		// menu is only as fresh as that cache. None of these talk to a page
		// cache directly any more: they ask SEOMAUME_Refresh for one deferred
		// refresh, which only happens if the menu visitors see has changed,
		// and which invalidates NitroPack rather than purging it.
		add_action( 'seomaume_menu_saved', array( __CLASS__, 'refresh_for_menu' ) );
		add_action( 'edited_term', array( __CLASS__, 'purge_for_term' ), 10, 3 );
		add_action( 'created_term', array( __CLASS__, 'purge_for_term' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'purge_for_term' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'purge_after_update' ) );
		add_action( 'admin_notices', array( __CLASS__, 'queued_notice' ) );
		add_action( 'before_delete_post', array( 'SEOMAUME_Panels', 'forget' ) );

		SEOMAUME_Refresh::init();
	}

	/**
	 * A menu was saved.
	 *
	 * @param int $menu_id Menu id.
	 */
	public static function refresh_for_menu( $menu_id = 0 ) {
		SEOMAUME_Refresh::request( 'menu ' . (int) $menu_id . ' saved' );
	}

	/**
	 * Flush only if some menu renders product data.
	 *
	 * @param int          $post_id Post id.
	 * @param WP_Post|null $post    Post, when available.
	 */
	public static function maybe_flush_products( $post_id, $post = null ) {
		if ( $post && 'product' !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( self::uses_products() ) {
			self::flush();
		}
	}

	/**
	 * Does any menu contain a product grid, or show product counts?
	 *
	 * Cached for the request, and again in an option so the check itself does
	 * not become the expensive part.
	 *
	 * @return bool
	 */
	public static function uses_products() {
		$cached = get_option( 'seomaume_uses_products', null );

		if ( null !== $cached && '' !== $cached ) {
			return (bool) $cached;
		}

		$uses = false;

		foreach ( array_keys( SEOMAUME_Post_Type::all() ) as $menu_id ) {
			$raw = get_post_meta( $menu_id, SEOMAUME_Post_Type::META_TREE, true );

			if ( is_string( $raw ) && ( false !== strpos( $raw, '"products"' ) || false !== strpos( $raw, '"showCount":true' ) ) ) {
				$uses = true;
				break;
			}
		}

		update_option( 'seomaume_uses_products', $uses ? 1 : 0, false );

		return $uses;
	}

	/**
	 * Is caching on?
	 *
	 * @return bool
	 */
	public static function enabled() {
		if ( defined( 'SEOMAUME_DISABLE_CACHE' ) && SEOMAUME_DISABLE_CACHE ) {
			return false;
		}

		// Never serve cached markup to logged-in editors previewing changes.
		if ( is_admin() ) {
			return false;
		}

		/**
		 * Filter whether the render cache is used.
		 *
		 * @param bool $enabled Enabled.
		 */
		return (bool) apply_filters( 'seomaume_cache_enabled', true );
	}

	/**
	 * Current cache version. Bumping it invalidates every entry at once,
	 * which is cheaper and safer than tracking individual keys.
	 *
	 * @return int
	 */
	/**
	 * The token every cache key is built on.
	 *
	 * Two parts. The option is bumped whenever a menu is saved. The plugin
	 * version is here because an update changes how the markup and the CSS are
	 * generated, and nothing about installing a new version says so to a
	 * day-long transient: the new code sits on the server generating the right
	 * output while every visitor is served the old. That failure is silent and
	 * has now cost two rounds of chasing a bug that was already fixed.
	 *
	 * @return string
	 */
	public static function version() {
		$version = (int) get_option( self::VERSION_KEY, 1 );
		$version = $version > 0 ? $version : 1;

		return SEOMAUME_VERSION . '-' . $version;
	}

	/**
	 * Invalidate everything.
	 */
	/**
	 * Kept for anything outside the plugin that called it: it now asks for a
	 * deferred, checked refresh instead of purging on the spot.
	 *
	 * @param mixed $unused Hook argument.
	 */
	public static function purge_page_caches( $unused = null ) {
		unset( $unused );
		SEOMAUME_Refresh::request( 'page cache refresh requested' );
	}

	/**
	 * A product category may have changed what the menu shows.
	 *
	 * Only product categories: the plugin's own automation reads them. Whether
	 * the menu really changed — a new category may not be in it at all — is
	 * decided later, once, for all the changes made in the meantime.
	 *
	 * @param int    $term_id  Term id.
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function purge_for_term( $term_id, $tt_id = 0, $taxonomy = '' ) {
		unset( $tt_id );

		if ( 'product_cat' === $taxonomy ) {
			SEOMAUME_Refresh::request( 'product category ' . (int) $term_id . ' changed' );
		}
	}

	/**
	 * The plugin was updated. The render cache is rebuilt at once; the page
	 * caches are only refreshed if the new code changed what visitors see.
	 */
	public static function purge_after_update() {
		if ( get_option( 'seomaume_purged_for', '' ) === SEOMAUME_VERSION ) {
			return;
		}

		update_option( 'seomaume_purged_for', SEOMAUME_VERSION, false );
		self::flush();
		SEOMAUME_Refresh::request( 'plugin updated to ' . SEOMAUME_VERSION, SEOMAUME_Refresh::KIND_UPDATE );
	}

	/**
	 * After the Clear cache button: say when visitors will see the change.
	 */
	public static function queued_notice() {
		if ( empty( $_GET['seomaume_refresh'] ) || ! current_user_can( 'edit_theme_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			esc_html( self::delay_text() )
		);
	}

	/**
	 * "Visitors see the new menu within N minutes", for the button and notice.
	 *
	 * @return string
	 */
	public static function delay_text() {
		return sprintf(
			/* translators: %d: minutes. */
			__( 'The menu is rebuilt now. Cached pages are updated in the background: visitors keep getting the current, fast pages and see the new menu within about %d minutes.', 'seomedseb-auto-mega-menu' ),
			(int) ceil( SEOMAUME_Refresh::delay() / MINUTE_IN_SECONDS ) + 5
		);
	}

	public static function flush() {
		// The raw counter, not version(): that now carries the plugin version
		// too, and adding one to "0.37.0-3" is a fatal error rather than a
		// bump.
		$counter = (int) get_option( self::VERSION_KEY, 1 );
		$counter = $counter > 0 ? $counter : 1;

		update_option( self::VERSION_KEY, $counter + 1, false );

		// The product-usage answer may have changed with the menu.
		delete_option( 'seomaume_uses_products' );
	}

	/**
	 * Build the cache key for a menu.
	 *
	 * The key includes the language and the user's role-independent state
	 * only, so the same HTML is safely shared across visitors.
	 *
	 * @param int $menu_id Menu id.
	 * @return string
	 */
	public static function key( $menu_id ) {
		return implode( '_', array_map( 'sanitize_key', self::key_parts( $menu_id ) ) );
	}

	/**
	 * What tells one version of a menu's markup from another.
	 *
	 * @param int $menu_id Menu id.
	 * @return array
	 */
	public static function key_parts( $menu_id ) {
		$parts = array(
			'seomaume',
			self::version(),
			(int) $menu_id,
			determine_locale(),
		);

		/**
		 * Filter the cache key parts. Add a currency or customer group here if
		 * your setup varies the menu by them.
		 *
		 * @param array $parts   Key parts.
		 * @param int   $menu_id Menu id.
		 */
		return (array) apply_filters( 'seomaume_cache_key_parts', $parts, $menu_id );
	}

	/**
	 * Read cached HTML.
	 *
	 * @param int $menu_id Menu id.
	 * @return string|false
	 */
	public static function get( $menu_id ) {
		if ( ! self::enabled() ) {
			return false;
		}

		$key = self::key( $menu_id );

		// Prefer a persistent object cache when one is available.
		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get( $key, self::GROUP );
		}

		return get_transient( $key );
	}

	/**
	 * Store rendered HTML.
	 *
	 * @param int    $menu_id Menu id.
	 * @param string $html    HTML.
	 */
	public static function set( $menu_id, $html ) {
		if ( ! self::enabled() ) {
			return;
		}

		$key = self::key( $menu_id );
		$ttl = (int) apply_filters( 'seomaume_cache_ttl', self::DEFAULT_TTL, $menu_id );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $html, self::GROUP, $ttl );
			return;
		}

		set_transient( $key, $html, $ttl );
	}

	/**
	 * Add a flush button to the admin bar.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'seomaume-flush',
				'title' => __( 'Clear mega menu cache', 'seomedseb-auto-mega-menu' ),
				'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=seomaume_flush' ), 'seomaume_flush' ),
				'meta'  => array( 'title' => __( 'Rebuild the menus from WooCommerce', 'seomedseb-auto-mega-menu' ) . ' — ' . self::delay_text() ),
			)
		);
	}

	/**
	 * Handle the flush request.
	 */
	public static function handle_flush() {
		if ( ! current_user_can( 'edit_theme_options' ) || ! check_admin_referer( 'seomaume_flush' ) ) {
			wp_die( esc_html__( 'Access denied.', 'seomedseb-auto-mega-menu' ) );
		}

		self::flush();
		SEOMAUME_Refresh::request( 'Clear mega menu cache button' );

		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=seomaume' );

		wp_safe_redirect( add_query_arg( 'seomaume_refresh', 'queued', $back ) );
		exit;
	}

	/**
	 * Timing and query diagnostics, printed when ?mmf_debug=1 is present.
	 *
	 * @param float $start_time    Microtime at render start.
	 * @param int   $start_queries Query count at render start.
	 * @param bool  $was_cached    Whether the HTML came from cache.
	 * @return string
	 */
	public static function debug_comment( $start_time, $start_queries, $was_cached ) {
		if ( empty( $_GET['seomaume_debug'] ) || ! current_user_can( 'edit_theme_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}

		$ms      = round( ( microtime( true ) - $start_time ) * 1000, 1 );
		$queries = get_num_queries() - $start_queries;

		return sprintf(
			'<!-- MegaMenu Forge: %s | %s ms | %d queries | object-cache: %s -->',
			$was_cached ? 'CACHED' : 'BUILT',
			$ms,
			$queries,
			wp_using_ext_object_cache() ? 'yes' : 'no'
		);
	}
}
