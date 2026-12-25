<?php
/**
 * Thumbnails the size they are shown.
 *
 * A category picture in a panel is drawn 44 pixels wide. The smallest file
 * WordPress keeps for it is usually 150 pixels and in the format it was
 * uploaded in: measured on a live shop, a 21 kB PNG each, 58 of them in one
 * panel — more than a megabyte the first time a shopper opened it.
 *
 * These are cut to three times the drawn width, which is as sharp as a phone
 * can show, and saved as WebP. They are made by the scheduled run, never while
 * a visitor waits; until one exists the ordinary picture is used, and it is
 * used for good where the server cannot write WebP.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Thumbs
 */
class SEOMAUME_Thumbs {

	const DENSITY = 3;

	/**
	 * Is the markup being built for a panel file?
	 *
	 * @var bool
	 */
	public static $active = false;

	/**
	 * May missing thumbnails be made now, and until when?
	 *
	 * @var float Unix time, 0 for not at all.
	 */
	private static $until = 0.0;

	/**
	 * How many were wanted but not made.
	 *
	 * @var int
	 */
	private static $missing = 0;

	/**
	 * Can this server write WebP?
	 *
	 * @return bool
	 */
	public static function supported() {
		static $can = null;

		if ( null === $can ) {
			$can = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		}

		/**
		 * Filter whether the menu makes its own small WebP thumbnails.
		 *
		 * @param bool $can Whether the server is able to.
		 */
		return (bool) apply_filters( 'seomaume_make_thumbnails', $can );
	}

	/**
	 * Allow thumbnails to be made for a number of seconds.
	 *
	 * @param int $seconds Seconds.
	 */
	public static function start( $seconds ) {
		self::$until   = microtime( true ) + $seconds;
		self::$missing = 0;
	}

	/**
	 * Stop making them.
	 *
	 * @return int How many are still missing.
	 */
	public static function stop() {
		self::$until = 0.0;

		return self::$missing;
	}

	/**
	 * A small thumbnail as an image tag, or '' to use the ordinary picture.
	 *
	 * @param int   $id    Attachment id.
	 * @param array $args  Arguments given to SEOMAUME_Media::image().
	 * @param array $attrs Attributes the ordinary picture would have.
	 * @return string
	 */
	public static function image( $id, $args, $attrs ) {
		$show = (int) $args['display'];

		if ( ! self::$active || $show < 1 || $show > 200 || ! self::supported() ) {
			return '';
		}

		$file = self::file( $id, $args['size'], $show * self::DENSITY );

		if ( ! $file ) {
			return '';
		}

		$alt = isset( $attrs['alt'] ) ? $attrs['alt'] : trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );

		return sprintf(
			'<img src="%s" width="%d" height="%d" class="%s" alt="%s" decoding="async" />',
			esc_url( $file['url'] ),
			$file['width'],
			$file['height'],
			esc_attr( $attrs['class'] ),
			esc_attr( $alt )
		);
	}

	/**
	 * Find a thumbnail, making it if that is allowed just now.
	 *
	 * @param int          $id   Attachment id.
	 * @param string|int[] $size Registered size the menu asks for.
	 * @param int          $px   Width wanted.
	 * @return array{url:string,width:int,height:int}|null
	 */
	private static function file( $id, $size, $px ) {
		$dir    = SEOMAUME_Panels::dir();
		$source = self::source( $id, $size );

		if ( ! $dir || ! $source ) {
			return null;
		}

		// Never enlarged: a small original is better left as it is.
		if ( $source['width'] <= $px ) {
			return null;
		}

		$height = max( 1, (int) round( $source['height'] * $px / $source['width'] ) );

		// A replaced picture gets a new name, so no browser shows the old one.
		$name = $id . '-' . $px . '-' . substr( md5( $source['path'] . '|' . filesize( $source['path'] ) . '|' . filemtime( $source['path'] ) ), 0, 8 ) . '.webp';
		$path = $dir['path'] . '/thumbs/' . $name;

		if ( ! is_file( $path ) && ! self::make( $source['path'], $path, $px, $height ) ) {
			return null;
		}

		return array(
			'url'    => $dir['url'] . '/thumbs/' . $name,
			'width'  => $px,
			'height' => $height,
		);
	}

	/**
	 * The file on disk for a registered size, with its measurements.
	 *
	 * @param int          $id   Attachment id.
	 * @param string|int[] $size Size.
	 * @return array{path:string,width:int,height:int}|null
	 */
	private static function source( $id, $size ) {
		$original = get_attached_file( $id );
		$meta     = wp_get_attachment_metadata( $id );

		if ( ! $original || ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return null;
		}

		$path   = $original;
		$width  = (int) $meta['width'];
		$height = (int) $meta['height'];

		$cut = 'full' === $size ? false : image_get_intermediate_size( $id, $size );

		if ( $cut && ! empty( $cut['file'] ) && ! empty( $cut['width'] ) && ! empty( $cut['height'] ) ) {
			$path   = dirname( $original ) . '/' . wp_basename( $cut['file'] );
			$width  = (int) $cut['width'];
			$height = (int) $cut['height'];
		}

		// Media kept somewhere else has no file here to cut from.
		return is_file( $path ) ? compact( 'path', 'width', 'height' ) : null;
	}

	/**
	 * Cut one thumbnail.
	 *
	 * @param string $from   Source path.
	 * @param string $to     Where to put it.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @return bool
	 */
	private static function make( $from, $to, $width, $height ) {
		if ( microtime( true ) >= self::$until ) {
			++self::$missing;
			return false;
		}

		if ( ! SEOMAUME_Panels::ready( dirname( $to ) ) ) {
			return false;
		}

		$editor = wp_get_image_editor( $from );

		if ( is_wp_error( $editor ) ) {
			return false;
		}

		$editor->set_quality( 80 );

		if ( is_wp_error( $editor->resize( $width, $height, true ) ) ) {
			return false;
		}

		$saved = $editor->save( $to, 'image/webp' );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return false;
		}

		// A filter may have changed the format, and with it the name.
		if ( $saved['path'] !== $to ) {
			wp_delete_file( $saved['path'] );
			return false;
		}

		return true;
	}

	/**
	 * Remove thumbnails that none of the panel files mention.
	 *
	 * The files are what is asked, not the menus just rendered: a language or
	 * a menu this run did not touch still shows its pictures. And a month's
	 * grace, for pages and browsers holding yesterday's file.
	 */
	public static function prune() {
		$dir = SEOMAUME_Panels::dir();

		if ( ! $dir ) {
			return;
		}

		$text = '';

		foreach ( (array) glob( $dir['path'] . '/menu-*.html' ) as $file ) {
			$text .= (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}

		foreach ( (array) glob( $dir['path'] . '/thumbs/*.webp' ) as $path ) {
			if ( filemtime( $path ) < time() - MONTH_IN_SECONDS && false === strpos( $text, '/' . wp_basename( $path ) ) ) {
				wp_delete_file( $path );
			}
		}
	}
}
