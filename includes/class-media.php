<?php
/**
 * Media handling.
 *
 * Images always go out with a full srcset so retina screens get the high
 * resolution file, and SVG logos are inlined (and sanitised) so they can be
 * recoloured with CSS.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Media
 */
class SEOMAUME_Media {

	/**
	 * All registered image sizes with their dimensions, for the size picker.
	 *
	 * @return array
	 */
	public static function sizes() {
		$out = array(
			array(
				'value' => 'full',
				'label' => __( 'Full size (original)', 'seomedseb-auto-mega-menu' ),
			),
		);

		$sizes = wp_get_registered_image_subsizes();

		foreach ( $sizes as $name => $dims ) {
			$out[] = array(
				'value' => $name,
				'label' => sprintf(
					'%s (%d×%d)',
					$name,
					isset( $dims['width'] ) ? $dims['width'] : 0,
					isset( $dims['height'] ) ? $dims['height'] : 0
				),
			);
		}

		return $out;
	}

	/**
	 * Is this attachment an SVG?
	 *
	 * @param int $id Attachment id.
	 * @return bool
	 */
	public static function is_svg( $id ) {
		return 'image/svg+xml' === get_post_mime_type( $id );
	}

	/**
	 * Render an image or logo.
	 *
	 * @param int   $id   Attachment id.
	 * @param array $args {
	 *     @type string $size    Registered size. Default 'full'.
	 *     @type string $class   Extra class.
	 *     @type string $alt     Alt text override.
	 *     @type bool   $inline  Inline SVG when possible (for recolouring).
	 *     @type bool   $lazy    Lazy load. Default true.
	 *     @type string $sizes   Custom sizes attribute.
	 * }
	 * @return string
	 */
	public static function image( $id, $args = array() ) {
		$id = (int) $id;

		if ( ! $id ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'size'   => 'full',
				'class'  => '',
				'alt'    => null,
				'inline' => false,
				'lazy'   => true,
				'sizes'   => '',
				'display' => 0,
			)
		);

		if ( self::is_svg( $id ) ) {
			return $args['inline']
				? self::inline_svg( $id, $args['class'] )
				: self::svg_img( $id, $args );
		}

		$attrs = array(
			'class'    => trim( 'mmf__img ' . $args['class'] ),
			'decoding' => 'async',
		);

		// An image that is on screen from the start — a logo — is asked for
		// first. Everything else waits for its panel (see defer()).
		if ( ! $args['lazy'] ) {
			$attrs['fetchpriority'] = 'high';
		}

		// The alt text asked for, not the attachment's own.
		if ( null !== $args['alt'] ) {
			$attrs['alt'] = $args['alt'];
		}

		// The width the image is shown at, which is what keeps a 44px thumbnail
		// from downloading a far larger file.
		if ( $args['sizes'] ) {
			$attrs['sizes'] = $args['sizes'];
		} elseif ( ! empty( $args['display'] ) ) {
			// Without this the browser assumes the image fills the viewport
			// and picks the largest candidate in the srcset — a 300px file for
			// a 34px thumbnail, twenty-odd times over in one panel.
			$attrs['sizes'] = (int) $args['display'] . 'px';
		}

		// No loading attribute at all. WordPress prefixes "auto" to the sizes
		// of every image marked loading="lazy", and with "auto" the browser
		// sized a 44px thumbnail as if it filled the screen: measured on a live
		// shop, every menu thumbnail fetched its original — 1000 to 1400px,
		// up to 2.7 MB — while srcset offered a 150px file of 22 KB.
		//
		// Native lazy loading did not help either: a closed panel is hidden
		// but still laid out just below the bar, so the browser, and the
		// performance plugins that replace its loader, fetched almost every
		// image in every panel on page load. So the menu defers its own
		// images (see defer()) and opens them with the panel.
		$attrs['loading'] = false;

		// In a panel file, a thumbnail cut to the size it is shown.
		$html = SEOMAUME_Thumbs::image( $id, $args, $attrs );

		if ( '' === $html ) {
			$html = wp_get_attachment_image( $id, $args['size'], false, $attrs );
		}

		return $args['lazy'] ? self::defer( $html ) : $html;
	}

	/**
	 * Hold an image back until the panel it is in is opened.
	 *
	 * The address moves into data-src, data-srcset and data-sizes; the menu
	 * script puts them back when the panel opens, for that panel only. Images
	 * outside any panel — a logo, an image on a top-level link — are put back
	 * as soon as the script starts. Width and height stay, so the space is
	 * reserved and nothing shifts when the picture arrives.
	 *
	 * @param string $html An <img> tag.
	 * @return string
	 */
	private static function defer( $html ) {
		if ( '' === $html || false === strpos( $html, '<img' ) ) {
			return $html;
		}

		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $match ) {
				// Attribute by attribute, each name taken together with its quoted
				// value, so the text inside a value — an alt text that happens to
				// say "src=" — is consumed with it and never read as a name.
				$tag = preg_replace_callback(
					'/\s([a-zA-Z][a-zA-Z0-9-]*)=("[^"]*"|\'[^\']*\')/',
					static function ( $attr ) {
						$name = strtolower( $attr[1] );

						return in_array( $name, array( 'src', 'srcset', 'sizes' ), true )
							? ' data-' . $name . '=' . $attr[2]
							: $attr[0];
					},
					$match[0]
				);

				return preg_replace( '/^<img\b/i', '<img data-mmf-defer', $tag, 1 );
			},
			$html,
			1
		);
	}

	/**
	 * SVG rendered as a plain <img> tag.
	 *
	 * @param int   $id   Attachment id.
	 * @param array $args Args.
	 * @return string
	 */
	private static function svg_img( $id, $args ) {
		$url = wp_get_attachment_url( $id );

		if ( ! $url ) {
			return '';
		}

		$alt = null !== $args['alt'] ? $args['alt'] : get_post_meta( $id, '_wp_attachment_image_alt', true );

		$html = sprintf(
			'<img src="%s" alt="%s" class="%s" decoding="async" />',
			esc_url( $url ),
			esc_attr( $alt ),
			esc_attr( trim( 'mmf__img mmf__img--svg ' . $args['class'] ) )
		);

		// Held back with the panel, like every other menu image.
		return $args['lazy'] ? self::defer( $html ) : $html;
	}

	/**
	 * Inline an SVG so `fill="currentColor"` can be themed from CSS.
	 *
	 * @param int    $id    Attachment id.
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function inline_svg( $id, $class = '' ) {
		$cache_key = 'seomaume_svg_' . $id;
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return self::wrap_svg( $cached, $class );
		}

		$path = get_attached_file( $id );

		if ( ! $path || ! file_exists( $path ) ) {
			return '';
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$svg = $wp_filesystem ? $wp_filesystem->get_contents( $path ) : '';

		if ( ! $svg ) {
			return '';
		}

		$svg = self::sanitize_svg( $svg );

		set_transient( $cache_key, $svg, WEEK_IN_SECONDS );

		return self::wrap_svg( $svg, $class );
	}

	/**
	 * Wrap inline SVG markup.
	 *
	 * @param string $svg   SVG markup.
	 * @param string $class Extra class.
	 * @return string
	 */
	private static function wrap_svg( $svg, $class ) {
		return '<span class="' . esc_attr( trim( 'mmf__svg ' . $class ) ) . '" aria-hidden="true">' . $svg . '</span>';
	}

	/**
	 * Strip anything executable out of an SVG before inlining it.
	 *
	 * @param string $svg Raw SVG.
	 * @return string
	 */
	public static function sanitize_svg( $svg ) {
		$svg = (string) $svg;

		if ( '' === trim( $svg ) ) {
			return '';
		}

		// This was a chain of regular expressions, and six of eight known
		// bypasses walked through it: an unquoted onload=, a self-closing
		// <script/>, an <animate> writing javascript: into an href, a <use>
		// pointing at a data: URL. A pattern removes the shapes somebody
		// thought of, and markup has more shapes than that.
		//
		// wp_kses is WordPress's own parser and is always present — no DOM
		// extension to be missing on somebody's host, which would otherwise
		// mean every custom icon silently disappearing. It keeps what is
		// listed and drops the rest, elements and attributes alike.
		//
		// Nothing on the list takes a URL. That is deliberate: with no href,
		// no src and no xlink:href there is no protocol to smuggle a script
		// through, and an icon has never needed one.
		$shape = array(
			'fill' => true, 'fill-rule' => true, 'fill-opacity' => true,
			'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true,
			'stroke-linejoin' => true, 'stroke-dasharray' => true,
			'stroke-dashoffset' => true, 'stroke-opacity' => true,
			'stroke-miterlimit' => true, 'opacity' => true, 'transform' => true,
			'clip-path' => true, 'clip-rule' => true, 'mask' => true,
			'filter' => true, 'id' => true, 'class' => true, 'style' => true,
		);

		$allowed = array(
			'svg'      => array_merge(
				$shape,
				array(
					'viewbox' => true, 'width' => true, 'height' => true,
					'xmlns' => true, 'preserveaspectratio' => true,
					'role' => true, 'aria-hidden' => true, 'focusable' => true,
				)
			),
			'g'        => $shape,
			'title'    => array( 'id' => true ),
			'desc'     => array( 'id' => true ),
			'defs'     => array(),
			'symbol'   => array_merge( $shape, array( 'viewbox' => true ) ),
			'path'     => array_merge( $shape, array( 'd' => true ) ),
			'rect'     => array_merge( $shape, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
			'circle'   => array_merge( $shape, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
			'ellipse'  => array_merge( $shape, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) ),
			'line'     => array_merge( $shape, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
			'polyline' => array_merge( $shape, array( 'points' => true ) ),
			'polygon'  => array_merge( $shape, array( 'points' => true ) ),
			'text'     => array_merge( $shape, array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true, 'font-size' => true, 'font-family' => true, 'text-anchor' => true, 'dominant-baseline' => true, 'letter-spacing' => true ) ),
			'tspan'    => array_merge( $shape, array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true ) ),
			'lineargradient' => array( 'id' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true, 'gradienttransform' => true, 'spreadmethod' => true ),
			'radialgradient' => array( 'id' => true, 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true, 'gradientunits' => true, 'gradienttransform' => true, 'spreadmethod' => true ),
			'stop'     => array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true ),
			'clippath' => array( 'id' => true, 'clippathunits' => true ),
			'mask'     => array( 'id' => true, 'maskunits' => true ),
			'pattern'  => array( 'id' => true, 'patternunits' => true, 'width' => true, 'height' => true ),
		);

		// The prolog and doctype are not elements, so kses leaves them as text.
		// An external entity declaration has no business in an icon.
		$svg = preg_replace( '/<\?xml.*?\?>/is', '', $svg );
		$svg = preg_replace( '/<!DOCTYPE.*?>/is', '', $svg );

		$clean = wp_kses( $svg, $allowed );

		// If nothing recognisable survived, return nothing rather than a
		// fragment of stripped text.
		return false !== stripos( $clean, '<svg' ) ? trim( $clean ) : '';
	}

	/**
	 * Background-image CSS value for a given attachment.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Size.
	 * @return string
	 */
	public static function background( $id, $size = 'full' ) {
		$url = wp_get_attachment_image_url( (int) $id, $size );
		return $url ? 'url(' . esc_url( $url ) . ')' : '';
	}
}
