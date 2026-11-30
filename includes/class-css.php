<?php
/**
 * CSS engine.
 *
 * Walks the token registry and emits only the properties the user actually
 * set. Anything left empty is never printed, which is what makes "arv fra
 * temaet" real rather than a checkbox that writes the theme's colour back in.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Css
 */
class SEOMAUME_Css {

	/**
	 * Build all CSS for one menu.
	 *
	 * @param array $data Menu data.
	 * @return string
	 */
	public static function build( $data ) {
		$settings = $data['settings'];
		$id       = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$scope    = '.mmf--' . $id;

		$style      = isset( $settings['style'] ) ? $settings['style'] : array();
		$responsive = isset( $settings['responsive'] ) ? $settings['responsive'] : array();

		$css = '';

		$base = self::vars( $style ) . self::motion_vars( $settings );

		if ( $base ) {
			$css .= $scope . '{' . $base . '}';
		}

		$devices = SEOMAUME_Tokens::devices( $settings );

		foreach ( $devices as $device => $def ) {
			if ( 'base' === $device ) {
				continue;
			}

			// Per-device token overrides.
			if ( ! empty( $responsive[ $device ] ) ) {
				$vars = self::vars( $responsive[ $device ] );

				if ( $vars ) {
					$css .= '@media' . $def['query'] . '{' . $scope . '{' . $vars . '}}';
				}
			}

			// Per-device visibility. One rule per breakpoint, so any item or
			// block can be hidden on exactly the screens you choose while the
			// markup stays a single tree.
			$css .= '@media' . $def['query'] . '{' . $scope . ' .mmf-hide-' . $device . '{display:none !important;}}';
		}

		// Hiding on desktop means: hidden above the largest tablet breakpoint.
		$bp_map = SEOMAUME_Tokens::breakpoints( $settings );
		$css   .= '@media(min-width:' . ( (int) $bp_map['tabletLandscape'] + 1 ) . 'px){' . $scope . ' .mmf-hide-base{display:none !important;}}';

		$bp   = isset( $settings['breakpoint'] ) ? (int) $settings['breakpoint'] : 1024;
		$css .= '@media(max-width:' . $bp . 'px){' . $scope . '{--mmf-is-mobile:1;}}';

		// Collapse without JavaScript.
		//
		// The breakpoint is normally applied by a ResizeObserver, measuring the
		// menu's own container — the only truthful measurement inside an
		// embedded page. But a page builder renders its canvas without running
		// frontend scripts, so nothing ever collapsed there: the bar simply
		// wrapped onto three ragged lines in a narrow column, which is not what
		// the visitor sees and is not something anyone can design against.
		//
		// This is the same decision expressed in CSS, keyed on the viewport
		// rather than the container. Less accurate, which is why it steps aside
		// the moment the script announces itself by adding .mmf--js. Without
		// it, the menu shows a hamburger — the drawer cannot open without
		// scripting anyway, so the closed state is the honest one to render.
		//
		// It also removes the flash of a full-width bar before the script runs
		// on an ordinary page.
		$nojs  = $scope . ':not(.mmf--js)';
		$css  .= '@media(max-width:' . $bp . 'px){'
			. $nojs . '{display:inline-flex;width:auto;margin-left:0;background:none;border:0;border-radius:0;box-shadow:none;}'
			. $nojs . ' .mmf__bar{display:none;}'
			. $nojs . ' .mmf__burger{display:inline-flex;}'
			// And the drawer leaves the layout.
			//
			// Without the script it can never be opened anyway, and left in
			// place it still takes room: measured in a page builder's canvas,
			// the menu was 82px wide for a 42px button, so the button sat in
			// the left half of its own box and looked off-centre in a column
			// the shop had centred. The script does this itself once it runs;
			// this is the same thing for the canvas the site is designed in.
			. $nojs . ' .mmf__viewport,' . $nojs . ' .mmf__overlay{display:none;}'
			. '}';

		// Per-item overrides. Emitted as scoped rules rather than inline style
		// attributes so they can carry media queries and stay cacheable.
		if ( ! empty( $data['items'] ) ) {
			$css .= self::item_rules( $data['items'], $scope, $devices );
		}

		// A field for raw CSS used to live here. The directory no longer
		// permits a plugin to store and print arbitrary CSS: WordPress has its
		// own editor under Appearance → Customise → Additional CSS, which is
		// error-checked and far better tested than anything shipped here.

		/**
		 * Filter the generated CSS for a menu.
		 *
		 * @param string $css  CSS.
		 * @param array  $data Menu data.
		 */
		return apply_filters( 'seomaume_css', $css, $data );
	}

	/**
	 * An item with its own colours keeps them on its own page.
	 *
	 * The current-page state uses the menu-wide accent unless told otherwise.
	 * That suits plain text items, but on an item styled as a coloured button
	 * (a campaign item, a sale item) it painted, say, orange text on a pink
	 * gradient the moment a visitor opened that page. So when an item sets its
	 * own text colour or background but no current-page value, the
	 * current-page value follows the item's own. An explicit value still wins.
	 *
	 * @param array $style Item style (base or one device slice).
	 * @return array
	 */
	private static function own_active( $style ) {
		if ( empty( $style['top'] ) || ! is_array( $style['top'] ) ) {
			return $style;
		}

		$pairs = array(
			'color'      => 'colorActive',
			'background' => 'backgroundActive',
		);

		foreach ( $pairs as $own => $active ) {
			if ( isset( $style['top'][ $own ] ) && '' !== $style['top'][ $own ]
				&& ( ! isset( $style['top'][ $active ] ) || '' === $style['top'][ $active ] ) ) {
				$style['top'][ $active ] = $style['top'][ $own ];
			}
		}

		return $style;
	}

	/**
	 * Walk the tree and emit the CSS for any item that has its own styling.
	 *
	 * Because the variables land on the <li>, they cascade to that item's
	 * link, its caret and its whole panel — which is how a single item can be
	 * given, say, a yellow highlight without touching the rest of the bar.
	 *
	 * @param array  $items   Items.
	 * @param string $scope   Menu scope selector.
	 * @param array  $devices Device map.
	 * @return string
	 */
	private static function item_rules( $items, $scope, $devices ) {
		$css = '';

		foreach ( $items as $item ) {
			$sel = $scope . ' .mmf-i-' . $item['id'];

			$vars = '';

			if ( ! empty( $item['style'] ) ) {
				$vars .= self::vars( self::own_active( $item['style'] ) );
			}

			$vars .= self::panel_vars( $item );

			if ( $vars ) {
				$css .= $sel . '{' . $vars . '}';
			}

			if ( ! empty( $item['responsive'] ) ) {
				foreach ( $item['responsive'] as $device => $style ) {
					if ( empty( $devices[ $device ]['query'] ) ) {
						continue;
					}

					$dev_vars = self::vars( self::own_active( $style ) );

					if ( $dev_vars ) {
						$css .= '@media' . $devices[ $device ]['query'] . '{' . $sel . '{' . $dev_vars . '}}';
					}
				}
			}

			if ( ! empty( $item['children'] ) ) {
				$css .= self::item_rules( $item['children'], $scope, $devices );
			}
		}

		return $css;
	}

	/**
	 * Per-item panel geometry as variables.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function panel_vars( $item ) {
		if ( empty( $item['panel'] ) ) {
			return '';
		}

		$p   = $item['panel'];
		$out = '';

		$map = array(
			'customWidth' => '--mmf-panel-w',
			'minHeight'   => '--mmf-panel-minh',
			'maxHeight'   => '--mmf-panel-maxh',
			'offset'      => '--mmf-panel-offset',
		);

		foreach ( $map as $key => $var ) {
			if ( empty( $p[ $key ] ) ) {
				continue;
			}

			$value = $p[ $key ];

			if ( is_numeric( $value ) ) {
				$value .= 'px';
			}

			$out .= $var . ':' . self::safe( $value ) . ';';
		}

		return $out;
	}

	/**
	 * Variables that are not part of the token registry.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function motion_vars( $settings ) {
		$out = '';

		if ( isset( $settings['duration'] ) && '' !== $settings['duration'] ) {
			$out .= '--mmf-duration:' . (int) $settings['duration'] . 'ms;';
		}
		if ( ! empty( $settings['easing'] ) ) {
			$out .= '--mmf-ease:' . self::safe( $settings['easing'] ) . ';';
		}
		if ( isset( $settings['distance'] ) && '' !== $settings['distance'] ) {
			$out .= '--mmf-anim-distance:' . (int) $settings['distance'] . 'px;';
		}

		// The drawer needs its own timing: a slide across the screen wants a
		// longer, softer curve than a panel fading in place.
		if ( ! empty( $settings['mobile']['duration'] ) ) {
			$out .= '--mmf-drawer-duration:' . (int) $settings['mobile']['duration'] . 'ms;';
		}
		if ( ! empty( $settings['mobile']['easing'] ) ) {
			$out .= '--mmf-drawer-ease:' . self::safe( $settings['mobile']['easing'] ) . ';';
		}

		return $out;
	}

	/**
	 * Convert a style array into CSS variable declarations.
	 *
	 * @param array $style Style values keyed group => key => value.
	 * @return string
	 */
	public static function vars( $style ) {
		$flat = SEOMAUME_Tokens::flat();
		$out  = '';

		foreach ( $flat as $path => $token ) {
			list( $group, $key ) = explode( '.', $path );

			if ( ! isset( $style[ $group ][ $key ] ) ) {
				continue;
			}

			$value = $style[ $group ][ $key ];

			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}

			$value = self::format( $value, $token );

			if ( '' === $value ) {
				continue;
			}

			$out .= $token['var'] . ':' . $value . ';';
		}

		return $out;
	}

	/**
	 * Format a stored value for CSS output.
	 *
	 * @param mixed $value Value.
	 * @param array $token Token definition.
	 * @return string
	 */
	private static function format( $value, $token ) {
		$type = isset( $token['type'] ) ? $token['type'] : 'text';

		switch ( $type ) {

			case 'image':
				// "none" is how a breakpoint says off. An empty value means
				// "inherit from the width above", so without this there was no
				// way to show a watermark on desktop and hide it on a phone:
				// clearing the field inherited it back, and the literal word
				// produced url(none), which is invalid and inherited it back
				// too. With none the browser also skips the download.
				if ( 'none' === $value || 'off' === $value ) {
					return 'none';
				}

				$url = is_numeric( $value ) ? wp_get_attachment_image_url( (int) $value, 'full' ) : $value;
				return $url ? 'url(' . esc_url( $url ) . ')' : '';

			case 'size':
				if ( is_numeric( $value ) ) {
					return self::safe( $value . 'px' );
				}
				return self::safe( $value );

			case 'number':
				return is_numeric( $value ) ? (string) ( 0 + $value ) : '';

			case 'border':
				if ( is_array( $value ) ) {
					if ( empty( $value['width'] ) || 'none' === ( isset( $value['style'] ) ? $value['style'] : '' ) ) {
						return '';
					}
					$width = is_numeric( $value['width'] ) ? $value['width'] . 'px' : $value['width'];
					$bstyle = ! empty( $value['style'] ) ? $value['style'] : 'solid';
					$color = ! empty( $value['color'] ) ? $value['color'] : 'currentColor';
					return self::safe( $width . ' ' . $bstyle . ' ' . $color );
				}
				return self::safe( $value );

			case 'shadow':
				if ( is_array( $value ) ) {
					if ( empty( $value['color'] ) ) {
						return '';
					}
					return self::safe(
						sprintf(
							'%dpx %dpx %dpx %dpx %s',
							isset( $value['x'] ) ? (int) $value['x'] : 0,
							isset( $value['y'] ) ? (int) $value['y'] : 0,
							isset( $value['blur'] ) ? (int) $value['blur'] : 0,
							isset( $value['spread'] ) ? (int) $value['spread'] : 0,
							$value['color']
						)
					);
				}
				return self::safe( $value );

			case 'color':
			case 'font':
			case 'select':
			case 'text':
			default:
				return self::safe( $value );
		}
	}

	/**
	 * Prevent a value from escaping its declaration.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function safe( $value ) {
		$value = (string) $value;
		$value = str_replace( array( '}', '{', '<', '>', ';', '@import' ), '', $value );
		return trim( $value );
	}
}
