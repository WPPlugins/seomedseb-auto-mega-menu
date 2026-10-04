<?php
/**
 * What a menu is allowed to contain when it is printed.
 *
 * The renderer builds its markup as strings and prints them. The directory
 * asks that everything printed is escaped at the point of printing, and for
 * markup that means wp_kses with a list of what may appear — not esc_html,
 * which would strip the menu down to text.
 *
 * The list is the markup this plugin actually produces: links, lists, images,
 * inline SVG icons, and the attributes they carry. Anything a shop pastes into
 * a field — a caret SVG, a label — passes through here before a visitor sees
 * it, so a field can no longer be a way in.
 *
 * @package SEOmedSEB_Auto_Mega_Menu
 */

defined( 'ABSPATH' ) || exit;

/**
 * The allowlist for printed menu markup.
 */
class SEOMAUME_Kses {

	/**
	 * Cached list.
	 *
	 * @var array|null
	 */
	private static $allowed = null;

	/**
	 * Attributes every element in a menu may carry.
	 *
	 * @return array
	 */
	private static function common() {
		return array(
			'class'      => true,
			'id'         => true,
			'style'      => true,
			'title'      => true,
			'role'       => true,
			'tabindex'   => true,
			'hidden'     => true,
			'data-*'     => true,
			'aria-*'     => true,
		);
	}

	/**
	 * The markup a menu may print.
	 *
	 * @return array
	 */
	public static function allowed() {
		if ( null !== self::$allowed ) {
			return self::$allowed;
		}

		$common = self::common();

		$allowed = array(
			'nav'      => $common,
			'div'      => $common,
			'span'     => $common,
			'p'        => $common,
			'ul'       => $common,
			'ol'       => $common,
			'li'       => $common,
			'strong'   => $common,
			'em'       => $common,
			'small'    => $common,
			'br'       => $common,
			'hr'       => $common,
			'figcaption' => $common,
			'h1'       => $common,
			'h2'       => $common,
			'h3'       => $common,
			'h4'       => $common,
			'h5'       => $common,
			'h6'       => $common,
			'a'        => array_merge(
				$common,
				array(
					'href'     => true,
					'rel'      => true,
					'target'   => true,
					'download' => true,
				)
			),
			'button'   => array_merge(
				$common,
				array(
					'type'          => true,
					'aria-expanded' => true,
					'aria-controls' => true,
					'aria-label'    => true,
					'disabled'      => true,
				)
			),
			'img'      => array_merge(
				$common,
				array(
					'src'           => true,
					'srcset'        => true,
					'sizes'         => true,
					'alt'           => true,
					'width'         => true,
					'height'        => true,
					'loading'       => true,
					'decoding'      => true,
					'fetchpriority' => true,
				)
			),
			'picture'  => $common,
			'source'   => array_merge( $common, array( 'srcset' => true, 'type' => true, 'media' => true, 'sizes' => true ) ),
			'figure'   => $common,
			'form'     => array_merge( $common, array( 'action' => true, 'method' => true, 'role' => true ) ),
			'input'    => array_merge( $common, array( 'type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'autocomplete' => true ) ),
			'label'    => array_merge( $common, array( 'for' => true ) ),
		);

		// Inline SVG icons, which a shop can also supply itself. No href and no
		// script: an icon draws, it does not fetch and it does not run.
		$svg_common = array_merge(
			$common,
			array(
				'fill'             => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-linecap'   => true,
				'stroke-linejoin'  => true,
				'stroke-dasharray' => true,
				'opacity'          => true,
				'transform'        => true,
			)
		);

		$allowed['svg']      = array_merge(
			$svg_common,
			array(
				'xmlns'               => true,
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'focusable'           => true,
				'preserveaspectratio' => true,
			)
		);
		$allowed['g']        = $svg_common;
		$allowed['path']     = array_merge( $svg_common, array( 'd' => true, 'fill-rule' => true, 'clip-rule' => true ) );
		$allowed['circle']   = array_merge( $svg_common, array( 'cx' => true, 'cy' => true, 'r' => true ) );
		$allowed['ellipse']  = array_merge( $svg_common, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) );
		$allowed['rect']     = array_merge( $svg_common, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) );
		$allowed['line']     = array_merge( $svg_common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) );
		$allowed['polyline'] = array_merge( $svg_common, array( 'points' => true ) );
		$allowed['polygon']  = array_merge( $svg_common, array( 'points' => true ) );
		$allowed['use']      = $svg_common;
		$allowed['title']    = $common;
		$allowed['defs']     = $svg_common;

		self::$allowed = $allowed;

		return self::$allowed;
	}

	/**
	 * Print menu markup.
	 *
	 * @param string $html Markup built by the renderer.
	 * @return string
	 */
	public static function safe( $html ) {
		return wp_kses( (string) $html, self::allowed() );
	}
}
