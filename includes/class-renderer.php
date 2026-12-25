<?php
/**
 * Server-side renderer. Everything is printed as real HTML so the menu is
 * crawlable, works without JS, and does not depend on a JS framework.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Renderer
 */
class SEOMAUME_Renderer {

	/**
	 * Settings for the menu currently being rendered.
	 *
	 * @var array
	 */
	private static $settings = array();

	/**
	 * Render a saved menu by id.
	 *
	 * @param int $menu_id Menu post id.
	 * @return string
	 */
	public static function render_id( $menu_id ) {
		$menu_id = (int) $menu_id;

		if ( get_post_type( $menu_id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return '';
		}

		SEOMAUME_Assets::mark_used( $menu_id );
		SEOMAUME_Refresh::mark_seen( $menu_id );

		$start_time    = microtime( true );
		$start_queries = get_num_queries();

		// One menu, however many places it is asked for.
		//
		// A responsive header is usually three headers: one per width, each
		// with its own shortcode, and the theme shows whichever fits. That
		// means the same menu is printed three times — measured on a live
		// shop, three identical copies of 200 kB, 400 kB of which no visitor
		// can ever see, on every page view.
		//
		// So the first call prints the menu and the rest print an empty slot.
		// The script moves the menu into whichever slot the theme is actually
		// showing, and moves it again when the window changes. Without a
		// script the menu stays in the first slot, which is where a crawler
		// and a reader without JavaScript will find it — one copy of the
		// links rather than three, which is also the better answer for them.
		if ( isset( self::$printed[ $menu_id ] ) ) {
			return '<div class="mmf-slot" data-mmf-slot="' . (int) $menu_id . '"></div>';
		}

		self::$printed[ $menu_id ] = true;

		$html   = SEOMAUME_Cache::get( $menu_id );
		$cached = false !== $html && '' !== $html;

		// The page's part of a menu is no use without its file: someone may
		// have emptied uploads, or restored a database without it.
		if ( $cached && false !== strpos( $html, 'data-mmf-src=' ) && ! SEOMAUME_Panels::exists( $menu_id ) ) {
			$cached = false;
		}

		if ( ! $cached ) {
			$html = self::build( SEOMAUME_Data::get( $menu_id ) );
			SEOMAUME_Cache::set( $menu_id, $html );
		}

		// The variables go with the menu, every time, not only when the
		// request happens to have reached the footer already. They are cached
		// separately from the markup, so the HTML cache above stays reusable.
		$html = SEOMAUME_Assets::menu_css_block( $menu_id ) . $html;

		return $html . SEOMAUME_Cache::debug_comment( $start_time, $start_queries, $cached );
	}

	/**
	 * Render from a data array.
	 *
	 * @param array $data Menu data.
	 * @return string
	 */
	/**
	 * Menus already printed in this request, so the rest become slots.
	 *
	 * @var array
	 */
	private static $printed = array();

	/**
	 * A menu the way a page should carry it: whole, or the bar alone with its
	 * panels written to their file.
	 *
	 * @param array $data Menu data.
	 * @return string
	 */
	public static function build( $data ) {
		if ( SEOMAUME_Panels::enabled( $data['settings'], $data['id'] ) ) {
			$split = self::split( $data );

			// Nothing to fetch, or nowhere to put it: the menu goes in the
			// page as it always has.
			if ( $split['panels'] && 'failed' !== SEOMAUME_Panels::store( $data['id'], $split['panels'] ) ) {
				return $split['frame'];
			}
		}

		return self::render( $data );
	}

	/**
	 * A menu in two parts.
	 *
	 * @param array $data Menu data.
	 * @return array{frame:string,panels:array<string,string>}
	 */
	public static function split( $data ) {
		self::$split            = true;
		self::$panels           = array();
		SEOMAUME_Thumbs::$active = true;

		try {
			$frame = self::render( $data );
		} finally {
			self::$split             = false;
			SEOMAUME_Thumbs::$active = false;
		}

		$panels       = self::$panels;
		self::$panels = array();

		return array(
			'frame'  => $frame,
			'panels' => $panels,
		);
	}

	/**
	 * Are the panels being kept apart?
	 *
	 * @var bool
	 */
	private static $split = false;

	/**
	 * The panels kept apart so far, by item id.
	 *
	 * @var array<string,string>
	 */
	private static $panels = array();

	public static function render( $data ) {
		$settings       = $data['settings'];
		self::$settings = $settings;
		$id             = isset( $data['id'] ) ? (int) $data['id'] : 0;

		// The root class is the stylesheet's and the script's, not the plugin's
		// prefix. A rename that turned every quoted 'mmf' into the new prefix
		// turned this one too: the menu was drawn with class "seomaume", which
		// no rule and no script looks for, and a live shop showed no menu.
		$classes = array(
			'mmf',
			'mmf--' . $id,
			'mmf--trigger-' . $settings['trigger'],
			'mmf--anim-' . $settings['animation'],
			'mmf--mobile-' . $settings['mobile']['mode'],
			'mmf--drawer-' . $settings['mobile']['position'],
			'mmf--mobileanim-' . ( ! empty( $settings['mobile']['animation'] ) ? sanitize_key( $settings['mobile']['animation'] ) : 'slide' ),
			'mmf--mobilenav-' . ( ! empty( $settings['mobile']['nav'] ) ? sanitize_key( $settings['mobile']['nav'] ) : 'hybrid' ),
		);

		if ( isset( $settings['mobile']['motion'] ) && 'pro' === $settings['mobile']['motion'] ) {
			$classes[] = 'mmf--drawer-pro';
		}

		if ( ! empty( $settings['hamburger']['closeAtBurger'] ) ) {
			$classes[] = 'mmf--close-at-burger';
		}

		if ( ! empty( $settings['hamburger']['toggle'] ) ) {
			$classes[] = 'mmf--toggle-' . sanitize_key( $settings['hamburger']['toggle'] );
		}

		if ( ! empty( $settings['hamburger']['hover'] ) && 'none' !== $settings['hamburger']['hover'] ) {
			$classes[] = 'mmf--burgerhover-' . sanitize_key( $settings['hamburger']['hover'] );
		}

		if ( ! empty( $settings['barOverflow'] ) ) {
			$classes[] = 'mmf--bar-' . sanitize_key( $settings['barOverflow'] );
		}

		if ( ! empty( $settings['underline'] ) ) {
			$classes[] = 'mmf--ul-' . $settings['underline'];
		}

		if ( ! empty( $settings['imageHover'] ) ) {
			$classes[] = 'mmf--imghover-' . $settings['imageHover'];
		}

		if ( ! empty( $settings['sticky'] ) ) {
			$classes[] = 'mmf--sticky';
		}

		if ( self::has_overlay_blur( $settings ) ) {
			$classes[] = 'mmf--overlay-blur';
		}

		// Centring the drawer logo needs a spacer opposite the close button,
		// or "centred" means centred in what is left beside it.
		if ( 'center' === self::style_value( $settings, 'drawer', 'brandAlign' ) ) {
			$classes[] = 'mmf--brand-center';
		}

		ob_start();
		?>
		<nav class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			data-mmf="<?php echo esc_attr( $id ); ?>"
			data-breakpoint="<?php echo esc_attr( $settings['breakpoint'] ); ?>"
			data-mobile-tap="<?php echo esc_attr( ! empty( $settings['mobile']['tap'] ) ? $settings['mobile']['tap'] : 'expand' ); ?>"
			data-trigger="<?php echo esc_attr( $settings['trigger'] ); ?>"
			data-hover-delay="<?php echo esc_attr( $settings['hoverDelay'] ); ?>"
			data-close-delay="<?php echo esc_attr( $settings['closeDelay'] ); ?>"
			<?php if ( self::$split ) : ?>
				data-mmf-src="<?php echo esc_attr( SEOMAUME_Panels::url( $id ) ); ?>"
				data-mmf-format="<?php echo esc_attr( SEOMAUME_Panels::FORMAT ); ?>"
			<?php endif; ?>
			aria-label="<?php echo esc_attr( isset( $data['title'] ) ? $data['title'] : __( 'Main menu', 'seomedseb-auto-mega-menu' ) ); ?>">

			<?php
			// Unique per menu: the same menu is often placed in several
			// headers, and three buttons pointing at one id is three buttons
			// pointing at nothing.
			$drawer_id = $id ? 'mmf-drawer-' . $id : 'mmf-drawer';
			echo wp_kses( self::burger( $settings, $drawer_id ), SEOMAUME_Kses::allowed() );
			?>

			<div class="mmf__viewport" id="<?php echo esc_attr( $drawer_id ); ?>">
				<div class="mmf__drawer-head">
					<div class="mmf__drawer-brand">
						<?php
						// Anything you like above the mobile menu: a banner,
						// a logo, a promo card, a search field, buttons.
						$printed_brand = false;

						if ( ! empty( $settings['mobile']['header'] ) ) {
							foreach ( $settings['mobile']['header'] as $block ) {
								$inner = self::block( $block );

								if ( '' !== $inner ) {
									$printed_brand = true;
									echo wp_kses( '<div class="mmf__blk mmf__blk--' . esc_attr( $block['type'] ) . '">' . $inner . '</div>', SEOMAUME_Kses::allowed() );
								}
							}
						}

						// Without a fallback the header was a tall empty band
						// with a close button floating in it. A shop drawer
						// should lead with the shop.
						if ( ! $printed_brand ) {
							echo wp_kses( self::drawer_brand_fallback(), SEOMAUME_Kses::allowed() );
						}
						?>
					</div>
					<button type="button" class="mmf__close mmf__close--<?php echo esc_attr( ! empty( $settings['hamburger']['close'] ) ? $settings['hamburger']['close'] : 'circle' ); ?>" aria-label="<?php esc_attr_e( 'Close menu', 'seomedseb-auto-mega-menu' ); ?>">
						<span></span><span></span>
					</button>
				</div>

				<ul class="mmf__bar" role="menubar">
					<?php
					foreach ( $data['items'] as $item ) {
						echo wp_kses( self::item( $item, 1 ), SEOMAUME_Kses::allowed() );
					}
					?>
				</ul>
				<?php if ( ! empty( $settings['mobile']['footer'] ) ) : ?>
					<div class="mmf__drawer-foot">
						<?php
						foreach ( $settings['mobile']['footer'] as $block ) {
							$inner = self::block( $block );

							if ( '' !== $inner ) {
								echo wp_kses( '<div class="mmf__blk mmf__blk--' . esc_attr( $block['type'] ) . '">' . $inner . '</div>', SEOMAUME_Kses::allowed() );
							}
						}
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php // No `hidden` here: the overlay is hidden with visibility so it can fade. It is empty and decorative, so it holds no focus and reads as nothing. ?>
			<div class="mmf__overlay"></div>
		</nav>
		<?php
		return ob_get_clean();
	}

	/**
	 * One style value, as the base setting or as any breakpoint sets it.
	 *
	 * @param array  $settings Menu settings.
	 * @param string $group    Token group.
	 * @param string $key      Token key.
	 * @return string
	 */
	private static function style_value( $settings, $group, $key ) {
		if ( ! empty( $settings['style'][ $group ][ $key ] ) ) {
			return (string) $settings['style'][ $group ][ $key ];
		}

		if ( ! empty( $settings['responsive'] ) && is_array( $settings['responsive'] ) ) {
			foreach ( $settings['responsive'] as $device ) {
				if ( ! empty( $device[ $group ][ $key ] ) ) {
					return (string) $device[ $group ][ $key ];
				}
			}
		}

		return '';
	}

	/**
	 * Is an overlay blur configured at any breakpoint?
	 *
	 * backdrop-filter is expensive even at blur(0px), so the property is only
	 * attached when a blur was actually asked for.
	 *
	 * @param array $settings Menu settings.
	 * @return bool
	 */
	private static function has_overlay_blur( $settings ) {
		$slices = array();

		if ( ! empty( $settings['style']['drawer'] ) ) {
			$slices[] = $settings['style']['drawer'];
		}

		if ( ! empty( $settings['responsive'] ) && is_array( $settings['responsive'] ) ) {
			foreach ( $settings['responsive'] as $device ) {
				if ( ! empty( $device['drawer'] ) ) {
					$slices[] = $device['drawer'];
				}
			}
		}

		foreach ( $slices as $slice ) {
			if ( empty( $slice['overlayBlur'] ) ) {
				continue;
			}
			// "0", "0px" and "" all mean no blur.
			if ( (float) $slice['overlayBlur'] > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Hamburger button markup.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function burger( $settings, $drawer_id = 'mmf-drawer' ) {
		$style = $settings['hamburger']['style'];
		$halo  = ! empty( $settings['hamburger']['halo'] ) ? ' mmf__burger--halo' : '';

		// The icon's look at rest, separate from what it turns into. Unknown
		// values fall back to three bars rather than printing a stray class.
		$shapes = array( 'classic', 'two', 'steps', 'short-middle', 'dots', 'dots-row', 'label' );
		$shape  = isset( $settings['hamburger']['shape'] ) ? $settings['hamburger']['shape'] : 'classic';
		$shape  = in_array( $shape, $shapes, true ) ? $shape : 'classic';

		// A visible word beside the bars, for shoppers who do not read three
		// lines as a menu. Screen readers already have the button's label.
		$label = 'label' === $shape
			? '<span class="mmf__burger-label" aria-hidden="true">' . esc_html__( 'Menu', 'seomedseb-auto-mega-menu' ) . '</span>'
			: '';

		return sprintf(
			'<button type="button" class="mmf__burger mmf__burger--%1$s mmf__burger--shape-%5$s%3$s" aria-expanded="false" aria-controls="%4$s" aria-label="%2$s"><span class="mmf__burger-box"><span class="mmf__burger-inner"></span></span>%6$s</button>',
			esc_attr( $style ),
			esc_attr__( 'Open menu', 'seomedseb-auto-mega-menu' ),
			$halo,
			esc_attr( $drawer_id ),
			esc_attr( $shape ),
			$label
		);
	}

	/**
	 * Render one menu item and its descendants.
	 *
	 * @param array $item  Item.
	 * @param int   $depth Depth (1 = top bar).
	 * @return string
	 */
	private static function item( $item, $depth = 1 ) {
		$type = isset( $item['type'] ) ? $item['type'] : 'link';

		// Structural items never render an anchor: no crawlable link, no tab
		// stop, no screen-reader announcement as a link.
		if ( 'divider' === $type ) {
			return '<li class="mmf__item mmf__item--divider mmf-i-' . esc_attr( $item['id'] ) . self::hidden_classes( $item ) . '" role="separator"></li>';
		}

		if ( 'spacer' === $type ) {
			return '<li class="mmf__item mmf__item--spacer mmf-i-' . esc_attr( $item['id'] ) . self::hidden_classes( $item ) . '" aria-hidden="true"></li>';
		}

		$resolved = self::resolve( $item );

		if ( '' === $resolved['label'] && 'section' !== $type ) {
			return '';
		}

		if ( 'section' === $type ) {
			$html  = '<li class="mmf__item mmf__item--section mmf-i-' . esc_attr( $item['id'] ) . self::hidden_classes( $item ) . '" role="presentation">';
			$html .= '<span class="mmf__section">' . esc_html( $item['label'] ) . '</span>';

			if ( ! empty( $item['children'] ) ) {
				$html .= '<ul class="mmf__section-list" role="none">';
				foreach ( $item['children'] as $child ) {
					$html .= self::item( $child, $depth + 1 );
				}
				$html .= '</ul>';
			}

			return $html . '</li>';
		}

		$has_panel = false;

		if ( ! empty( $item['megamenu']['enabled'] ) ) {
			$has_panel = 'manual' === $item['megamenu']['mode']
				? ! empty( $item['megamenu']['rows'] )
				: ( (bool) self::auto_source( $item ) || ! empty( $item['children'] ) );
		}
		$has_children = ! empty( $item['children'] );
		$expandable   = $has_panel || $has_children;

		$classes = array( 'mmf__item', 'mmf__item--depth-' . $depth, 'mmf-i-' . $item['id'] );

		if ( 'button' === $type ) {
			$classes[] = 'mmf__item--button';
		}

		// A full-width panel must escape this item's positioning context, so
		// mark the item rather than relying on :has() support.
		if ( $has_panel && false !== strpos( self::panel_classes( $item ), 'mmf__panel--full' ) ) {
			$classes[] = 'mmf__item--fullpanel';
		}

		if ( ! empty( $item['iconPos'] ) && 'above' === $item['iconPos'] ) {
			$classes[] = 'mmf__item--icon-above';
		}

		foreach ( self::hidden_list( $item ) as $device ) {
			$classes[] = 'mmf-hide-' . $device;
		}

		if ( $has_panel ) {
			$classes[] = 'mmf__item--panel';
		}
		if ( $has_children ) {
			$classes[] = 'mmf__item--sub';
		}
		if ( ! empty( $item['cssClass'] ) ) {
			$classes[] = $item['cssClass'];
		}

		$link_class = 1 === $depth ? 'mmf__link mmf__link--top' : 'mmf__link mmf__link--sub';

		ob_start();
		?>
		<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" role="none">
			<a class="<?php echo esc_attr( $link_class ); ?>"
				href="<?php echo esc_url( $resolved['url'] ? $resolved['url'] : '#' ); ?>"
				role="menuitem"
				<?php $rel = self::rel_attr( $item ); ?>
				<?php echo $rel ? 'rel="' . esc_attr( $rel ) . '"' : ''; ?>
				<?php echo $item['target'] ? 'target="_blank"' : ''; ?>
				<?php echo $expandable ? 'aria-haspopup="true" aria-expanded="false"' : ''; ?>>

				<?php
				$icon_html = SEOMAUME_Icons::render( isset( $item['icon'] ) ? $item['icon'] : array() );
				$pos       = ! empty( $item['iconPos'] ) ? $item['iconPos'] : 'before';

				if ( $icon_html && 'before' === $pos ) {
					echo wp_kses( $icon_html, SEOMAUME_Kses::allowed() );
				}
				?>
				<?php if ( $resolved['image'] && self::show_images( $item ) ) : ?>
					<span class="mmf__link-media"><?php echo wp_kses( self::media( $resolved['image'], $item ), SEOMAUME_Kses::allowed() ); ?>
				<?php endif; ?>

				<span class="mmf__link-text">
					<span class="mmf__label"><?php echo esc_html( $resolved['label'] ); ?></span>
					<?php if ( $resolved['description'] ) : ?>
						<span class="mmf__desc"><?php echo esc_html( $resolved['description'] ); ?></span>
					<?php endif; ?>
				</span>

				<?php
				if ( $icon_html && 'after' === $pos ) {
					echo wp_kses( $icon_html, SEOMAUME_Kses::allowed() );
				}
				?>
				<?php echo wp_kses( self::badge( $item ), SEOMAUME_Kses::allowed() ); ?>

				<?php if ( $expandable ) : ?>
					<?php echo wp_kses( self::caret( $item ), SEOMAUME_Kses::allowed() ); ?>
				<?php endif; ?>
			</a>

			<?php if ( $expandable ) : ?>
				<button type="button" class="mmf__toggle" aria-expanded="false" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: menu label */ __( 'Show submenu for %s', 'seomedseb-auto-mega-menu' ), $resolved['label'] ) ); ?>">
					<?php echo wp_kses( self::caret( $item ), SEOMAUME_Kses::allowed() ); ?>
				</button>
			<?php endif; ?>

			<?php if ( $has_panel ) : ?>
				<?php
				$inner = '';

				if ( 'manual' === $item['megamenu']['mode'] ) {
					foreach ( $item['megamenu']['rows'] as $row ) {
						$inner .= self::row( $row );
					}
				} else {
					$inner = self::auto_panel( $item );
				}

				$apart = self::$split && '' !== trim( $inner );

				if ( $apart ) {
					self::$panels[ $item['id'] ] = $inner;
					$inner                       = SEOMAUME_Panels::plain( $inner );
				}
				?>
				<div class="<?php echo esc_attr( self::panel_classes( $item ) ); ?>"<?php echo $apart ? ' data-mmf-panel="' . esc_attr( $item['id'] ) . '"' : ''; ?> hidden>
					<div class="mmf__panel-inner">
						<?php echo wp_kses( $inner, SEOMAUME_Kses::allowed() ); ?>
					</div>
				</div>
			<?php elseif ( $has_children ) : ?>
				<ul class="mmf__sub" role="menu" hidden>
					<?php
					foreach ( $item['children'] as $child ) {
						echo wp_kses( self::item( $child, $depth + 1 ), SEOMAUME_Kses::allowed() );
					}
					?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
		return ob_get_clean();
	}

	/**
	 * Panel classes, honouring the per-item geometry override.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function panel_classes( $item ) {
		$geo   = isset( $item['panel'] ) ? $item['panel'] : array();
		$width = ! empty( $geo['width'] ) && 'inherit' !== $geo['width']
			? $geo['width']
			: $item['megamenu']['width'];

		if ( 'inherit' === $width ) {
			$width = ! empty( self::$settings['style']['panel']['width'] )
				? self::$settings['style']['panel']['width']
				: 'auto';
		}

		// Size to the content. A two-column panel stretched across a 1440px
		// screen looks broken; a six-column one needs the room.
		if ( 'auto' === $width ) {
			$width = self::auto_width( $item );
		}

		$layout  = ! empty( $item['megamenu']['layout'] ) ? $item['megamenu']['layout'] : 'grid';
		$classes = array( 'mmf__panel', 'mmf__panel--' . $width, 'mmf__panel--layout-' . $layout );

		if ( 'auto' === $item['megamenu']['mode']
			&& isset( $item['megamenu']['auto']['packing'] )
			&& 'rows' === $item['megamenu']['auto']['packing'] ) {
			$classes[] = 'mmf__panel--rows';
		}

		if ( ! empty( $geo['align'] ) ) {
			$classes[] = 'mmf__panel--align-' . $geo['align'];
		}

		if ( ! empty( $geo['maxHeight'] ) ) {
			$classes[] = 'mmf__panel--scroll';
		}

		return implode( ' ', $classes );
	}

	/**
	 * Which category does the auto panel build from?
	 *
	 * Falls back to the item's own source, so enabling the panel on a
	 * category item needs no further configuration at all.
	 *
	 * @param array $item Item.
	 * @return array|null
	 */
	private static function auto_source( $item ) {
		$auto = isset( $item['megamenu']['auto'] ) ? $item['megamenu']['auto'] : array();

		if ( ! empty( $auto['source']['id'] ) ) {
			return $auto['source'];
		}

		if ( ! empty( $item['source']['id'] ) && SEOMAUME_Source::is_taxonomy( $item['source']['kind'] ) ) {
			return $item['source'];
		}

		return null;
	}

	/**
	 * Build a whole mega panel from the live category tree.
	 *
	 * Each child category becomes a column heading; its own children become
	 * the links underneath. Nothing is stored as HTML, so the panel tracks
	 * WooCommerce automatically.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function auto_panel( $item ) {
		$auto   = $item['megamenu']['auto'];
		$source = self::auto_source( $item );

		// A curated menu tree always wins.
		//
		// If the item has children, the user arranged them deliberately —
		// "Schuhe und Socken", "Kopfbedeckung", "Bundeswehr kleidung" — and
		// replacing that with an alphabetical dump of every child category is
		// destroying their work. The taxonomy is only used to build a panel
		// for an item that has nothing under it yet.
		$has_own_children = ! empty( $item['children'] );
		$forced_source    = ! empty( $auto['source']['id'] );

		if ( $has_own_children && ! $forced_source ) {
			return self::auto_panel_from_children( $item );
		}

		if ( ! $source ) {
			return self::auto_panel_from_children( $item );
		}

		$terms = SEOMAUME_Source::children(
			array(
				'kind'      => $source['kind'],
				'id'        => $source['id'],
				'depth'     => (int) $auto['depth'],
				'limit'     => (int) $auto['limit'],
				'orderby'   => $auto['orderby'],
				'hideEmpty' => ! empty( $auto['hideEmpty'] ),
			)
		);

		if ( ! $terms ) {
			return '';
		}

		$overrides = isset( $auto['overrides'] ) ? $auto['overrides'] : array();

		// Apply hide + reorder before laying anything out.
		$visible = array();

		foreach ( $terms as $term ) {
			$ov = isset( $overrides[ $term['id'] ] ) ? $overrides[ $term['id'] ] : array();

			if ( ! empty( $ov['hidden'] ) ) {
				continue;
			}

			$term['_ov']    = $ov;
			$term['_order'] = isset( $ov['order'] ) ? (int) $ov['order'] : 0;
			$visible[]      = $term;
		}

		if ( ! $visible ) {
			return '';
		}

		usort(
			$visible,
			function ( $a, $b ) {
				if ( $a['_order'] === $b['_order'] ) {
					return 0;
				}
				return $a['_order'] < $b['_order'] ? -1 : 1;
			}
		);

		$leaves = 0;

		foreach ( $visible as $term ) {
			$leaves += isset( $term['children'] ) ? count( $term['children'] ) : 0;
		}

		$shape   = self::auto_shape( $auto, count( $visible ), $leaves );
		$columns = $shape['columns'];
		$span    = max( 1, (int) floor( 12 / $columns ) );

		$html = '<div class="mmf__row mmf__row--auto" style="--mmf-cols-auto:' . (int) $columns . '">';

		foreach ( $visible as $index => $term ) {
			$ov    = $term['_ov'];
			$label = ! empty( $ov['label'] ) ? $ov['label'] : $term['label'];
			$image = ! empty( $ov['image'] ) ? $ov['image'] : $term['image'];

			$col_class = 'mmf__col';

			foreach ( ( isset( $ov['hideOn'] ) ? $ov['hideOn'] : array() ) as $device ) {
				$col_class .= ' mmf-hide-' . sanitize_key( $device );
			}

			$html .= '<div class="' . esc_attr( $col_class ) . '" style="--mmf-span:' . (int) $span . '">';

			// Column heading: the sub-category itself.
			if ( ! empty( $auto['showImages'] ) && $image ) {
				$html .= '<a class="mmf__auto-media" href="' . esc_url( $term['url'] ) . '">'
					. SEOMAUME_Media::image(
						$image,
						array(
							'size'  => self::default_size(),
							'class' => 'mmf__auto-img',
							'sizes' => '(max-width:768px) 45vw, 220px',
						)
					)
					. '</a>';
			}

			$icon      = SEOMAUME_Icons::render( isset( $ov['icon'] ) ? $ov['icon'] : array() );
			$term_badge = self::badge( array( 'badge' => isset( $ov['badge'] ) ? $ov['badge'] : array() ) );

			if ( ! empty( $auto['headingLinks'] ) ) {
				$html .= '<a class="mmf__heading mmf__heading-link" href="' . esc_url( $term['url'] ) . '">' . $icon . esc_html( $label ) . $term_badge . '</a>';
			} else {
				$html .= '<span class="mmf__section">' . $icon . esc_html( $label ) . $term_badge . '</span>';
			}

			// Third level: the sub-sub-categories.
			if ( ! empty( $term['children'] ) ) {
				$html  .= '<ul class="mmf__list">';
				$shown  = 0;
				$total  = count( $term['children'] );

				foreach ( $term['children'] as $child ) {
					$c_ov = isset( $overrides[ $child['id'] ] ) ? $overrides[ $child['id'] ] : array();

					if ( ! empty( $c_ov['hidden'] ) ) {
						continue;
					}

					if ( $shown >= $shape['childLimit'] ) {
						break;
					}

					$c_label = ! empty( $c_ov['label'] ) ? $c_ov['label'] : $child['label'];
					$c_badge = self::badge( array( 'badge' => isset( $c_ov['badge'] ) ? $c_ov['badge'] : array() ) );

					$html .= '<li class="mmf__list-item"><a class="mmf__list-link" href="' . esc_url( $child['url'] ) . '">';

					$html .= self::media_slot(
						! empty( $auto['linkImages'] ),
						! empty( $c_ov['image'] ) ? $c_ov['image'] : ( isset( $child['image'] ) ? $child['image'] : 0 )
					);

					$html .= '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $c_label );

					if ( ! empty( $auto['showCount'] ) ) {
						$html .= ' <span class="mmf__count">(' . (int) $child['count'] . ')</span>';
					}

					$html .= '</span></span></a></li>';
					$shown++;
				}

				// "Se alle" when the list was truncated.
				if ( ! empty( $auto['viewAll'] ) && $total > $shown ) {
					$text = ! empty( $auto['viewAllText'] )
						? $auto['viewAllText']
						: sprintf(
							/* translators: %d: total number of categories */
							__( 'See all %d', 'seomedseb-auto-mega-menu' ),
							(int) $total
						);

					$html .= '<li class="mmf__list-item mmf__list-item--all"><a class="mmf__list-link mmf__view-all" href="' . esc_url( $term['url'] ) . '">'
						. ( ! empty( $auto['linkImages'] ) ? '<span class="mmf__list-media mmf__list-media--empty" aria-hidden="true"></span>' : '' )
						. '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $text ) . '</span></span></a></li>';
				}

				$html .= '</ul>';
			}

			$html .= '</div>';

			unset( $index );
		}

		// Pinned extra blocks share the last row.
		if ( ! empty( $auto['extras'] ) ) {
			foreach ( $auto['extras'] as $block ) {
				$inner = self::block( $block );

				if ( '' === $inner ) {
					continue;
				}

				$html .= '<div class="mmf__col mmf__col--extra' . self::hidden_classes( $block ) . '" style="--mmf-span:' . (int) $span . '">' . $inner . '</div>';
			}
		}

		$html .= '</div>';

		return self::auto_section_wrap( $auto, $html ) . self::extra_sections( $auto );
	}

	/**
	 * Choose a width band from the amount of content.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function auto_width( $item ) {
		if ( 'manual' === $item['megamenu']['mode'] ) {
			return 'container';
		}

		$auto = $item['megamenu']['auto'];

		$branches = ! empty( $item['children'] ) ? count( $item['children'] ) : 0;
		$leaves   = 0;

		if ( $branches ) {
			foreach ( $item['children'] as $child ) {
				$leaves += isset( $child['children'] ) ? count( $child['children'] ) : 0;
			}
		} else {
			$source = self::auto_source( $item );

			if ( $source ) {
				$terms    = SEOMAUME_Source::children(
					array(
						'kind'      => $source['kind'],
						'id'        => $source['id'],
						'depth'     => 1,
						'limit'     => isset( $auto['limit'] ) ? (int) $auto['limit'] : 12,
						'orderby'   => isset( $auto['orderby'] ) ? $auto['orderby'] : 'name',
						'hideEmpty' => ! empty( $auto['hideEmpty'] ),
					)
				);
				$branches = count( $terms );
			}
		}

		$shape = self::auto_shape( $auto, $branches, $leaves );

		if ( $shape['columns'] >= 4 ) {
			return 'full';
		}

		if ( $shape['columns'] >= 2 ) {
			return 'container';
		}

		return 'fit';
	}

	/**
	 * Work out how wide the panel should be and how it should be divided.
	 *
	 * A fixed four-column grid is wrong at both ends: a category with two
	 * sub-categories gets two empty columns, and one with twenty gets a wall.
	 * These figures come from the content instead.
	 *
	 * @param array $auto     Auto config.
	 * @param int   $branches How many sub-categories there are.
	 * @param int   $leaves   How many items sit under them in total.
	 * @return array{columns:int,childLimit:int}
	 */
	private static function auto_shape( $auto, $branches, $leaves ) {
		$max_cols = isset( $auto['maxColumns'] ) ? (int) $auto['maxColumns'] : 5;
		$max_rows = isset( $auto['maxRows'] ) ? (int) $auto['maxRows'] : 14;

		// Columns: never more than there is content to put in them.
		if ( isset( $auto['columns'] ) && 'auto' !== $auto['columns'] ) {
			$columns = max( 1, (int) $auto['columns'] );
		} else {
			$columns = max( 1, min( $max_cols, $branches ) );

			// A handful of branches carrying a lot of links reads better in
			// fewer, taller columns than in many short ones.
			if ( $branches > 0 && $columns > 1 ) {
				$avg = $leaves / $branches;

				if ( $avg >= 12 && $columns > 3 ) {
					$columns = 3;
				} elseif ( $avg >= 8 && $columns > 4 ) {
					$columns = 4;
				}
			}
		}

		// Links per column: show everything unless a column would run past the
		// height a panel can reasonably occupy.
		if ( isset( $auto['childLimit'] ) && 'all' === $auto['childLimit'] ) {
			// Show everything. The panel caps at the viewport height and
			// scrolls, so a long list stays reachable.
			$limit = PHP_INT_MAX;
		} elseif ( isset( $auto['childLimit'] ) && 'auto' !== $auto['childLimit'] ) {
			$limit = max( 1, (int) $auto['childLimit'] );
		} else {
			$rows  = $branches > 0 ? (int) ceil( $branches / $columns ) : 1;
			$limit = $rows > 1 ? max( 5, (int) floor( $max_rows / $rows ) ) : $max_rows;
		}

		return array(
			'columns'    => $columns,
			'childLimit' => $limit,
		);
	}

	/**
	 * Give the generated part an optional heading, so a panel that also holds
	 * custom sections reads as a set of parts rather than one long list.
	 *
	 * @param array  $auto Auto config.
	 * @param string $rows Rendered rows.
	 * @return string
	 */
	private static function auto_section_wrap( $auto, $rows ) {
		$title = ! empty( $auto['title'] ) ? $auto['title'] : '';

		$out = '<div class="mmf__psection mmf__psection--auto">';

		if ( '' !== $title ) {
			$out .= '<span class="mmf__psection-title">' . esc_html( $title ) . '</span>';
		}

		return $out . $rows . '</div>';
	}

	/**
	 * Sections stacked beneath the generated one.
	 *
	 * @param array $auto Auto config.
	 * @return string
	 */
	private static function extra_sections( $auto ) {
		if ( empty( $auto['sections'] ) ) {
			return '';
		}

		$out = '';

		foreach ( $auto['sections'] as $section ) {
			if ( empty( $section['rows'] ) ) {
				continue;
			}

			$classes = 'mmf__psection' . self::hidden_classes( $section );

			if ( ! empty( $section['divider'] ) ) {
				$classes .= ' mmf__psection--divided';
			}

			$classes .= ' mmf__psection--m-' . ( ! empty( $section['mobile'] ) ? $section['mobile'] : 'hidden' );

			$out .= '<div class="' . esc_attr( $classes ) . '">';

			if ( ! empty( $section['title'] ) ) {
				$out .= '<span class="mmf__psection-title">' . esc_html( $section['title'] ) . '</span>';
			}

			foreach ( $section['rows'] as $row ) {
				$out .= self::row( $row );
			}

			$out .= '</div>';
		}

		return $out;
	}

	/**
	 * Build a panel out of an item's own children.
	 *
	 * Each child becomes a column heading and its children become the links
	 * beneath it, so an imported WordPress menu lays out exactly like one
	 * built from WooCommerce categories.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function auto_panel_from_children( $item ) {
		if ( empty( $item['children'] ) ) {
			return '';
		}

		$auto     = $item['megamenu']['auto'];
		$branches = count( $item['children'] );
		$leaves   = 0;

		foreach ( $item['children'] as $child ) {
			$leaves += isset( $child['children'] ) ? count( $child['children'] ) : 0;
		}

		$shape   = self::auto_shape( $auto, $branches, $leaves );
		$columns = $shape['columns'];
		$limit   = $shape['childLimit'];
		$span    = max( 1, (int) floor( 12 / $columns ) );

		$html = '<div class="mmf__row mmf__row--auto" style="--mmf-cols-auto:' . (int) $columns . '">';

		foreach ( $item['children'] as $child ) {
			$resolved = self::resolve( $child );

			if ( '' === $resolved['label'] ) {
				continue;
			}

			$html .= '<div class="mmf__col' . self::hidden_classes( $child ) . '" style="--mmf-span:' . (int) $span . '">';

			if ( ! empty( $auto['showImages'] ) && $resolved['image'] ) {
				$html .= '<a class="mmf__auto-media" href="' . esc_url( $resolved['url'] ) . '">'
					. self::media( $resolved['image'], $child )
					. '</a>';
			}

			$child_badge = self::badge( $child );

			if ( empty( $auto['headingLinks'] ) || 'section' === $child['type'] ) {
				$html .= '<span class="mmf__section">' . esc_html( $resolved['label'] ) . $child_badge . '</span>';
			} else {
				$html .= '<a class="mmf__heading mmf__heading-link" href="' . esc_url( $resolved['url'] ) . '" ' . self::rel_attribute( $child ) . '>'
					. SEOMAUME_Icons::render( isset( $child['icon'] ) ? $child['icon'] : array() )
					. esc_html( $resolved['label'] ) . $child_badge . '</a>';
			}

			if ( ! empty( $child['children'] ) ) {
				$html  .= '<ul class="mmf__list' . ( ! empty( $auto['linkImages'] ) ? ' mmf__list--media' : '' ) . '">';
				$shown  = 0;

				foreach ( $child['children'] as $grand ) {
					if ( $shown >= $limit ) {
						break;
					}

					$g = self::resolve( $grand );

					if ( '' === $g['label'] ) {
						continue;
					}

					$html .= '<li class="mmf__list-item' . self::hidden_classes( $grand ) . '">';
					$html .= '<a class="mmf__list-link" href="' . esc_url( $g['url'] ) . '" ' . self::rel_attribute( $grand ) . '>';

					$html .= self::media_slot( ! empty( $auto['linkImages'] ), $g['image'], $grand );

					$html .= SEOMAUME_Icons::render( isset( $grand['icon'] ) ? $grand['icon'] : array() );
					$html .= '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $g['label'] ) . self::badge( $grand ) . '</span>';

					if ( ! empty( $g['description'] ) ) {
						$html .= '<span class="mmf__desc">' . esc_html( $g['description'] ) . '</span>';
					}

					$html .= '</span></a></li>';
					$shown++;
				}

				$remaining = count( $child['children'] ) - $shown;

				if ( ! empty( $auto['viewAll'] ) && $remaining > 0 ) {
					$text = ! empty( $auto['viewAllText'] )
						? $auto['viewAllText']
						: sprintf(
							/* translators: %d: number of further categories */
							__( 'See all %d', 'seomedseb-auto-mega-menu' ),
							count( $child['children'] )
						);

					$html .= '<li class="mmf__list-item mmf__list-item--all"><a class="mmf__list-link mmf__view-all" href="' . esc_url( $resolved['url'] ) . '">'
						. ( ! empty( $auto['linkImages'] ) ? '<span class="mmf__list-media mmf__list-media--empty" aria-hidden="true"></span>' : '' )
						. '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $text ) . '</span></span></a></li>';
				}

				$html .= '</ul>';
			}

			$html .= '</div>';
		}

		$html .= '</div>';

		return self::auto_section_wrap( $auto, $html ) . self::extra_sections( $auto );
	}

	/**
	 * Render a mega panel row.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	/**
	 * A row whose groups were given places.
	 *
	 * Each visual column is a real element holding its groups in order, rather
	 * than letting the browser balance them — that is the whole point of
	 * pinning one. The number of columns comes from the arrangement, so the
	 * stylesheet needs no second opinion.
	 *
	 * @param array $buckets Columns of groups.
	 * @return string
	 */
	private static function placed_row( $buckets ) {
		$total = count( $buckets );

		ob_start();
		?>
		<div class="mmf__row mmf__row--placed" style="--mmf-cols-auto:<?php echo (int) $total; ?>">
			<?php foreach ( $buckets as $group ) : ?>
				<div class="mmf__place">
					<?php foreach ( $group as $col ) : ?>
						<?php $col = self::with_group_image( $col ); ?>
						<div class="mmf__col<?php echo esc_attr( self::col_classes( $col ) ); ?>" style="--mmf-span:<?php echo esc_attr( $col['span'] ); ?>">
							<?php
							foreach ( $col['blocks'] as $block ) {
								$inner = self::block( $block );

								if ( '' === $inner ) {
									continue;
								}

								$b_class = 'mmf__blk mmf__blk--' . esc_attr( $block['type'] ) . self::hidden_classes( $block );

								if ( ! empty( $block['align'] ) ) {
									$b_class .= ' mmf__blk--align-' . esc_attr( $block['align'] );
								}

								echo wp_kses( '<div class="' . $b_class . '">' . $inner . '</div>', SEOMAUME_Kses::allowed() );
							}
							?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Arrange a row's groups into visual columns.
	 *
	 * A group may be pinned — "column 3, second from the top" — or left alone.
	 * Both have to work in the same row, because a shop usually cares where
	 * two or three groups sit and not at all about the rest.
	 *
	 * Empty places close up rather than leaving a hole. A hole is nearly
	 * always the remains of a group that was moved or deleted, and on a
	 * narrower screen, where five columns become three, holes read as broken
	 * layout. A deliberate gap is what the spacer block is for.
	 *
	 * @param array $columns Row columns.
	 * @return array|null Buckets of columns, or null if nobody pinned anything.
	 */
	private static function place_columns( $columns ) {
		$pinned = array();
		$loose  = array();
		$widest = 0;

		foreach ( $columns as $index => $col ) {
			$at = isset( $col['place']['col'] ) ? (int) $col['place']['col'] : 0;

			if ( $at > 0 ) {
				$pos = isset( $col['place']['pos'] ) ? (int) $col['place']['pos'] : 0;
				// Index keeps the original order as the tie-break, so two
				// groups pinned to the same slot stay put rather than swapping
				// about on every save.
				$pinned[ $at ][] = array( 'pos' => $pos ? $pos : PHP_INT_MAX, 'i' => $index, 'col' => $col );
				$widest          = max( $widest, $at );
			} else {
				$loose[] = $col;
			}
		}

		if ( ! $pinned ) {
			return null;
		}

		// Enough columns for what was asked for, and for what is left over.
		$total = max( $widest, min( 6, count( $columns ) ) );
		$buckets = array_fill( 1, $total, array() );

		foreach ( $pinned as $at => $entries ) {
			usort(
				$entries,
				static function ( $a, $b ) {
					return $a['pos'] === $b['pos'] ? $a['i'] - $b['i'] : $a['pos'] - $b['pos'];
				}
			);

			foreach ( $entries as $entry ) {
				$buckets[ $at ][] = $entry['col'];
			}
		}

		// The rest go wherever there is least, in the order they were written.
		foreach ( $loose as $col ) {
			$target = 1;

			for ( $n = 1; $n <= $total; $n++ ) {
				if ( count( $buckets[ $n ] ) < count( $buckets[ $target ] ) ) {
					$target = $n;
				}
			}

			$buckets[ $target ][] = $col;
		}

		// And drop the ones nothing landed in.
		//
		// The count above makes room for groups that are not pinned. Pin them
		// all and that room is never used: a panel with seven groups placed
		// into four columns was drawn as a six-column grid, and the last two
		// columns stood empty — one beside the content and one wrapping onto a
		// line of its own. A grid cell with nothing in it is not neutral; it
		// is a gap the shop has to explain.
		$buckets = array_values( array_filter( $buckets, static function ( $bucket ) {
			return ! empty( $bucket );
		} ) );

		return $buckets;
	}

	/**
	 * Where a group's picture sits: on the heading, or on each category.
	 *
	 * @return bool
	 */
	private static function images_on_headings() {
		return in_array( self::placement(), array( 'headings', 'both' ), true );
	}

	/**
	 * The menu's house style for pictures in a panel.
	 *
	 * 'links' is one on every category, as before; 'headings' moves them onto
	 * the group headings; 'both' keeps them in both places.
	 *
	 * @return string
	 */
	private static function placement() {
		$set = isset( self::$settings['images']['placement'] ) ? self::$settings['images']['placement'] : 'links';

		return in_array( $set, array( 'links', 'headings', 'both' ), true ) ? $set : 'links';
	}

	/**
	 * A group's pictures resolved before it is drawn.
	 *
	 * A heading set to take a picture automatically asks the category behind
	 * its own link first. Hand-built panels often have neither: a shop picks
	 * its 194 links one at a time and writes "Outdoor herre" over them, with no
	 * category anywhere in the group. Then the group's own first category lends
	 * its picture, which is better than nothing and can be replaced on any
	 * group that deserves its own.
	 *
	 * @param array $col Column.
	 * @return array
	 */
	private static function with_group_image( $col ) {
		if ( empty( $col['blocks'] ) ) {
			return $col;
		}

		$lent = null;

		foreach ( $col['blocks'] as $i => $block ) {
			if ( ! isset( $block['type'] ) || 'heading' !== $block['type'] ) {
				continue;
			}

			$source = isset( $block['imageSource'] ) ? $block['imageSource'] : 'default';

			if ( 'default' === $source ) {
				$source = self::images_on_headings() ? 'auto' : 'none';
			}

			if ( 'auto' !== $source ) {
				continue;
			}

			$id = SEOMAUME_Source::image_for_url( isset( $block['url'] ) ? $block['url'] : '' );

			if ( ! $id ) {
				if ( null === $lent ) {
					$lent = self::first_category_image( $col );
				}

				$id = $lent;
			}

			$col['blocks'][ $i ]['image']       = $id;
			$col['blocks'][ $i ]['imageSource'] = $id ? 'media' : 'none';
		}

		return $col;
	}

	/**
	 * The picture of the first category in a group, or 0.
	 *
	 * @param array $col Column.
	 * @return int
	 */
	private static function first_category_image( $col ) {
		foreach ( $col['blocks'] as $block ) {
			if ( ! isset( $block['type'] ) ) {
				continue;
			}

			if ( 'links' === $block['type'] && ! empty( $block['items'] ) ) {
				foreach ( $block['items'] as $li ) {
					$resolved = self::resolve( $li );

					if ( ! empty( $resolved['image'] ) ) {
						return (int) $resolved['image'];
					}
				}
			}

			if ( 'list' === $block['type'] && ! empty( $block['source'] ) ) {
				foreach ( SEOMAUME_Source::children( $block['source'] ) as $term ) {
					if ( ! empty( $term['image'] ) ) {
						return (int) $term['image'];
					}
				}
			}
		}

		return 0;
	}

	/**
	 * The picture for a heading, or 0 for none.
	 *
	 * Four choices, and the first of them is the menu's: a shop that wants the
	 * whole panel in one style says so once, and a group that wants something
	 * else says so for itself. 'auto' asks the category behind the heading's
	 * link, which is often not there at all — that is an ordinary heading, and
	 * it simply has no picture.
	 *
	 * @param array $block Heading block.
	 * @return int
	 */
	private static function heading_image( $block ) {
		$source = isset( $block['imageSource'] ) ? $block['imageSource'] : 'default';

		if ( 'default' === $source ) {
			$source = self::images_on_headings() ? 'auto' : 'none';
		}

		if ( 'media' === $source ) {
			return isset( $block['image'] ) ? (int) $block['image'] : 0;
		}

		if ( 'auto' === $source ) {
			return SEOMAUME_Source::image_for_url( isset( $block['url'] ) ? $block['url'] : '' );
		}

		return 0;
	}

	/**
	 * Extra classes for a group, from its heading's choices.
	 *
	 * A group can carry one picture on its heading and plain text below it,
	 * while the next group keeps a thumbnail on every link.
	 *
	 * @param array $col Column.
	 * @return string
	 */
	private static function col_classes( $col ) {
		$hide = false;

		foreach ( ( isset( $col['blocks'] ) ? $col['blocks'] : array() ) as $block ) {
			if ( ! isset( $block['type'] ) || 'heading' !== $block['type'] ) {
				continue;
			}

			$choice = isset( $block['linkImages'] ) ? $block['linkImages'] : 'default';

			// Left to the menu, the categories give up their pictures only
			// where the heading has one to show instead. A heading that is the
			// shop's own grouping, with no category behind it, gets no picture
			// — and its group would otherwise have ended up with none at all.
			$hide = 'default' === $choice
				? ( 'headings' === self::placement() && self::heading_image( $block ) > 0 )
				: 'hide' === $choice;
		}

		return $hide ? ' mmf__col--no-link-images' : '';
	}

	/**
	 * One row of a panel.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function row( $row ) {
		// How many columns this row actually holds. The stylesheet pairs it
		// with a minimum readable width, so the browser fits as many as the
		// panel can hold and flows the rest below. Without it every manual
		// panel fell back to the stylesheet's four, and a seven-heading panel
		// drew four columns and a ragged second row.
		$count   = count( $row['columns'] );
		$buckets = self::place_columns( $row['columns'] );

		// With nothing pinned the row flows as before: the browser balances
		// the groups across as many columns as fit. Pin one and the row
		// becomes a fixed grid, because the two cannot both be true.
		if ( $buckets ) {
			return self::placed_row( $buckets );
		}

		ob_start();
		?>
		<?php
		// The groups keep one source order, and that order does two jobs: it
		// is what the browser flows into columns on a wide screen, and it is
		// the order of the list on a phone. A shop that wants sleeping gear
		// near the top of a panel but low in the drawer cannot say so with one
		// list, so the row carries a second one and the script applies it.
		$mobile_order = array();

		foreach ( ( isset( $row['mobileOrder'] ) ? (array) $row['mobileOrder'] : array() ) as $id ) {
			$mobile_order[] = sanitize_key( $id );
		}
		?>
		<div class="mmf__row" style="--mmf-cols-auto:<?php echo (int) $count; ?>"
			<?php if ( $mobile_order ) : ?>
				data-mobile-order="<?php echo esc_attr( implode( ',', $mobile_order ) ); ?>"
			<?php endif; ?>>
			<?php foreach ( $row['columns'] as $col ) : ?>
				<?php $col = self::with_group_image( $col ); ?>
				<div class="mmf__col<?php echo esc_attr( self::col_classes( $col ) ); ?>" data-col="<?php echo esc_attr( $col['id'] ); ?>" style="--mmf-span:<?php echo esc_attr( $col['span'] ); ?>">
					<?php
					foreach ( $col['blocks'] as $block ) {
						$inner = self::block( $block );

						if ( '' === $inner ) {
							continue;
						}

						$b_class = 'mmf__blk mmf__blk--' . esc_attr( $block['type'] ) . self::hidden_classes( $block );

						if ( ! empty( $block['align'] ) ) {
							$b_class .= ' mmf__blk--align-' . esc_attr( $block['align'] );
						}

						echo wp_kses( '<div class="' . $b_class . '">' . $inner . '</div>', SEOMAUME_Kses::allowed() );
					}
					?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render one content block.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	private static function block( $block ) {
		switch ( $block['type'] ) {

			case 'heading':
				$tag  = $block['tag'];
				$text = esc_html( $block['text'] );
				$icon = SEOMAUME_Icons::render( isset( $block['icon'] ) ? $block['icon'] : array() );

				// A picture for the whole group. Beside the text it is the size of
				// the category thumbnails; above, it spans the column as a card.
				// Its alt text is empty: the heading beside it already says what
				// it shows, and a screen reader would otherwise say it twice.
				$image = '';
				$above = '';
				$id    = self::heading_image( $block );

				if ( $id ) {
					$is_above = isset( $block['imagePlace'] ) && 'above' === $block['imagePlace'];
					$img      = SEOMAUME_Media::image(
						$id,
						array(
							'size'  => $is_above ? 'medium_large' : 'thumbnail',
							'class' => 'mmf__heading-img',
							'alt'   => '',
						)
					);

					if ( $img && $is_above ) {
						$above = $block['url']
							? '<a class="mmf__heading-figure" href="' . esc_url( $block['url'] ) . '" tabindex="-1" aria-hidden="true">' . $img . '</a>'
							: '<span class="mmf__heading-figure">' . $img . '</span>';
					} elseif ( $img ) {
						$image = '<span class="mmf__heading-media">' . $img . '</span>';
					}
				}

				// Beside a picture the words need something of their own to wrap
				// inside: a bare run of text next to a picture cannot be made
				// narrower than its longest word, and a heading like
				// "Vandrerygsække" ran straight out of its column and over the
				// next one.
				$words = $image ? '<span class="mmf__heading-text">' . $text . '</span>' : $text;

				$out = $block['url']
					? '<a class="mmf__heading-link" href="' . esc_url( $block['url'] ) . '">' . $image . $icon . $words . '</a>'
					: $image . $icon . $words;

				return $above . '<' . $tag . ' class="mmf__heading' . ( $image ? ' mmf__heading--image' : '' ) . '">' . $out . '</' . $tag . '>';

			case 'list':
				$terms = SEOMAUME_Source::children( $block['source'] );
				if ( ! $terms ) {
					return '';
				}
				return self::term_list( $terms, $block );

			case 'links':
				if ( empty( $block['items'] ) ) {
					return '';
				}
				$html = '<ul class="mmf__list">';
				foreach ( $block['items'] as $li ) {
					$resolved = self::resolve( $li );
					if ( '' === $resolved['label'] ) {
						continue;
					}
					$html .= '<li class="mmf__list-item"><a class="mmf__list-link" href="' . esc_url( $resolved['url'] ) . '" ' . self::rel_attribute( $li ) . '>';
					$html .= SEOMAUME_Icons::render( isset( $li['icon'] ) ? $li['icon'] : array() );
					$html .= self::media_slot( true, $resolved['image'], $li );
					// A badge belongs to a link wherever the link lives. It rendered on
					// automatic panels and on top-level items, but not here — so a
					// hand-built panel could not mark anything as popular or new.
					$html .= '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $resolved['label'] ) . self::badge( $li ) . '</span>';
					if ( ! empty( $li['desc'] ) ) {
						$html .= '<span class="mmf__desc">' . esc_html( $li['desc'] ) . '</span>';
					}
					$html .= '</span></a></li>';
				}
				return $html . '</ul>';

			case 'image':
				if ( ! $block['image'] ) {
					return '';
				}
				$img = SEOMAUME_Media::image(
					$block['image'],
					array(
						'size'  => ! empty( $block['size'] ) ? $block['size'] : 'full',
						'class' => 'mmf__image',
						'alt'   => $block['alt'],
						'sizes' => '(max-width:768px) 90vw, 33vw',
					)
				);
				$fig = '<figure class="mmf__figure">';
				$fig .= $block['url'] ? '<a href="' . esc_url( $block['url'] ) . '">' . $img . '</a>' : $img;
				if ( $block['caption'] ) {
					$fig .= '<figcaption class="mmf__caption">' . esc_html( $block['caption'] ) . '</figcaption>';
				}
				return $fig . '</figure>';

			case 'section':
				// A visual grouping label. Deliberately not an anchor and not
				// a heading tag, so it groups links without adding a crawlable
				// link or a false document outline entry.
				return $block['text'] ? '<span class="mmf__section">' . esc_html( $block['text'] ) . '</span>' : '';

			case 'divider':
				return '<hr class="mmf__hr" />';

			case 'spacer':
				return '<div class="mmf__spacer" style="height:' . (int) $block['height'] . 'px" aria-hidden="true"></div>';

			case 'search':
				return self::search_block( $block );

			case 'widget':
				if ( empty( $block['sidebar'] ) || ! is_active_sidebar( $block['sidebar'] ) ) {
					return '';
				}
				ob_start();
				dynamic_sidebar( $block['sidebar'] );
				return '<div class="mmf__widget">' . ob_get_clean() . '</div>';

			case 'products':
				return self::products_block( $block );

			case 'promo':
				return self::promo_block( $block );

			case 'logo':
				if ( ! $block['image'] ) {
					return '';
				}
				$logo = SEOMAUME_Media::image(
					$block['image'],
					array(
						'size'   => ! empty( $block['size'] ) ? $block['size'] : 'full',
						'class'  => 'mmf__logo',
						'alt'    => $block['alt'],
						'inline' => ! empty( $block['inlineSvg'] ),
						'lazy'   => false,
					)
				);
				return $block['url']
					? '<a class="mmf__logo-link" href="' . esc_url( $block['url'] ) . '">' . $logo . '</a>'
					: '<span class="mmf__logo-link">' . $logo . '</span>';

			case 'button':
				return '<a class="mmf__button mmf__button--' . esc_attr( $block['variant'] ) . '" href="' . esc_url( $block['url'] ) . '">' . esc_html( $block['text'] ) . '</a>';

			case 'html':
				return '<div class="mmf__html">' . wp_kses_post( $block['html'] ) . '</div>';

			case 'shortcode':
				return '<div class="mmf__shortcode">' . do_shortcode( $block['shortcode'] ) . '</div>';

			case 'text':
			default:
				return '<div class="mmf__text">' . wp_kses_post( $block['text'] ) . '</div>';
		}
	}

	/**
	 * Product search form, scoped to products when WooCommerce is active.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	private static function search_block( $block ) {
		$placeholder = ! empty( $block['placeholder'] ) ? $block['placeholder'] : __( 'Search…', 'seomedseb-auto-mega-menu' );

		$html  = '<form role="search" method="get" class="mmf__search" action="' . esc_url( home_url( '/' ) ) . '">';
		$html .= '<label class="screen-reader-text" for="mmf-s-' . esc_attr( $block['id'] ) . '">' . esc_html( $placeholder ) . '</label>';
		$html .= '<input type="search" id="mmf-s-' . esc_attr( $block['id'] ) . '" class="mmf__search-input" name="s" placeholder="' . esc_attr( $placeholder ) . '" />';

		if ( ! empty( $block['productsOnly'] ) && class_exists( 'WooCommerce' ) ) {
			$html .= '<input type="hidden" name="post_type" value="product" />';
		}

		$html .= '<button type="submit" class="mmf__search-btn" aria-label="' . esc_attr__( 'Search', 'seomedseb-auto-mega-menu' ) . '"></button>';

		return $html . '</form>';
	}

	/**
	 * A small product grid pulled live from WooCommerce.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	private static function products_block( $block ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '';
		}

		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'posts_per_page'      => (int) $block['limit'],
			'ignore_sticky_posts' => true,
			'orderby'             => 'popularity' === $block['orderby'] ? 'meta_value_num' : $block['orderby'],
			'no_found_rows'       => true,
		);

		if ( 'popularity' === $block['orderby'] ) {
			$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['order']    = 'DESC';
		}

		if ( ! empty( $block['source']['id'] ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => $block['source']['kind'],
					'field'    => 'term_id',
					'terms'    => (int) $block['source']['id'],
				),
			);
		}

		if ( ! empty( $block['onSale'] ) && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$args['post__in'] = array_merge( array( 0 ), wc_get_product_ids_on_sale() );
		}

		$query = new WP_Query( $args );

		if ( ! $query->have_posts() ) {
			return '';
		}

		$html = '<div class="mmf__products" style="--mmf-prod-cols:' . (int) $block['columns'] . '">';

		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post );

			if ( ! $product ) {
				continue;
			}

			$html .= '<a class="mmf__product" href="' . esc_url( get_permalink( $post ) ) . '">';
			$html .= '<span class="mmf__product-media">' . SEOMAUME_Media::image( get_post_thumbnail_id( $post ), array( 'size' => 'woocommerce_thumbnail', 'class' => 'mmf__product-img' ) ) . '</span>';
			$html .= '<span class="mmf__product-title">' . esc_html( $product->get_name() ) . '</span>';

			if ( ! empty( $block['showPrice'] ) ) {
				$html .= '<span class="mmf__product-price">' . wp_kses_post( $product->get_price_html() ) . '</span>';
			}

			$html .= '</a>';
		}

		wp_reset_postdata();

		return $html . '</div>';
	}

	/**
	 * Editorial promo card — the image-led block a Shopify-style menu leans on.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	private static function promo_block( $block ) {
		$inner = '';

		if ( $block['image'] ) {
			$inner .= '<span class="mmf__promo-media">' . SEOMAUME_Media::image(
				$block['image'],
				array(
					'size'  => ! empty( $block['size'] ) ? $block['size'] : 'medium_large',
					'class' => 'mmf__promo-img',
					'sizes' => '(max-width:768px) 90vw, 300px',
				)
			) . '</span>';
		}

		$inner .= '<span class="mmf__promo-body">';

		if ( $block['eyebrow'] ) {
			$inner .= '<span class="mmf__promo-eyebrow">' . esc_html( $block['eyebrow'] ) . '</span>';
		}
		if ( $block['title'] ) {
			$inner .= '<span class="mmf__promo-title">' . esc_html( $block['title'] ) . '</span>';
		}
		if ( $block['text'] ) {
			$inner .= '<span class="mmf__promo-text">' . esc_html( $block['text'] ) . '</span>';
		}
		if ( $block['cta'] ) {
			$inner .= '<span class="mmf__promo-cta">' . esc_html( $block['cta'] ) . '</span>';
		}

		$inner .= '</span>';

		if ( ! $block['url'] ) {
			return '<div class="mmf__promo">' . $inner . '</div>';
		}

		$rel = self::rel_attribute( array( 'rel' => $block['rel'] ) );

		return '<a class="mmf__promo" href="' . esc_url( $block['url'] ) . '" ' . $rel . '>' . $inner . '</a>';
	}

	/**
	 * Render an auto-populated term list, applying per-term overrides.
	 *
	 * @param array $terms Terms.
	 * @param array $block Block config.
	 * @return string
	 */
	private static function term_list( $terms, $block ) {
		$overrides = isset( $block['overrides'] ) ? $block['overrides'] : array();

		$html = '<ul class="mmf__list' . ( ! empty( $block['showImages'] ) ? ' mmf__list--media' : '' ) . '">';

		foreach ( $terms as $term ) {
			$ov = isset( $overrides[ $term['id'] ] ) ? $overrides[ $term['id'] ] : array();

			if ( ! empty( $ov['hidden'] ) ) {
				continue;
			}

			$label = ! empty( $ov['label'] ) ? $ov['label'] : $term['label'];
			$image = ! empty( $ov['image'] ) ? $ov['image'] : $term['image'];
			$desc  = ! empty( $ov['desc'] ) ? $ov['desc'] : $term['description'];

			$html .= '<li class="mmf__list-item"><a class="mmf__list-link" href="' . esc_url( $term['url'] ) . '">';

			$term_icon = ! empty( $ov['icon'] ) ? $ov['icon'] : ( isset( $block['icon'] ) ? $block['icon'] : array() );
			$html     .= SEOMAUME_Icons::render( $term_icon );

			if ( ! empty( $block['showImages'] ) ) {
				$html .= self::media_slot(
					true,
					$image,
					array(),
					array( 'size' => ! empty( $block['imageSize'] ) ? $block['imageSize'] : self::default_size() )
				);
			}

			$html .= '<span class="mmf__list-text"><span class="mmf__label">' . esc_html( $label );

			if ( ! empty( $block['showCount'] ) ) {
				$html .= ' <span class="mmf__count">(' . (int) $term['count'] . ')</span>';
			}

			$html .= '</span>';

			if ( ! empty( $block['showDesc'] ) && $desc ) {
				$html .= '<span class="mmf__desc">' . esc_html( wp_trim_words( $desc, 12 ) ) . '</span>';
			}

			$html .= '</span></a>';

			if ( ! empty( $term['children'] ) ) {
				$html .= '<ul class="mmf__list mmf__list--nested">';
				foreach ( $term['children'] as $child ) {
					$c_ov = isset( $overrides[ $child['id'] ] ) ? $overrides[ $child['id'] ] : array();
					if ( ! empty( $c_ov['hidden'] ) ) {
						continue;
					}
					$c_label = ! empty( $c_ov['label'] ) ? $c_ov['label'] : $child['label'];
					$html   .= '<li class="mmf__list-item"><a class="mmf__list-link" href="' . esc_url( $child['url'] ) . '"><span class="mmf__list-text"><span class="mmf__label">' . esc_html( $c_label ) . '</span></span></a></li>';
				}
				$html .= '</ul>';
			}

			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	/**
	 * A badge with its own colours.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function badge( $item ) {
		$badge = isset( $item['badge'] ) ? $item['badge'] : array();

		if ( is_string( $badge ) ) {
			$badge = array( 'text' => $badge );
		}

		if ( empty( $badge['text'] ) ) {
			return '';
		}

		$style = '';

		if ( ! empty( $badge['bg'] ) ) {
			$style .= 'background:' . esc_attr( $badge['bg'] ) . ';';
		}
		if ( ! empty( $badge['color'] ) ) {
			$style .= 'color:' . esc_attr( $badge['color'] ) . ';';
		}

		return '<span class="mmf__badge"' . ( $style ? ' style="' . $style . '"' : '' ) . '>' . esc_html( $badge['text'] ) . '</span>';
	}

	/**
	 * The site's logo, or its name, for the top of the drawer.
	 *
	 * @return string
	 */
	private static function drawer_brand_fallback() {
		$logo_id = (int) get_theme_mod( 'custom_logo' );

		if ( $logo_id ) {
			$img = wp_get_attachment_image(
				$logo_id,
				'medium',
				false,
				array( 'class' => 'mmf__drawer-logo', 'alt' => get_bloginfo( 'name' ) )
			);

			if ( $img ) {
				return '<a class="mmf__drawer-home" href="' . esc_url( home_url( '/' ) ) . '">' . $img . '</a>';
			}
		}

		return '<a class="mmf__drawer-home mmf__drawer-name" href="' . esc_url( home_url( '/' ) ) . '">'
			. esc_html( get_bloginfo( 'name' ) ) . '</a>';
	}

	/**
	 * The thumbnail slot for one row in a list.
	 *
	 * Always returns something when thumbnails are on: the picture if there is
	 * one, an empty slot of the same size if there is not. An image id is not
	 * proof of an image — when the attachment has been deleted the media call
	 * returns nothing, and a row that renders an empty wrapper sits out of line
	 * with every other row in the column.
	 *
	 * @param bool  $enabled Whether thumbnails are switched on.
	 * @param int   $id      Attachment id, if any.
	 * @param array $context Item or override the picture belongs to.
	 * @param array $args    Extra arguments for the media call.
	 * @return string
	 */
	private static function media_slot( $enabled, $id, $context = array(), $args = array() ) {
		if ( ! $enabled ) {
			return '';
		}

		$markup = '';

		if ( $id ) {
			$markup = SEOMAUME_Media::image(
				$id,
				array_merge(
					array(
						'size'    => self::default_size(),
						'class'   => 'mmf__img--list',
						'display' => self::thumb_px(),
					),
					$args
				)
			);
		}

		unset( $context );

		return '' !== trim( $markup )
			? '<span class="mmf__list-media">' . $markup . '</span>'
			: '<span class="mmf__list-media mmf__list-media--empty" aria-hidden="true"></span>';
	}

	/**
	 * The pixel width a list thumbnail is actually drawn at.
	 *
	 * @return int
	 */
	private static function thumb_px() {
		$w = isset( self::$settings['style']['media']['linkImageWidth'] )
			? (int) self::$settings['style']['media']['linkImageWidth']
			: 0;

		// The width in CSS pixels, which is what sizes means. The browser
		// multiplies by the screen's density itself; doubling it here as
		// well sent a Retina screen four times the pixels it could show.
		return $w > 0 ? $w : 40;
	}

	/**
	 * Devices this item/block is hidden on.
	 *
	 * @param array $thing Item or block.
	 * @return array
	 */
	private static function hidden_list( $thing ) {
		return ! empty( $thing['hideOn'] ) && is_array( $thing['hideOn'] ) ? $thing['hideOn'] : array();
	}

	/**
	 * Visibility classes as a string, ready to append to a class attribute.
	 *
	 * @param array $thing Item or block.
	 * @return string
	 */
	private static function hidden_classes( $thing ) {
		$out = '';

		foreach ( self::hidden_list( $thing ) as $device ) {
			$out .= ' mmf-hide-' . sanitize_key( $device );
		}

		return $out;
	}

	/**
	 * Build the rel attribute.
	 *
	 * Nothing is added unless the user asked for it. Site-wide navigation
	 * links are ordinary internal links and should stay followable; the
	 * per-item override exists for the cases where that genuinely is not
	 * true, such as login pages or filtered URLs.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	/**
	 * The rel attribute, ready to sit inside a tag being built.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function rel_attribute( $item ) {
		$rel = self::rel_attr( $item );

		return $rel ? 'rel="' . esc_attr( $rel ) . '"' : '';
	}

	private static function rel_attr( $item ) {
		$rel = ! empty( $item['rel'] ) && is_array( $item['rel'] ) ? $item['rel'] : array();

		if ( ! empty( self::$settings['seo']['nofollowAll'] ) ) {
			$rel[] = 'nofollow';
		}

		if ( ! empty( $item['target'] ) ) {
			$rel[] = 'noopener';
		}

		$rel = array_unique( array_filter( $rel ) );

		return $rel ? 'rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '';
	}

	/**
	 * The expand indicator. Per-item style wins over the menu default.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function caret( $item ) {
		$style = ! empty( $item['caret'] ) ? $item['caret'] : ( ! empty( self::$settings['caret'] ) ? self::$settings['caret'] : 'chevron' );

		if ( 'none' === $style ) {
			return '';
		}

		if ( 'custom' === $style && ! empty( self::$settings['caretSvg'] ) ) {
			return '<span class="mmf__caret mmf__caret--custom" aria-hidden="true">' . SEOMAUME_Media::sanitize_svg( self::$settings['caretSvg'] ) . '</span>';
		}

		return '<span class="mmf__caret mmf__caret--' . esc_attr( $style ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Are images switched on for this item?
	 *
	 * @param array $item Item.
	 * @return bool
	 */
	private static function show_images( $item ) {
		if ( isset( $item['imageMode'] ) && 'none' === $item['imageMode'] ) {
			return false;
		}

		if ( isset( $item['showImage'] ) && ! $item['showImage'] ) {
			return false;
		}

		return ! empty( self::$settings['images']['enabled'] );
	}

	/**
	 * Render an item's image at the right size.
	 *
	 * @param int   $image Attachment id.
	 * @param array $item  Item.
	 * @return string
	 */
	private static function media( $image, $item ) {
		return SEOMAUME_Media::image(
			$image,
			array(
				'size'   => ! empty( $item['imageSize'] ) ? $item['imageSize'] : self::default_size(),
				'inline' => ! empty( self::$settings['images']['inlineSvg'] ),
				'lazy'   => ! empty( self::$settings['images']['lazy'] ),
			)
		);
	}

	/**
	 * The menu-wide default image size.
	 *
	 * @return string
	 */
	private static function default_size() {
		return ! empty( self::$settings['images']['defaultSize'] )
			? self::$settings['images']['defaultSize']
			: 'medium';
	}

	/**
	 * Merge stored overrides with live data from WordPress.
	 *
	 * Custom label/url always wins; anything left blank falls back to the
	 * live object, so renaming a category in WooCommerce updates the menu.
	 *
	 * @param array $item Item or link.
	 * @return array{label:string,url:string,image:int,description:string}
	 */
	private static function resolve( $item ) {
		$kind = isset( $item['source']['kind'] ) ? $item['source']['kind'] : 'custom';
		$id   = isset( $item['source']['id'] ) ? (int) $item['source']['id'] : 0;

		$live = ( 'custom' !== $kind && $id ) ? SEOMAUME_Source::resolve( $kind, $id ) : null;

		$mode = isset( $item['imageMode'] ) ? $item['imageMode'] : 'auto';

		if ( 'none' === $mode ) {
			$image = 0;
		} elseif ( 'custom' === $mode && ! empty( $item['image'] ) ) {
			$image = (int) $item['image'];
		} else {
			// Auto: the category's own thumbnail from WooCommerce, with a
			// manually chosen picture as fallback if there is no thumbnail.
			$image = $live && ! empty( $live['image'] )
				? (int) $live['image']
				: (int) ( isset( $item['image'] ) ? $item['image'] : 0 );
		}

		return array(
			'label'       => ! empty( $item['label'] ) ? $item['label'] : ( $live ? $live['label'] : '' ),
			'url'         => ! empty( $item['url'] ) ? $item['url'] : ( $live ? $live['url'] : '' ),
			'image'       => $image,
			'description' => isset( $item['description'] ) && '' !== $item['description'] ? $item['description'] : '',
		);
	}

}
