<?php
/**
 * Front-end preview.
 *
 * The builder used to rebuild the menu inside a bare iframe. That could never
 * match the live site, because most of the menu's appearance is inherited:
 * fonts, colours and link styling come from the theme, and anything sized in
 * vh depends on a real viewport.
 *
 * So the preview is now the front end. This renders an actual front-end
 * request containing nothing but the menu, with wp_head() and wp_footer()
 * intact so every theme stylesheet, global style and font loads exactly as it
 * does for a visitor.
 *
 * @package AutoMegaMenu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Preview
 */
class SEOMAUME_Preview {

	const QUERY_VAR = 'seomaume_preview';
	const DRAFT_KEY = 'seomaume_preview_draft_';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	/**
	 * The URL the builder points its iframe at.
	 *
	 * @param int $menu_id Menu id.
	 * @return string
	 */
	public static function url( $menu_id ) {
		return add_query_arg(
			array(
				self::QUERY_VAR => (int) $menu_id,
				'_wpnonce'      => wp_create_nonce( 'seomaume_preview' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Where an unsaved draft is stashed for the current user.
	 *
	 * @return string
	 */
	public static function draft_key() {
		return self::DRAFT_KEY . get_current_user_id();
	}

	/**
	 * Store unsaved builder state so the preview can show it.
	 *
	 * @param array $data Settings and items.
	 */
	public static function store_draft( $data ) {
		set_transient( self::draft_key(), $data, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Render the preview document and stop.
	 */
	public static function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		// phpcs:enable

		$menu_id = (int) $_GET[ self::QUERY_VAR ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! current_user_can( 'edit_theme_options' ) || ! wp_verify_nonce( $nonce, 'seomaume_preview' ) ) {
			return;
		}

		$draft = get_transient( self::draft_key() );

		if ( is_array( $draft ) && ! empty( $draft['items'] ) ) {
			$data = array(
				'id'       => $menu_id,
				'title'    => get_the_title( $menu_id ),
				'settings' => SEOMAUME_Data::merge_settings( isset( $draft['settings'] ) ? $draft['settings'] : array() ),
				'items'    => SEOMAUME_Data::sanitize_items( $draft['items'] ),
			);
		} else {
			$data = SEOMAUME_Data::get( $menu_id );
		}

		self::$data = $data;

		add_filter( 'seomaume_cache_enabled', '__return_false' );
		add_filter( 'show_admin_bar', '__return_false' );

		SEOMAUME_Assets::enqueue();
		SEOMAUME_Assets::mark_used( $menu_id );

		self::send_headers();

		// No output buffering.
		//
		// An earlier version wrapped the whole page in ob_start() and rewrote
		// it at shutdown. On a site with a page-level optimiser — NitroPack
		// here — that nested buffer was discarded and the preview came back as
		// a 200 with an empty body.
		//
		// Instead the theme renders its page completely untouched, the menu is
		// injected as the first element in <body>, and CSS hides the theme's
		// own markup. Nothing to conflict with, and the head still carries
		// every stylesheet and font a visitor loads.
		add_action( 'wp_head', array( __CLASS__, 'print_styles' ), 999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_reporter' ), 21 );
		add_action( 'wp_body_open', array( __CLASS__, 'print_stage' ), 0 );
		add_action( 'wp_footer', array( __CLASS__, 'print_fallback' ), 999 );
	}

	/**
	 * Menu data for the request being previewed.
	 *
	 * @var array
	 */
	private static $data = array();

	/**
	 * Has the stage already been printed?
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * A preview is per-user, never public, and never cached.
	 */
	private static function send_headers() {
		if ( headers_sent() ) {
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}

	/**
	 * The menu's own variables, plus the rules that hide the rest of the page.
	 */
	public static function print_styles() {
		echo '<meta name="robots" content="noindex,nofollow" />';
	}

	/**
	 * The menu's own variables, plus the rules that hide the rest of the page.
	 *
	 * Handed to WordPress rather than printed as style tags of its own.
	 */
	public static function enqueue_styles() {
		$shell = <<<'CSS'
			html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }

			/* And nothing above the menu may clip it. Hiding the rest of the page
			   leaves body about as tall as the bar; a theme that sets
			   overflow-x: hidden on body — a common guard against sideways
			   scroll — thereby turns body into a clipping box fifty pixels tall,
			   and an open panel reaching seven hundred pixels down is cut away
			   entirely. The same applies to a transform, a filter or paint
			   containment. The preview is the plugin's own document, so it
			   states its own terms. */
			html, body {
				overflow: visible !important;
				transform: none !important;
				filter: none !important;
				perspective: none !important;
				contain: none !important;
				clip-path: none !important;
				content-visibility: visible !important;
			}

			/* Room for a panel to open into, so height cannot clip it either. */
			body { min-height: 100vh !important; }

			/* Everything the theme rendered is hidden; only the menu is shown.
			   The theme's stylesheets stay loaded, so the menu still inherits
			   exactly what it would on the live site. */
			body > *:not(#amm-preview-stage) { display: none !important; }
			#amm-preview-stage { display: block !important; position: relative; }
CSS;

		SEOMAUME_Assets::add_inline_css( SEOMAUME_Css::build( self::$data ) . $shell );
	}

	/**
	 * Print the menu as the first thing inside <body>.
	 */
	public static function print_stage() {
		if ( self::$printed ) {
			return;
		}

		self::$printed = true;

		echo wp_kses( '<div id="amm-preview-stage">' . SEOMAUME_Renderer::render( self::$data ) . '</div>', SEOMAUME_Kses::allowed() );
	}

	/**
	 * Themes are not required to call wp_body_open, so catch that case.
	 */
	public static function print_fallback() {
		self::print_stage();
	}

	/**
	 * Tell the builder how tall the menu is, so the frame never guesses.
	 *
	 * @return string
	 */
	public static function enqueue_reporter() {
		// The preview tells the builder how tall it grew, so the frame can
		// follow. Handed over rather than echoed, and printed on the spot if
		// the page has already been written.
		wp_enqueue_script(
			'seomaume-preview-height',
			SEOMAUME_URL . 'assets/js/preview-height.js',
			array( 'seomaume' ),
			SEOMAUME_VERSION,
			true
		);
	}

}
