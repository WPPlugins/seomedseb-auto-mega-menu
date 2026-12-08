<?php
/**
 * Admin screen hosting the builder app.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Admin
 */
class SEOMAUME_Admin {

	/**
	 * The admin page's hook suffix, as add_menu_page returned it.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Register the admin page.
	 */
	public static function menu() {
		self::$hook = add_menu_page(
			__( 'SEOmedSEB Auto Mega Menu', 'seomedseb-auto-mega-menu' ),
			__( 'Auto Mega Menu', 'seomedseb-auto-mega-menu' ),
			'edit_theme_options',
			'seomaume',
			array( __CLASS__, 'render' ),
			'dashicons-menu-alt3',
			59
		);
	}

	/**
	 * Page shell — the app mounts into #mmf-app.
	 */
	public static function render() {
		?>
		<div class="wrap mmf-wrap">
			<h1 class="mmf-title"><?php esc_html_e( 'Auto Mega Menu', 'seomedseb-auto-mega-menu' ); ?></h1>

			<div id="mmf-app">
				<div class="mmf-boot">
					<p><?php esc_html_e( 'Loading the builder…', 'seomedseb-auto-mega-menu' ); ?></p>
					<p class="mmf-boot__slow">
						<?php esc_html_e( 'If this message stays, the builder could not start. Open the browser console (F12) — the error is there.', 'seomedseb-auto-mega-menu' ); ?>
					</p>
				</div>
			</div>

			<noscript>
				<div class="notice notice-error"><p><?php esc_html_e( 'The builder needs JavaScript.', 'seomedseb-auto-mega-menu' ); ?></p></div>
			</noscript>

			<?php self::render_refresh_log(); ?>
		</div>
		<?php
	}

	/**
	 * When the page caches were last told about a change, and why.
	 */
	public static function render_refresh_log() {
		$entries = SEOMAUME_Refresh::entries();
		$pending = SEOMAUME_Refresh::pending();
		$next    = wp_next_scheduled( SEOMAUME_Refresh::HOOK );
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<details class="mmf-refresh-log" style="margin-top:24px;max-width:1100px;">
			<summary style="cursor:pointer;font-weight:600;"><?php esc_html_e( 'Page cache log', 'seomedseb-auto-mega-menu' ); ?></summary>

			<p><?php echo esc_html( SEOMAUME_Cache::delay_text() ); ?></p>

			<?php if ( $next ) : ?>
				<p>
					<strong><?php esc_html_e( 'Waiting:', 'seomedseb-auto-mega-menu' ); ?></strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of changes, 2: date and time. */
							__( '%1$d change(s), checked at %2$s.', 'seomedseb-auto-mega-menu' ),
							$pending['count'],
							wp_date( $format, $next )
						)
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( ! $entries ) : ?>
				<p><?php esc_html_e( 'Nothing logged yet.', 'seomedseb-auto-mega-menu' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'seomedseb-auto-mega-menu' ); ?></th>
							<th><?php esc_html_e( 'Event', 'seomedseb-auto-mega-menu' ); ?></th>
							<th><?php esc_html_e( 'Triggered by', 'seomedseb-auto-mega-menu' ); ?></th>
							<th><?php esc_html_e( 'Menu changed', 'seomedseb-auto-mega-menu' ); ?></th>
							<th><?php esc_html_e( 'Page caches', 'seomedseb-auto-mega-menu' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<?php
							$changed = isset( $entry['changed'] ) ? $entry['changed'] : null;
							$changed = null === $changed ? '–' : ( $changed ? __( 'Yes', 'seomedseb-auto-mega-menu' ) : __( 'No', 'seomedseb-auto-mega-menu' ) );
							?>
							<tr>
								<td><?php echo esc_html( wp_date( $format, isset( $entry['t'] ) ? (int) $entry['t'] : 0 ) ); ?></td>
								<td><?php echo esc_html( isset( $entry['event'] ) ? $entry['event'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $entry['reasons'] ) ? implode( '; ', (array) $entry['reasons'] ) : '' ); ?></td>
								<td><?php echo esc_html( $changed ); ?></td>
								<td><?php echo esc_html( isset( $entry['action'] ) ? $entry['action'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</details>
		<?php
	}

	/**
	 * Registered sidebars, so a widget area can be dropped into a panel.
	 *
	 * @return array
	 */
	public static function sidebars() {
		global $wp_registered_sidebars;

		$out = array( array( 'value' => '', 'label' => __( 'Choose a widget area', 'seomedseb-auto-mega-menu' ) ) );

		foreach ( (array) $wp_registered_sidebars as $id => $sidebar ) {
			$out[] = array( 'value' => $id, 'label' => $sidebar['name'] );
		}

		return $out;
	}

	/**
	 * Font families the theme already exposes, so the dropdown offers what the
	 * site actually has before falling back to web-safe stacks.
	 *
	 * @return array
	 */
	public static function theme_fonts() {
		$fonts = array(
			array( 'value' => '', 'label' => __( 'Inherit from theme', 'seomedseb-auto-mega-menu' ) ),
		);

		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );

			foreach ( (array) $settings as $origin ) {
				foreach ( (array) $origin as $family ) {
					if ( ! empty( $family['fontFamily'] ) ) {
						$fonts[] = array(
							'value' => $family['fontFamily'],
							'label' => ! empty( $family['name'] ) ? $family['name'] : $family['fontFamily'],
						);
					}
				}
			}
		}

		$stacks = array(
			'system-ui, -apple-system, sans-serif' => 'System UI',
			'Inter, sans-serif'                    => 'Inter',
			'Georgia, serif'                       => 'Georgia',
			'"Times New Roman", serif'             => 'Times New Roman',
			'Arial, Helvetica, sans-serif'         => 'Arial',
			'"Helvetica Neue", sans-serif'         => 'Helvetica Neue',
			'Verdana, sans-serif'                  => 'Verdana',
			'"Courier New", monospace'             => 'Courier New',
		);

		foreach ( $stacks as $value => $label ) {
			$fonts[] = array( 'value' => $value, 'label' => $label );
		}

		return $fonts;
	}

	/**
	 * Enqueue the builder.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		// The page's own hook, as WordPress reported it when the page was
		// registered. A hand-written copy of it ("toplevel_page_mmf") kept its
		// old name through a rename, so the builder's scripts never loaded and
		// the page said "Loading the builder…" for ever.
		if ( self::$hook !== $hook ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style( 'seomaume-admin', SEOMAUME_URL . 'assets/css/admin.css', array( 'wp-components' ), SEOMAUME_VERSION );

		wp_enqueue_script(
			'seomaume-picker',
			SEOMAUME_URL . 'assets/js/admin/picker.js',
			array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			SEOMAUME_VERSION,
			true
		);

		wp_enqueue_script(
			'seomaume-style-controls',
			SEOMAUME_URL . 'assets/js/admin/style-controls.js',
			array( 'wp-element', 'wp-components', 'wp-i18n' ),
			SEOMAUME_VERSION,
			true
		);

		wp_enqueue_script(
			'seomaume-admin',
			SEOMAUME_URL . 'assets/js/admin/builder.js',
			array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'seomaume-style-controls', 'seomaume-picker' ),
			SEOMAUME_VERSION,
			true
		);

		wp_localize_script(
			'seomaume-picker',
			'SEOMAUMEAdmin',
			array(
				'root'    => esc_url_raw( rest_url( SEOMAUME_Rest::NS ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'sources' => SEOMAUME_Source::kinds(),
				'hasWoo'  => class_exists( 'WooCommerce' ),
				'defaults'=> SEOMAUME_Data::default_settings(),
				'tokens'  => SEOMAUME_Tokens::groups(),
				'devices' => SEOMAUME_Tokens::devices(),
				'imageSizes' => SEOMAUME_Media::sizes(),
				'themeFonts' => self::theme_fonts(),
				'carets'   => SEOMAUME_Tokens::carets(),
				'icons'    => SEOMAUME_Icons::for_picker(),
				'presets'  => SEOMAUME_Presets::all(),
				'sidebars' => self::sidebars(),
				'breakpointDefaults' => SEOMAUME_Tokens::breakpoints(),
				'frontendCss' => SEOMAUME_URL . 'assets/css/frontend.css?ver=' . SEOMAUME_VERSION,
				'frontendJs'  => SEOMAUME_URL . 'assets/js/frontend.js?ver=' . SEOMAUME_VERSION,
			)
		);

		// Also load the frontend CSS so the live preview looks right.
		wp_enqueue_style( 'seomaume', SEOMAUME_URL . 'assets/css/frontend.css', array(), SEOMAUME_VERSION );
		wp_enqueue_script( 'seomaume', SEOMAUME_URL . 'assets/js/frontend.js', array(), SEOMAUME_VERSION, true );
	}
}
