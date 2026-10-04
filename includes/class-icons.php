<?php
/**
 * Icons.
 *
 * A built-in stroke icon set so a menu can be given visual anchors without
 * installing Font Awesome or pasting SVG by hand. Everything is inline SVG
 * using currentColor, so icons inherit colour and can be styled per item.
 *
 * Users can also paste their own SVG or pick an SVG from the media library —
 * the built-in set is a starting point, not a limit.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Icons
 */
class SEOMAUME_Icons {

	/**
	 * The icon set, grouped for the picker.
	 *
	 * Each entry is the inner markup of a 24x24 viewBox using stroke.
	 *
	 * @return array
	 */
	public static function library() {
		$icons = array(

			'shop' => array(
				'label' => __( 'Shop', 'seomedseb-auto-mega-menu' ),
				'icons' => array(
					'cart'        => array( __( 'Cart', 'seomedseb-auto-mega-menu' ), '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 11.4a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 2-1.6L21 7H6"/>' ),
					'bag'         => array( __( 'Bag', 'seomedseb-auto-mega-menu' ), '<path d="M6 7h12l1 14H5L6 7z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/>' ),
					'tag'         => array( __( 'Price tag', 'seomedseb-auto-mega-menu' ), '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9z"/><circle cx="7.5" cy="7.5" r="1.2"/>' ),
					'percent'     => array( __( 'Offer', 'seomedseb-auto-mega-menu' ), '<line x1="19" y1="5" x2="5" y2="19"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/>' ),
					'gift'        => array( __( 'Gift card', 'seomedseb-auto-mega-menu' ), '<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M3 13h18M12 9v12"/><path d="M12 9S10 3 7.5 4.5 12 9 12 9zM12 9s2-6 4.5-4.5S12 9 12 9z"/>' ),
					'truck'       => array( __( 'Delivery', 'seomedseb-auto-mega-menu' ), '<path d="M2 6h11v10H2zM13 10h4l3 3v3h-7z"/><circle cx="6.5" cy="18.5" r="1.8"/><circle cx="17" cy="18.5" r="1.8"/>' ),
					'package'     => array( __( 'Parcel', 'seomedseb-auto-mega-menu' ), '<path d="M21 8.5 12 3 3 8.5v7L12 21l9-5.5z"/><path d="M3 8.5 12 14l9-5.5M12 14v7"/>' ),
					'card'        => array( __( 'Payment', 'seomedseb-auto-mega-menu' ), '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>' ),
					'star'        => array( __( 'Popular', 'seomedseb-auto-mega-menu' ), '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>' ),
					'heart'       => array( __( 'Favourite', 'seomedseb-auto-mega-menu' ), '<path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 8a4.5 4.5 0 0 1 7 2.5c0 5-7 9.5-7 9.5z"/>' ),
					'flame'       => array( __( 'Hot', 'seomedseb-auto-mega-menu' ), '<path d="M12 3s5 4 5 9a5 5 0 0 1-10 0c0-2 1-3 1-3s1 1.5 2 1.5S12 6 12 3z"/>' ),
					'sparkle'     => array( __( 'New', 'seomedseb-auto-mega-menu' ), '<path d="M12 3v6M12 15v6M3 12h6M15 12h6"/><path d="m6.5 6.5 3 3M14.5 14.5l3 3M17.5 6.5l-3 3M9.5 14.5l-3 3"/>' ),
				),
			),

			'apparel' => array(
				'label' => __( 'Clothing and gear', 'seomedseb-auto-mega-menu' ),
				'icons' => array(
					'shirt'      => array( __( 'T-shirt', 'seomedseb-auto-mega-menu' ), '<path d="M8 3 4 5.5 6 10l2-1v11h8V9l2 1 2-4.5L16 3l-2 2h-4z"/>' ),
					'jacket'     => array( __( 'Jacket', 'seomedseb-auto-mega-menu' ), '<path d="M8 3 4 6v14h16V6l-4-3-4 3z"/><path d="M12 6v14"/>' ),
					'trousers'   => array( __( 'Trousers', 'seomedseb-auto-mega-menu' ), '<path d="M7 3h10l-1 18h-4l-.5-9-.5 9H7z"/>' ),
					'shoe'       => array( __( 'Shoes', 'seomedseb-auto-mega-menu' ), '<path d="M2 17v-5h4l3 2h6a5 5 0 0 1 5 3v2H2z"/><path d="M6 12V8"/>' ),
					'backpack'   => array( __( 'Backpack', 'seomedseb-auto-mega-menu' ), '<path d="M6 9a6 6 0 0 1 12 0v12H6z"/><path d="M9 9V6a3 3 0 0 1 6 0v3M9 14h6"/>' ),
					'hat'        => array( __( 'Hat/cap', 'seomedseb-auto-mega-menu' ), '<path d="M3 16a9 9 0 0 1 18 0z"/><path d="M12 7V4"/>' ),
					'glasses'    => array( __( 'Glasses', 'seomedseb-auto-mega-menu' ), '<circle cx="6" cy="14" r="3.5"/><circle cx="18" cy="14" r="3.5"/><path d="M9.5 14h5M2.5 12 5 8M21.5 12 19 8"/>' ),
					'watch'      => array( __( 'Watch', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="12" r="5.5"/><path d="M12 9.5V12l1.8 1.2M9 6.5 9.5 3h5l.5 3.5M9 17.5l.5 3.5h5l.5-3.5"/>' ),
				),
			),

			'outdoor' => array(
				'label' => __( 'Outdoor', 'seomedseb-auto-mega-menu' ),
				'icons' => array(
					'tent'       => array( __( 'Tent', 'seomedseb-auto-mega-menu' ), '<path d="M12 4 3 20h18z"/><path d="M12 4v16M8 20l4-7 4 7"/>' ),
					'mountain'   => array( __( 'Mountain', 'seomedseb-auto-mega-menu' ), '<path d="m3 20 6-11 3.5 6 2-3.5L21 20z"/>' ),
					'compass'    => array( __( 'Compass', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>' ),
					'tree'       => array( __( 'Forest', 'seomedseb-auto-mega-menu' ), '<path d="M12 3 6 12h3l-3 5h12l-3-5h3z"/><path d="M12 17v4"/>' ),
					'flashlight' => array( __( 'Torch', 'seomedseb-auto-mega-menu' ), '<path d="M9 3h6v4l-1.5 3v11h-3V10L9 7z"/><path d="M10.5 13h3"/>' ),
					'snow'       => array( __( 'Winter', 'seomedseb-auto-mega-menu' ), '<path d="M12 2v20M2 12h20M5 5l14 14M19 5 5 19"/>' ),
					'droplet'    => array( __( 'Waterproof', 'seomedseb-auto-mega-menu' ), '<path d="M12 3s6 6.5 6 10a6 6 0 0 1-12 0c0-3.5 6-10 6-10z"/>' ),
					'sun'        => array( __( 'Summer', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>' ),
					'binoculars' => array( __( 'Binoculars', 'seomedseb-auto-mega-menu' ), '<circle cx="6" cy="16" r="3.5"/><circle cx="18" cy="16" r="3.5"/><path d="M9.5 16h5M6 12.5V5h3v7.5M18 12.5V5h-3v7.5"/>' ),
					'shield'     => array( __( 'Military', 'seomedseb-auto-mega-menu' ), '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>' ),
				),
			),

			'ui' => array(
				'label' => __( 'Interface', 'seomedseb-auto-mega-menu' ),
				'icons' => array(
					'search'     => array( __( 'Search', 'seomedseb-auto-mega-menu' ), '<circle cx="11" cy="11" r="7"/><line x1="16" y1="16" x2="21" y2="21"/>' ),
					'user'       => array( __( 'Account', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>' ),
					'home'       => array( __( 'Home', 'seomedseb-auto-mega-menu' ), '<path d="m3 11 9-8 9 8"/><path d="M6 10v11h12V10"/>' ),
					'grid'       => array( __( 'All categories', 'seomedseb-auto-mega-menu' ), '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>' ),
					'list'       => array( __( 'List', 'seomedseb-auto-mega-menu' ), '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>' ),
					'filter'     => array( __( 'Filter', 'seomedseb-auto-mega-menu' ), '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>' ),
					'phone'      => array( __( 'Phone', 'seomedseb-auto-mega-menu' ), '<path d="M5 3h4l2 5-2.5 1.5a12 12 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>' ),
					'mail'       => array( __( 'Contact', 'seomedseb-auto-mega-menu' ), '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="m2 7 10 6 10-6"/>' ),
					'pin'        => array( __( 'Store', 'seomedseb-auto-mega-menu' ), '<path d="M12 21s7-6 7-11a7 7 0 1 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>' ),
					'clock'      => array( __( 'Opening hours', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>' ),
					'info'       => array( __( 'Info', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>' ),
					'award'      => array( __( 'Quality', 'seomedseb-auto-mega-menu' ), '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-2.5 5 2.5-1.5-7"/>' ),
					'refresh'    => array( __( 'Returns', 'seomedseb-auto-mega-menu' ), '<path d="M20 12a8 8 0 1 1-2.5-5.8"/><path d="M20 4v5h-5"/>' ),
					'arrow'      => array( __( 'Arrow right', 'seomedseb-auto-mega-menu' ), '<path d="M4 12h15M13 6l6 6-6 6"/>' ),
				),
			),
		);

		/**
		 * Filter the icon library. Add your own set here and it appears in the
		 * picker automatically.
		 *
		 * @param array $icons Icon library.
		 */
		return apply_filters( 'seomaume_icons', $icons );
	}

	/**
	 * Flat map of slug => inner SVG markup.
	 *
	 * @return array
	 */
	public static function flat() {
		static $flat = null;

		if ( null !== $flat ) {
			return $flat;
		}

		$flat = array();

		foreach ( self::library() as $group ) {
			foreach ( $group['icons'] as $slug => $def ) {
				$flat[ $slug ] = $def[1];
			}
		}

		return $flat;
	}

	/**
	 * The library shaped for the picker UI: slug, label and full SVG.
	 *
	 * @return array
	 */
	public static function for_picker() {
		$out = array();

		foreach ( self::library() as $key => $group ) {
			$icons = array();

			foreach ( $group['icons'] as $slug => $def ) {
				$icons[] = array(
					'slug'  => $slug,
					'label' => $def[0],
					'svg'   => self::wrap( $def[1] ),
				);
			}

			$out[] = array(
				'key'   => $key,
				'label' => $group['label'],
				'icons' => $icons,
			);
		}

		return $out;
	}

	/**
	 * Wrap inner markup in an SVG element.
	 *
	 * @param string $inner Inner markup.
	 * @return string
	 */
	private static function wrap( $inner ) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
	}

	/**
	 * Render an icon definition.
	 *
	 * @param array $icon {
	 *     @type string $type  library | svg | media | none.
	 *     @type string $value Slug, raw SVG, or attachment id.
	 * }
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function render( $icon, $class = '' ) {
		if ( empty( $icon ) ) {
			return '';
		}

		// Legacy: a bare string was a CSS class name.
		if ( is_string( $icon ) ) {
			return $icon ? '<span class="mmf__icon ' . esc_attr( $icon . ' ' . $class ) . '" aria-hidden="true"></span>' : '';
		}

		$type  = isset( $icon['type'] ) ? $icon['type'] : 'none';
		$value = isset( $icon['value'] ) ? $icon['value'] : '';

		if ( 'none' === $type || '' === $value ) {
			return '';
		}

		$wrapper = 'mmf__icon ' . $class;

		switch ( $type ) {

			case 'library':
				$flat = self::flat();
				$slug = sanitize_key( $value );

				if ( ! isset( $flat[ $slug ] ) ) {
					return '';
				}

				return '<span class="' . esc_attr( $wrapper ) . '" aria-hidden="true">' . self::wrap( $flat[ $slug ] ) . '</span>';

			case 'svg':
				return '<span class="' . esc_attr( $wrapper ) . '" aria-hidden="true">' . SEOMAUME_Media::sanitize_svg( $value ) . '</span>';

			case 'media':
				return '<span class="' . esc_attr( $wrapper ) . '" aria-hidden="true">' . SEOMAUME_Media::image(
					(int) $value,
					array( 'size' => 'thumbnail', 'inline' => true, 'class' => 'mmf__icon-img' )
				) . '</span>';

			case 'class':
				return '<span class="' . esc_attr( $wrapper . ' ' . sanitize_text_field( $value ) ) . '" aria-hidden="true"></span>';
		}

		return '';
	}
}
