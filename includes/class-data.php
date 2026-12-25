<?php
/**
 * Data layer: schema, defaults, sanitisation and persistence of a menu tree.
 *
 * The tree is stored as JSON so the whole structure can be diffed, exported,
 * imported and versioned without a bespoke table.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Data
 */
class SEOMAUME_Data {

	const SCHEMA_VERSION = 1;

	/**
	 * Default settings for a brand new menu.
	 *
	 * Every colour/size default is intentionally `inherit` or unset so the
	 * active theme cascades through until the user overrides it.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'schema'     => self::SCHEMA_VERSION,
			'trigger'    => 'hover',
			'animation'  => 'fade-down',
			'duration'   => 240,
			'distance'   => 8,
			'easing'     => 'cubic-bezier(.2,.8,.2,1)',
			'hoverDelay' => 90,
			'closeDelay' => 220,
			'breakpoint' => 1024,
			'underline'  => 'none',
			'barOverflow'=> 'wrap',
			// 'page' prints the panels in every page; 'file' keeps them in one
			// static file that is fetched afterwards. See SEOMAUME_Panels.
			'panelLoad'  => 'page',
			'imageHover' => 'none',
			'mobile'     => array(
				'mode'      => 'drawer',
				'position'  => 'right',
				'animation' => 'slide',
				'nav'       => 'hybrid',
				'tap'       => 'expand',
				'duration'  => 260,
				'easing'    => 'cubic-bezier(.32,.72,0,1)',
				// 'same' follows the motion curve both ways; 'pro' arrives fast, lands
				// softly, leaves quicker and brings the items in one by one.
				'motion'    => 'same',
				'header'    => array(),
				'footer'    => array(),
			),
			'hamburger'  => array(
				'style'  => 'squeeze',
				// What the icon looks like at rest; style is what it turns into.
				'shape'  => 'classic',
				'hover'  => 'none',
				'halo'   => false,
				// The drawer's close button lands where the hamburger was.
				'closeAtBurger' => true,
				'close'  => 'circle',
				'toggle' => 'bare',
			),
			'images'     => array(
				'enabled'     => true,
				// Where the pictures sit in a panel: one on each category, as
				// before, one on each group's heading, or both.
				'placement'   => 'links',
				'defaultSize' => 'medium',
				'inlineSvg'   => true,
				'lazy'        => true,
			),
			'caret'      => 'chevron',
			'caretSvg'   => '',
			'breakpoints'=> SEOMAUME_Tokens::breakpoints(),
			'seo'        => array(
				'nofollowAll'   => false,
				'ariaLabel'     => '',
				// 'schema' used to live here: a switch that promised
				// schema.org markup and that nothing ever read. A setting that
				// does nothing is worse than a missing one, because it is
				// believed. Removed rather than left standing; if navigation
				// markup is wanted, it should be written and then switched.
			),
			'style'      => self::default_style(),
			'responsive' => array(
				'laptop' => array(),
				'tablet' => array(),
				'mobile' => array(),
			),
		);
	}

	/**
	 * Default style values.
	 *
	 * Deliberately empty: an unset token is never written to CSS, so the
	 * active theme's own typography and colours come through untouched until
	 * the user decides otherwise.
	 *
	 * @return array
	 */
	public static function default_style() {
		$out = array();

		foreach ( array_keys( SEOMAUME_Tokens::groups() ) as $group ) {
			$out[ $group ] = array();
		}

		return $out;
	}

	/**
	 * A blank item.
	 *
	 * @param array $args Overrides.
	 * @return array
	 */
	public static function default_item( $args = array() ) {
		return wp_parse_args(
			$args,
			array(
				'id'          => self::uid( 'item' ),
				'type'        => 'link',
				'label'       => __( 'New item', 'seomedseb-auto-mega-menu' ),
				'rel'         => array(),
				'caret'       => '',
				'hideOn'      => array(),
				'style'       => array(),
				'responsive'  => array(),
				'panel'       => array(),
				'source'      => array( 'kind' => 'custom', 'id' => 0 ),
				'url'         => '',
				'description' => '',
				'image'       => 0,
				'imageSize'   => '',
				'showImage'   => true,
				'icon'        => array( 'type' => 'none', 'value' => '' ),
				'iconPos'     => 'before',
				'badge'       => array( 'text' => '', 'bg' => '', 'color' => '' ),
				'imageMode'   => 'auto',
				'target'      => '',
				'cssClass'    => '',
				'megamenu'    => array(
					'enabled' => true,
					'mode'    => 'auto',
					'layout'  => 'grid',
					'width'   => 'auto',
					'auto'    => array(
						'columns'      => 'auto',
						'maxColumns'   => 5,
						'packing'      => 'pack',
						'depth'        => 2,
						'childLimit'   => 'auto',
						'maxRows'      => 14,
						'orderby'      => 'menu_order',
						'showImages'   => false,
						'linkImages'   => true,
						'headingLinks' => true,
						'viewAll'      => true,
					),
					'rows'    => array(),
				),
				'children'    => array(),
			)
		);
	}

	/**
	 * Generate a short unique id.
	 *
	 * @param string $prefix Prefix.
	 * @return string
	 */
	public static function uid( $prefix = 'x' ) {
		return $prefix . '_' . substr( md5( uniqid( '', true ) ), 0, 8 );
	}

	/**
	 * Read a menu tree.
	 *
	 * @param int $menu_id Post ID.
	 * @return array{settings:array,items:array}
	 */
	public static function get( $menu_id ) {
		$raw = get_post_meta( $menu_id, SEOMAUME_Post_Type::META_TREE, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$data['settings'] = self::merge_settings( isset( $data['settings'] ) ? $data['settings'] : array() );
		$data['items']    = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
		$data['id']       = (int) $menu_id;
		$data['title']    = get_the_title( $menu_id );

		return $data;
	}

	/**
	 * Deep merge stored settings over the defaults.
	 *
	 * @param array $settings Stored settings.
	 * @return array
	 */
	public static function merge_settings( $settings ) {
		$defaults = self::default_settings();
		return self::deep_merge( $defaults, is_array( $settings ) ? $settings : array() );
	}

	/**
	 * Recursive array merge where scalar values from $override win.
	 *
	 * @param array $base     Base array.
	 * @param array $override Override array.
	 * @return array
	 */
	public static function deep_merge( $base, $override ) {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! self::is_list( $value ) ) {
				$base[ $key ] = self::deep_merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Links per column: automatic, every one of them, or a fixed number.
	 *
	 * @param mixed $value Value.
	 * @return string|int
	 */
	public static function child_limit( $value ) {
		if ( 'all' === $value ) {
			return 'all';
		}

		if ( '' === $value || null === $value || 'auto' === $value ) {
			return 'auto';
		}

		return max( 1, min( 100, absint( $value ) ) );
	}

	/**
	 * Sanitise a settings key while preserving case.
	 *
	 * WordPress's sanitize_key() lowercases, which silently renamed every
	 * camelCase token — fontSize became fontsize, maxWidth became maxwidth —
	 * so they no longer matched the registry and were dropped from the CSS the
	 * moment a menu was saved. Styling appeared to work until you reloaded.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function sanitize_setting_key( $key ) {
		return preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key );
	}

	/**
	 * PHP 7.4 compatible array_is_list().
	 *
	 * @param array $arr Array.
	 * @return bool
	 */
	public static function is_list( $arr ) {
		if ( array() === $arr ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/**
	 * Persist a menu tree.
	 *
	 * @param int   $menu_id Post ID.
	 * @param array $data    Tree data.
	 * @return bool
	 */
	public static function save( $menu_id, $data ) {
		$clean = array(
			'settings' => self::sanitize_settings( isset( $data['settings'] ) ? $data['settings'] : array() ),
			'items'    => self::sanitize_items( isset( $data['items'] ) ? $data['items'] : array(), 1 ),
		);

		$saved = (bool) update_post_meta(
			$menu_id,
			SEOMAUME_Post_Type::META_TREE,
			wp_slash( wp_json_encode( $clean ) )
		);

		/**
		 * Fires after a menu is saved, so caches can be invalidated.
		 *
		 * After, and not a line earlier: this used to run before the menu was
		 * written, and a page view landing in between rendered the old menu and
		 * stored it under the new version, where it stayed for a day.
		 *
		 * The CSS transient is not deleted by name here any more. It is keyed
		 * on the same token as the markup cache, and the listener on this hook
		 * bumps that token — so both are invalidated by one act, and a key
		 * deleted by hand can no longer drift out of step with the key that is
		 * actually written.
		 *
		 * @param int $menu_id Menu id.
		 */
		do_action( 'seomaume_menu_saved', $menu_id );

		return $saved;
	}

	/**
	 * Recursively sanitise items, hard-capping the tree at 3 levels.
	 *
	 * @param array $items Items.
	 * @param int   $depth Current depth (1-indexed).
	 * @return array
	 */
	public static function sanitize_items( $items, $depth = 1 ) {
		$out = array();

		if ( ! is_array( $items ) || $depth > 3 ) {
			return $out;
		}

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$clean = array(
				'id'          => sanitize_key( isset( $item['id'] ) ? $item['id'] : self::uid( 'item' ) ),
				'type'        => self::item_type( isset( $item['type'] ) ? $item['type'] : 'link' ),
				'label'       => isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '',
				'rel'         => self::sanitize_rel( isset( $item['rel'] ) ? $item['rel'] : array() ),
				'caret'       => isset( $item['caret'] ) ? sanitize_key( $item['caret'] ) : '',
				'hideOn'      => self::sanitize_devices( isset( $item['hideOn'] ) ? $item['hideOn'] : array() ),
				'style'       => self::sanitize_style( isset( $item['style'] ) ? $item['style'] : array() ),
				'responsive'  => self::sanitize_responsive( isset( $item['responsive'] ) ? $item['responsive'] : array() ),
				'panel'       => self::sanitize_panel_geometry( isset( $item['panel'] ) ? $item['panel'] : array() ),
				'description' => isset( $item['description'] ) ? wp_kses_post( $item['description'] ) : '',
				'url'         => isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '',
				'image'       => isset( $item['image'] ) ? absint( $item['image'] ) : 0,
				'imageSize'   => isset( $item['imageSize'] ) ? sanitize_key( $item['imageSize'] ) : '',
				'imageMode'   => self::image_mode( isset( $item['imageMode'] ) ? $item['imageMode'] : 'auto' ),
				'showImage'   => ! isset( $item['showImage'] ) || ! empty( $item['showImage'] ),
				'icon'        => self::sanitize_icon( isset( $item['icon'] ) ? $item['icon'] : array() ),
				'iconPos'     => isset( $item['iconPos'] ) ? sanitize_key( $item['iconPos'] ) : 'before',
				'badge'       => self::sanitize_badge( isset( $item['badge'] ) ? $item['badge'] : '' ),
				'target'      => ! empty( $item['target'] ) ? '_blank' : '',
				'cssClass'    => isset( $item['cssClass'] ) ? sanitize_html_class( $item['cssClass'] ) : '',
				'source'      => array(
					'kind' => isset( $item['source']['kind'] ) ? sanitize_key( $item['source']['kind'] ) : 'custom',
					'id'   => isset( $item['source']['id'] ) ? absint( $item['source']['id'] ) : 0,
				),
				'megamenu'    => self::sanitize_megamenu( isset( $item['megamenu'] ) ? $item['megamenu'] : array() ),
				'children'    => self::sanitize_items( isset( $item['children'] ) ? $item['children'] : array(), $depth + 1 ),
			);

			$out[] = $clean;
		}

		return $out;
	}

	/**
	 * Sanitise an icon reference.
	 *
	 * @param mixed $icon Icon.
	 * @return array
	 */
	public static function sanitize_icon( $icon ) {
		// Legacy string form was a CSS class.
		if ( is_string( $icon ) ) {
			return $icon
				? array( 'type' => 'class', 'value' => sanitize_text_field( $icon ) )
				: array( 'type' => 'none', 'value' => '' );
		}

		if ( ! is_array( $icon ) ) {
			return array( 'type' => 'none', 'value' => '' );
		}

		$type    = isset( $icon['type'] ) ? sanitize_key( $icon['type'] ) : 'none';
		$allowed = array( 'none', 'library', 'svg', 'media', 'class' );

		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'none';
		}

		$value = isset( $icon['value'] ) ? $icon['value'] : '';

		switch ( $type ) {
			case 'library':
				$value = sanitize_key( $value );
				break;
			case 'media':
				$value = absint( $value );
				break;
			case 'svg':
				$value = SEOMAUME_Media::sanitize_svg( (string) $value );
				break;
			case 'class':
				$value = sanitize_text_field( (string) $value );
				break;
			default:
				$value = '';
		}

		return array( 'type' => $type, 'value' => $value );
	}

	/**
	 * Sanitise a style map (group => key => value) against the token registry.
	 * Unknown keys are dropped, so a style map can never inject CSS.
	 *
	 * @param array $style Style map.
	 * @return array
	 */
	public static function sanitize_style( $style ) {
		if ( ! is_array( $style ) ) {
			return array();
		}

		$flat  = SEOMAUME_Tokens::flat();
		$clean = array();

		foreach ( $style as $group => $tokens ) {
			if ( ! is_array( $tokens ) ) {
				continue;
			}

			$group = self::sanitize_setting_key( $group );

			foreach ( $tokens as $key => $value ) {
				$key = self::sanitize_setting_key( $key );

				if ( ! isset( $flat[ $group . '.' . $key ] ) ) {
					continue;
				}

				if ( '' === $value || null === $value ) {
					continue;
				}

				$clean[ $group ][ $key ] = is_array( $value )
					? array_map( 'sanitize_text_field', $value )
					: sanitize_text_field( (string) $value );
			}
		}

		return $clean;
	}

	/**
	 * Sanitise a per-device style map.
	 *
	 * @param array $responsive Responsive map.
	 * @return array
	 */
	public static function sanitize_responsive( $responsive ) {
		if ( ! is_array( $responsive ) ) {
			return array();
		}

		$devices = array_keys( SEOMAUME_Tokens::devices() );
		$clean   = array();

		foreach ( $responsive as $device => $style ) {
			$device = sanitize_key( $device );

			if ( ! in_array( $device, $devices, true ) ) {
				continue;
			}

			$style = self::sanitize_style( $style );

			if ( $style ) {
				$clean[ $device ] = $style;
			}
		}

		return $clean;
	}

	/**
	 * Per-item panel geometry: how this one dropdown sits and how big it is.
	 *
	 * @param array $panel Panel geometry.
	 * @return array
	 */
	public static function sanitize_panel_geometry( $panel ) {
		if ( ! is_array( $panel ) ) {
			return array();
		}

		$widths = array( '', 'inherit', 'auto', 'full', 'container', 'custom', 'fit' );
		$aligns = array( '', 'left', 'center', 'right', 'stretch' );

		$width = isset( $panel['width'] ) ? (string) $panel['width'] : '';
		$align = isset( $panel['align'] ) ? (string) $panel['align'] : '';

		return array(
			'width'     => in_array( $width, $widths, true ) ? $width : '',
			'customWidth' => isset( $panel['customWidth'] ) ? sanitize_text_field( $panel['customWidth'] ) : '',
			'minHeight' => isset( $panel['minHeight'] ) ? sanitize_text_field( $panel['minHeight'] ) : '',
			'maxHeight' => isset( $panel['maxHeight'] ) ? sanitize_text_field( $panel['maxHeight'] ) : '',
			'align'     => in_array( $align, $aligns, true ) ? $align : '',
			'offset'    => isset( $panel['offset'] ) ? sanitize_text_field( $panel['offset'] ) : '',
		);
	}

	/**
	 * Badges carry their own colours, so one item can be green "POPULÆR" and
	 * the next red "UDSALG" without touching global styling.
	 *
	 * @param mixed $badge Badge.
	 * @return array
	 */
	public static function sanitize_badge( $badge ) {
		// Older data stored a plain string.
		if ( is_string( $badge ) ) {
			return array( 'text' => sanitize_text_field( $badge ), 'bg' => '', 'color' => '' );
		}

		if ( ! is_array( $badge ) ) {
			return array( 'text' => '', 'bg' => '', 'color' => '' );
		}

		return array(
			'text'  => isset( $badge['text'] ) ? sanitize_text_field( $badge['text'] ) : '',
			'bg'    => isset( $badge['bg'] ) ? sanitize_text_field( $badge['bg'] ) : '',
			'color' => isset( $badge['color'] ) ? sanitize_text_field( $badge['color'] ) : '',
		);
	}

	/**
	 * Where an item's image comes from.
	 *
	 * auto   — use the WooCommerce category thumbnail (the default; nothing to
	 *          configure, and it follows the category if you change it there).
	 * custom — a picture chosen here instead.
	 * none   — no image for this one item.
	 *
	 * @param string $mode Mode.
	 * @return string
	 */
	public static function image_mode( $mode ) {
		$mode = sanitize_key( $mode );
		return in_array( $mode, array( 'auto', 'custom', 'none' ), true ) ? $mode : 'auto';
	}

	/**
	 * Allowed item types. A "section" is a label that renders as plain text
	 * rather than an anchor, so it can group links without adding a crawlable
	 * link or a tab stop.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function item_type( $type ) {
		$allowed = array( 'link', 'section', 'divider', 'spacer', 'button' );
		$type    = sanitize_key( $type );

		return in_array( $type, $allowed, true ) ? $type : 'link';
	}

	/**
	 * Sanitise rel attribute tokens.
	 *
	 * @param array $rel Rel values.
	 * @return array
	 */
	public static function sanitize_rel( $rel ) {
		$allowed = array( 'nofollow', 'sponsored', 'ugc', 'noopener', 'noreferrer' );

		if ( ! is_array( $rel ) ) {
			return array();
		}

		return array_values( array_intersect( array_map( 'sanitize_key', $rel ), $allowed ) );
	}

	/**
	 * Sanitise a list of device keys (used for per-breakpoint visibility).
	 *
	 * @param array $devices Device keys.
	 * @return array
	 */
	public static function sanitize_devices( $devices ) {
		if ( ! is_array( $devices ) ) {
			return array();
		}

		$allowed = array_keys( SEOMAUME_Tokens::devices() );

		return array_values( array_intersect( array_map( 'sanitize_key', $devices ), $allowed ) );
	}

	/**
	 * Sanitise the mega panel definition of a single item.
	 *
	 * @param array $mm Panel data.
	 * @return array
	 */
	public static function sanitize_megamenu( $mm ) {
		if ( ! is_array( $mm ) ) {
			$mm = array();
		}

		$layout  = isset( $mm['layout'] ) ? (string) $mm['layout'] : 'grid';
		$layouts = array( 'grid', 'columns', 'flyout', 'tabs' );

		$out = array(
			'enabled' => ! empty( $mm['enabled'] ),
			'mode'    => ( isset( $mm['mode'] ) && 'manual' === $mm['mode'] ) ? 'manual' : 'auto',
			'layout'  => in_array( $layout, $layouts, true ) ? $layout : 'grid',
			'width'   => isset( $mm['width'] ) ? sanitize_key( $mm['width'] ) : 'inherit',
			'auto'    => self::sanitize_auto( isset( $mm['auto'] ) ? $mm['auto'] : array() ),
			'rows'    => array(),
		);

		if ( empty( $mm['rows'] ) || ! is_array( $mm['rows'] ) ) {
			return $out;
		}

		foreach ( $mm['rows'] as $row ) {
			// A second order, for the drawer. The source order is what the
			// browser flows into columns on a wide screen and it is also the
			// order of the list on a phone — one list doing two jobs. A shop
			// that wants a group high in a panel and low in the drawer needs
			// to be able to say so.
			$mobile_order = array();

			foreach ( ( isset( $row['mobileOrder'] ) ? (array) $row['mobileOrder'] : array() ) as $id ) {
				$id = sanitize_key( $id );

				if ( $id ) {
					$mobile_order[] = $id;
				}
			}

			$clean_row = array(
				'id'          => sanitize_key( isset( $row['id'] ) ? $row['id'] : self::uid( 'row' ) ),
				'mobileOrder' => $mobile_order,
				'columns'     => array(),
			);

			if ( ! empty( $row['columns'] ) && is_array( $row['columns'] ) ) {
				foreach ( $row['columns'] as $col ) {
					$clean_col = array(
						'id'     => sanitize_key( isset( $col['id'] ) ? $col['id'] : self::uid( 'col' ) ),
						'span'   => max( 1, min( 12, isset( $col['span'] ) ? absint( $col['span'] ) : 3 ) ),
						// Where this group sits, if anyone has said. Zero means
						// "wherever there is room" — the two can be mixed, so a
						// shop can pin the three that matter and leave the rest
						// to fall in around them.
						'place'  => array(
							'col' => isset( $col['place']['col'] ) ? min( 12, absint( $col['place']['col'] ) ) : 0,
							'pos' => isset( $col['place']['pos'] ) ? min( 24, absint( $col['place']['pos'] ) ) : 0,
						),
						'blocks' => array(),
					);

					if ( ! empty( $col['blocks'] ) && is_array( $col['blocks'] ) ) {
						foreach ( $col['blocks'] as $block ) {
							$clean_col['blocks'][] = self::sanitize_block( $block );
						}
					}

					$clean_row['columns'][] = $clean_col;
				}
			}

			$out['rows'][] = $clean_row;
		}

		return $out;
	}

	/**
	 * Sanitise the auto-panel configuration.
	 *
	 * An auto panel stores a rule, not a snapshot: "show the children of this
	 * category, two levels deep, in four columns". The HTML is generated at
	 * render time, so a category added in WooCommerce tomorrow appears in the
	 * menu without anyone opening the builder.
	 *
	 * @param array $auto Auto config.
	 * @return array
	 */
	public static function sanitize_auto( $auto ) {
		$clean = array(
			'source'       => array(
				'kind' => isset( $auto['source']['kind'] ) ? sanitize_key( $auto['source']['kind'] ) : 'product_cat',
				'id'   => isset( $auto['source']['id'] ) ? absint( $auto['source']['id'] ) : 0,
			),
			// 'auto' lets the renderer decide from the actual number of
			// categories; a number pins it.
			'columns'      => ( ! isset( $auto['columns'] ) || 'auto' === $auto['columns'] )
				? 'auto'
				: max( 1, min( 8, absint( $auto['columns'] ) ) ),
			'maxColumns'   => max( 1, min( 8, isset( $auto['maxColumns'] ) ? absint( $auto['maxColumns'] ) : 5 ) ),
			'packing'      => ( isset( $auto['packing'] ) && 'rows' === $auto['packing'] ) ? 'rows' : 'pack',
			'depth'        => max( 1, min( 2, isset( $auto['depth'] ) ? absint( $auto['depth'] ) : 2 ) ),
			'limit'        => max( 1, min( 60, isset( $auto['limit'] ) ? absint( $auto['limit'] ) : 12 ) ),
			'childLimit'   => self::child_limit( isset( $auto['childLimit'] ) ? $auto['childLimit'] : 'auto' ),
			'maxRows'      => max( 4, min( 40, isset( $auto['maxRows'] ) ? absint( $auto['maxRows'] ) : 14 ) ),
			'orderby'      => isset( $auto['orderby'] ) ? sanitize_key( $auto['orderby'] ) : 'menu_order',
			'hideEmpty'    => ! empty( $auto['hideEmpty'] ),
			'showImages'   => ! empty( $auto['showImages'] ),
			'linkImages'   => ! empty( $auto['linkImages'] ),
			'showCount'    => ! empty( $auto['showCount'] ),
			'headingLinks' => ! isset( $auto['headingLinks'] ) || ! empty( $auto['headingLinks'] ),
			'viewAll'      => ! empty( $auto['viewAll'] ),
			'viewAllText'  => isset( $auto['viewAllText'] ) ? sanitize_text_field( $auto['viewAllText'] ) : '',
			'balance'      => ! isset( $auto['balance'] ) || ! empty( $auto['balance'] ),
			'title'        => isset( $auto['title'] ) ? sanitize_text_field( $auto['title'] ) : '',
			'overrides'    => array(),
			'extras'       => array(),
			'sections'     => array(),
		);

		// Per-term overrides: rename, re-image, reorder or hide a single
		// category without breaking the live connection to the rest.
		if ( ! empty( $auto['overrides'] ) && is_array( $auto['overrides'] ) ) {
			foreach ( $auto['overrides'] as $term_id => $ov ) {
				$clean['overrides'][ absint( $term_id ) ] = array(
					'label'  => isset( $ov['label'] ) ? sanitize_text_field( $ov['label'] ) : '',
					'desc'   => isset( $ov['desc'] ) ? sanitize_text_field( $ov['desc'] ) : '',
					'image'  => isset( $ov['image'] ) ? absint( $ov['image'] ) : 0,
					'hidden' => ! empty( $ov['hidden'] ),
					'order'  => isset( $ov['order'] ) ? (int) $ov['order'] : 0,
					'hideOn' => self::sanitize_devices( isset( $ov['hideOn'] ) ? $ov['hideOn'] : array() ),
					'icon'   => self::sanitize_icon( isset( $ov['icon'] ) ? $ov['icon'] : array() ),
					'badge'  => self::sanitize_badge( isset( $ov['badge'] ) ? $ov['badge'] : '' ),
				);
			}
		}

		// Extra blocks pinned alongside the generated columns (promo card,
		// product grid, image, button…).
		if ( ! empty( $auto['extras'] ) && is_array( $auto['extras'] ) ) {
			foreach ( $auto['extras'] as $block ) {
				$clean['extras'][] = self::sanitize_block( $block );
			}
		}

		// Additional sections stacked under the generated one, each with its
		// own heading and its own rows of columns. This is what lets a panel
		// be split into "the categories" and then whatever else belongs there.
		if ( ! empty( $auto['sections'] ) && is_array( $auto['sections'] ) ) {
			foreach ( $auto['sections'] as $section ) {
				if ( ! is_array( $section ) ) {
					continue;
				}

				// A multi-column section is a wide-screen idea. In a drawer it
				// becomes a long stack that pushes the categories out of view,
				// so mobile behaviour is an explicit choice rather than an
				// accident of the layout.
				$mobile = isset( $section['mobile'] ) ? sanitize_key( $section['mobile'] ) : 'hidden';

				if ( ! in_array( $mobile, array( 'hidden', 'stack' ), true ) ) {
					$mobile = 'hidden';
				}

				$clean_section = array(
					'id'      => sanitize_key( isset( $section['id'] ) ? $section['id'] : self::uid( 'sec' ) ),
					'title'   => isset( $section['title'] ) ? sanitize_text_field( $section['title'] ) : '',
					'divider' => ! empty( $section['divider'] ),
					'mobile'  => $mobile,
					'hideOn'  => self::sanitize_devices( isset( $section['hideOn'] ) ? $section['hideOn'] : array() ),
					'rows'    => array(),
				);

				if ( ! empty( $section['rows'] ) && is_array( $section['rows'] ) ) {
					$wrapped = self::sanitize_megamenu( array( 'rows' => $section['rows'] ) );
					$clean_section['rows'] = $wrapped['rows'];
				}

				$clean['sections'][] = $clean_section;
			}
		}

		return $clean;
	}

	/**
	 * Sanitise a single content block inside a mega panel.
	 *
	 * @param array $block Block.
	 * @return array
	 */
	public static function sanitize_block( $block ) {
		$type = isset( $block['type'] ) ? sanitize_key( $block['type'] ) : 'text';

		$clean = array(
			'id'     => sanitize_key( isset( $block['id'] ) ? $block['id'] : self::uid( 'blk' ) ),
			'type'   => $type,
			'hideOn' => self::sanitize_devices( isset( $block['hideOn'] ) ? $block['hideOn'] : array() ),
			'align'  => isset( $block['align'] ) ? sanitize_key( $block['align'] ) : '',
		);

		switch ( $type ) {
			case 'heading':
				$clean['text'] = isset( $block['text'] ) ? sanitize_text_field( $block['text'] ) : '';
				$clean['url']  = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$tag           = isset( $block['tag'] ) ? (string) $block['tag'] : 'span';
				$clean['tag']  = in_array( $tag, array( 'span', 'h3', 'h4', 'h5' ), true ) ? $tag : 'span';
				$clean['icon'] = self::sanitize_icon( isset( $block['icon'] ) ? $block['icon'] : array() );

				// One picture for the group, beside the heading or above it, and
				// whether the group's own links keep their thumbnails.
				$clean['image']      = isset( $block['image'] ) ? absint( $block['image'] ) : 0;
				$place               = isset( $block['imagePlace'] ) ? (string) $block['imagePlace'] : 'beside';
				$clean['imagePlace'] = in_array( $place, array( 'beside', 'above' ), true ) ? $place : 'beside';

				// Where the heading's picture comes from. 'default' follows the
				// menu; 'auto' is the category's own picture, which many
				// headings will not have — a shop groups its panel by hand, and
				// "Outdoor dame" can be a heading of its own rather than a
				// category — and then no picture is shown at all.
				$source               = isset( $block['imageSource'] ) ? (string) $block['imageSource'] : '';
				$clean['imageSource'] = in_array( $source, array( 'default', 'none', 'auto', 'media' ), true )
					? $source
					: ( $clean['image'] ? 'media' : 'default' );

				$link                = isset( $block['linkImages'] ) ? (string) $block['linkImages'] : 'default';
				$clean['linkImages'] = in_array( $link, array( 'default', 'show', 'hide' ), true ) ? $link : 'default';
				break;

			case 'list':
				// Auto-populated list of terms/posts, with per-child overrides.
				$clean['source'] = array(
					'kind'    => isset( $block['source']['kind'] ) ? sanitize_key( $block['source']['kind'] ) : 'product_cat',
					'id'      => isset( $block['source']['id'] ) ? absint( $block['source']['id'] ) : 0,
					'depth'   => max( 1, min( 2, isset( $block['source']['depth'] ) ? absint( $block['source']['depth'] ) : 1 ) ),
					'limit'   => max( 1, min( 100, isset( $block['source']['limit'] ) ? absint( $block['source']['limit'] ) : 12 ) ),
					'orderby' => isset( $block['source']['orderby'] ) ? sanitize_key( $block['source']['orderby'] ) : 'menu_order',
					'hideEmpty' => ! empty( $block['source']['hideEmpty'] ),
				);
				$clean['showImages'] = ! empty( $block['showImages'] );
				$clean['imageSize']  = isset( $block['imageSize'] ) ? sanitize_key( $block['imageSize'] ) : '';
				$clean['icon']       = self::sanitize_icon( isset( $block['icon'] ) ? $block['icon'] : array() );
				$clean['showCount']  = ! empty( $block['showCount'] );
				$clean['showDesc']   = ! empty( $block['showDesc'] );
				$clean['overrides']  = array();

				if ( ! empty( $block['overrides'] ) && is_array( $block['overrides'] ) ) {
					foreach ( $block['overrides'] as $key => $ov ) {
						$clean['overrides'][ absint( $key ) ] = array(
							'label'  => isset( $ov['label'] ) ? sanitize_text_field( $ov['label'] ) : '',
							'desc'   => isset( $ov['desc'] ) ? sanitize_text_field( $ov['desc'] ) : '',
							'image'  => isset( $ov['image'] ) ? absint( $ov['image'] ) : 0,
							'hidden' => ! empty( $ov['hidden'] ),
							'order'  => isset( $ov['order'] ) ? (int) $ov['order'] : 0,
						);
					}
				}
				break;

			case 'links':
				// Manually curated links.
				$clean['items'] = array();
				if ( ! empty( $block['items'] ) && is_array( $block['items'] ) ) {
					foreach ( $block['items'] as $li ) {
						$clean['items'][] = array(
							'id'    => sanitize_key( isset( $li['id'] ) ? $li['id'] : self::uid( 'li' ) ),
							'label' => isset( $li['label'] ) ? sanitize_text_field( $li['label'] ) : '',
							'url'   => isset( $li['url'] ) ? esc_url_raw( $li['url'] ) : '',
							'desc'  => isset( $li['desc'] ) ? sanitize_text_field( $li['desc'] ) : '',
							'image' => isset( $li['image'] ) ? absint( $li['image'] ) : 0,
							// The renderer has always honoured this on a link —
							// resolve() reads it to decide between the category's
							// own picture, a chosen one, and none at all — but it
							// was never stored, so choosing "no image" on a single
							// link did nothing and said nothing.
							'imageMode' => self::image_mode( isset( $li['imageMode'] ) ? $li['imageMode'] : 'auto' ),
							'rel'   => self::sanitize_rel( isset( $li['rel'] ) ? $li['rel'] : array() ),
							'icon'  => self::sanitize_icon( isset( $li['icon'] ) ? $li['icon'] : array() ),
							'badge' => self::sanitize_badge( isset( $li['badge'] ) ? $li['badge'] : array() ),
							'source'=> array(
								'kind' => isset( $li['source']['kind'] ) ? sanitize_key( $li['source']['kind'] ) : 'custom',
								'id'   => isset( $li['source']['id'] ) ? absint( $li['source']['id'] ) : 0,
							),
						);
					}
				}
				break;

			case 'image':
				$clean['image']   = isset( $block['image'] ) ? absint( $block['image'] ) : 0;
				$clean['url']     = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['alt']     = isset( $block['alt'] ) ? sanitize_text_field( $block['alt'] ) : '';
				$clean['size']    = isset( $block['size'] ) ? sanitize_key( $block['size'] ) : 'full';
				$clean['ratio']   = isset( $block['ratio'] ) ? sanitize_text_field( $block['ratio'] ) : 'auto';
				$clean['radius']  = isset( $block['radius'] ) ? absint( $block['radius'] ) : 8;
				$clean['caption'] = isset( $block['caption'] ) ? sanitize_text_field( $block['caption'] ) : '';
				break;

			case 'section':
				$clean['text'] = isset( $block['text'] ) ? sanitize_text_field( $block['text'] ) : '';
				break;

			case 'divider':
				break;

			case 'spacer':
				$clean['height'] = isset( $block['height'] ) ? absint( $block['height'] ) : 16;
				break;

			case 'search':
				$clean['placeholder'] = isset( $block['placeholder'] ) ? sanitize_text_field( $block['placeholder'] ) : '';
				$clean['productsOnly'] = ! empty( $block['productsOnly'] );
				break;

			case 'widget':
				$clean['sidebar'] = isset( $block['sidebar'] ) ? sanitize_key( $block['sidebar'] ) : '';
				break;

			case 'products':
				$clean['source'] = array(
					'kind' => isset( $block['source']['kind'] ) ? sanitize_key( $block['source']['kind'] ) : 'product_cat',
					'id'   => isset( $block['source']['id'] ) ? absint( $block['source']['id'] ) : 0,
				);
				$clean['limit']     = max( 1, min( 12, isset( $block['limit'] ) ? absint( $block['limit'] ) : 4 ) );
				$clean['columns']   = max( 1, min( 6, isset( $block['columns'] ) ? absint( $block['columns'] ) : 4 ) );
				$clean['orderby']   = isset( $block['orderby'] ) ? sanitize_key( $block['orderby'] ) : 'date';
				$clean['showPrice'] = ! isset( $block['showPrice'] ) || ! empty( $block['showPrice'] );
				$clean['onSale']    = ! empty( $block['onSale'] );
				break;

			case 'promo':
				$clean['image']   = isset( $block['image'] ) ? absint( $block['image'] ) : 0;
				$clean['size']    = isset( $block['size'] ) ? sanitize_key( $block['size'] ) : 'medium_large';
				$clean['eyebrow'] = isset( $block['eyebrow'] ) ? sanitize_text_field( $block['eyebrow'] ) : '';
				$clean['title']   = isset( $block['title'] ) ? sanitize_text_field( $block['title'] ) : '';
				$clean['text']    = isset( $block['text'] ) ? sanitize_text_field( $block['text'] ) : '';
				$clean['cta']     = isset( $block['cta'] ) ? sanitize_text_field( $block['cta'] ) : '';
				$clean['url']     = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['rel']     = self::sanitize_rel( isset( $block['rel'] ) ? $block['rel'] : array() );
				break;

			case 'logo':
				$clean['image']     = isset( $block['image'] ) ? absint( $block['image'] ) : 0;
				$clean['url']       = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['alt']       = isset( $block['alt'] ) ? sanitize_text_field( $block['alt'] ) : '';
				$clean['inlineSvg'] = ! isset( $block['inlineSvg'] ) || ! empty( $block['inlineSvg'] );
				$clean['size']      = isset( $block['size'] ) ? sanitize_key( $block['size'] ) : 'full';
				break;

			case 'button':
				$clean['text'] = isset( $block['text'] ) ? sanitize_text_field( $block['text'] ) : '';
				$clean['url']  = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['variant'] = isset( $block['variant'] ) ? sanitize_key( $block['variant'] ) : 'solid';
				break;

			case 'html':
				$clean['html'] = isset( $block['html'] ) ? wp_kses_post( $block['html'] ) : '';
				break;

			case 'shortcode':
				$clean['shortcode'] = isset( $block['shortcode'] ) ? wp_kses_post( $block['shortcode'] ) : '';
				break;

			case 'text':
			default:
				$clean['type'] = 'text';
				$clean['text'] = isset( $block['text'] ) ? wp_kses_post( $block['text'] ) : '';
				break;
		}

		return $clean;
	}

	/**
	 * Sanitise settings against the default schema (keys not in defaults are dropped).
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function sanitize_settings( $settings ) {
		$merged = self::merge_settings( $settings );

		// Drawer header/footer are block lists, not scalars.
		$header = array();
		$footer = array();

		if ( ! empty( $merged['mobile']['header'] ) && is_array( $merged['mobile']['header'] ) ) {
			foreach ( $merged['mobile']['header'] as $block ) {
				$header[] = self::sanitize_block( $block );
			}
		}

		if ( ! empty( $merged['mobile']['footer'] ) && is_array( $merged['mobile']['footer'] ) ) {
			foreach ( $merged['mobile']['footer'] as $block ) {
				$footer[] = self::sanitize_block( $block );
			}
		}

		unset( $merged['mobile']['header'], $merged['mobile']['footer'] );

		// Custom CSS must keep braces and newlines, so it bypasses the
		// scalar sanitiser and is filtered on output instead.
		// And so must a custom caret, for the same reason and with the same
		// consequence if forgotten: the scalar sanitiser strips every tag, so
		// an SVG pasted into this field was saved as an empty string. The
		// field accepted it, reported nothing, and the setting had never once
		// worked.
		$caret = isset( $merged['caretSvg'] ) ? (string) $merged['caretSvg'] : '';
		unset( $merged['caretSvg'] );

		$clean = self::sanitize_recursive( $merged );

		if ( isset( $clean['style'] ) ) {
			$clean['style'] = self::sanitize_style( $clean['style'] );
		}
		$clean['caretSvg']  = SEOMAUME_Media::sanitize_svg( $caret );

		if ( ! isset( $clean['panelLoad'] ) || 'file' !== $clean['panelLoad'] ) {
			$clean['panelLoad'] = 'page';
		}

		$clean['mobile']['header'] = $header;
		$clean['mobile']['footer'] = $footer;

		return $clean;
	}

	/**
	 * Allow real CSS but block anything that could execute.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	public static function sanitize_css( $css ) {
		$css = wp_strip_all_tags( (string) $css );
		$css = preg_replace( '/javascript\s*:/i', '', $css );
		$css = preg_replace( '/expression\s*\(/i', '', $css );
		$css = str_replace( '@import', '', $css );

		return trim( $css );
	}

	/**
	 * Sanitise every scalar in a nested array.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_recursive( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : self::sanitize_setting_key( $k ) ] = self::sanitize_recursive( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return sanitize_text_field( (string) $value );
	}
}
