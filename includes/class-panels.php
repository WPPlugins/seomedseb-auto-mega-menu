<?php
/**
 * Panels in a file of their own.
 *
 * A mega menu is invisible until someone reaches for it, and yet its panels
 * used to travel inside every page. Measured on a live shop: half of all the
 * elements on the front page belonged to panels nobody had opened, and one
 * new category meant that every cached page on the site was out of date.
 *
 * With "Load panels: from a separate file" a page carries the bar — the
 * top-level items, as ordinary links — and, inside each closed panel, a plain
 * list of that panel's links. The panels as they are meant to look live in one
 * static file per menu, under uploads. The script fetches it once the page is
 * done, or at the first sign that someone wants the menu, and puts each panel
 * in place.
 *
 * What that buys:
 *
 * - A smaller page, on every view.
 * - A category added to a panel is a new version of one small file. The pages
 *   a page cache holds stay valid, because nothing in them changed.
 * - The web server hands the file out by itself. It arrives even while PHP is
 *   too busy to answer.
 *
 * And what happens when it goes wrong: the plain links are in the page. No
 * script, a blocked file or a dropped connection leaves a simpler menu that
 * still leads everywhere. Crawlers read the same links.
 *
 * The address is fixed on purpose. A name that changed with the contents would
 * leave every cached page pointing at a file that is gone. The script asks the
 * browser to check for a newer copy instead, which costs one tiny answer.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Panels
 */
class SEOMAUME_Panels {

	const DIR = 'seomaume';

	/**
	 * The shape of the file. The script ignores a file of another shape and
	 * keeps the plain links, so a cached page never meets markup it was not
	 * written for. Raise it only when the structure changes.
	 */
	const FORMAT = 1;

	/**
	 * Does this menu keep its panels in a file?
	 *
	 * @param array $settings Menu settings.
	 * @param int   $menu_id  Menu id.
	 * @return bool
	 */
	public static function enabled( $settings, $menu_id = 0 ) {
		$on = isset( $settings['panelLoad'] ) && 'file' === $settings['panelLoad'];

		/**
		 * Filter whether a menu's panels are loaded from their own file.
		 *
		 * @param bool $on      Whether the menu's setting asks for it.
		 * @param int  $menu_id Menu id.
		 */
		return (bool) apply_filters( 'seomaume_panels_in_file', $on, (int) $menu_id );
	}

	/**
	 * The folder the files live in.
	 *
	 * @return array{path:string,url:string}|null Null when uploads is unusable.
	 */
	public static function dir() {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return null;
		}

		return array(
			'path' => trailingslashit( $uploads['basedir'] ) . self::DIR,
			'url'  => trailingslashit( $uploads['baseurl'] ) . self::DIR,
		);
	}

	/**
	 * The file name for a menu as this request sees it.
	 *
	 * The markup cache is kept per language, and per whatever a site adds with
	 * the seomaume_cache_key_parts filter — a currency, a customer group. The
	 * file has to be told apart by the same things.
	 *
	 * @param int $menu_id Menu id.
	 * @return string
	 */
	public static function filename( $menu_id ) {
		$menu_id = (int) $menu_id;
		$parts   = SEOMAUME_Cache::key_parts( $menu_id );
		$plain   = array( 'seomaume', SEOMAUME_Cache::version(), $menu_id, determine_locale() );
		$name    = 'menu-' . $menu_id . '-' . sanitize_key( determine_locale() );

		if ( array_values( $parts ) !== $plain ) {
			// The version is left out: it changes on every save, and the
			// address must not.
			unset( $parts[1] );
			$name .= '-' . substr( md5( (string) wp_json_encode( array_values( $parts ) ) ), 0, 8 );
		}

		return $name . '.html';
	}

	/**
	 * The address the page points at.
	 *
	 * Without the host when it is the site's own: a shop answering on both
	 * www and the bare name would otherwise ask across origins, and be refused.
	 *
	 * @param int $menu_id Menu id.
	 * @return string
	 */
	public static function url( $menu_id ) {
		$dir = self::dir();

		if ( ! $dir ) {
			return '';
		}

		$url  = $dir['url'] . '/' . self::filename( $menu_id );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		return wp_parse_url( $url, PHP_URL_HOST ) === $home ? wp_make_link_relative( $url ) : $url;
	}

	/**
	 * Is there a file for this menu?
	 *
	 * @param int $menu_id Menu id.
	 * @return bool
	 */
	public static function exists( $menu_id ) {
		$dir = self::dir();

		return $dir && is_file( $dir['path'] . '/' . self::filename( $menu_id ) );
	}

	/**
	 * Has this menu been written for more than one language or variant?
	 *
	 * The scheduled run only sees one of them, so the others can be behind.
	 *
	 * @param int $menu_id Menu id.
	 * @return bool
	 */
	public static function has_variants( $menu_id ) {
		return count( self::files( $menu_id ) ) > 1;
	}

	/**
	 * Every file belonging to a menu.
	 *
	 * @param int $menu_id Menu id.
	 * @return string[] Paths.
	 */
	private static function files( $menu_id ) {
		$dir   = self::dir();
		$found = $dir ? glob( $dir['path'] . '/menu-' . (int) $menu_id . '-*.html' ) : array();

		return is_array( $found ) ? $found : array();
	}

	/**
	 * Write a menu's panels.
	 *
	 * Written beside the old file and moved over it, so a visitor never reads
	 * half of one. An unchanged file is left alone: its date is what tells a
	 * browser that the copy it has is still good.
	 *
	 * @param int                  $menu_id Menu id.
	 * @param array<string,string> $panels  Item id => markup.
	 * @return string 'written', 'same' or 'failed'.
	 */
	public static function store( $menu_id, $panels ) {
		$dir = self::dir();

		if ( ! $dir || ! self::ready( $dir['path'] ) ) {
			return 'failed';
		}

		$body = '';

		foreach ( $panels as $item_id => $html ) {
			$body .= '<div data-mmf-panel="' . esc_attr( $item_id ) . '">' . $html . "</div>\n";
		}

		// The same allowlist the markup passes on its way into a page.
		$body = wp_kses( $body, SEOMAUME_Kses::allowed() );

		// A file for the script, not a page: it must not turn up in a search.
		$file = '<!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Menu</title></head>'
			. '<body data-mmf-format="' . (int) self::FORMAT . '" data-mmf-menu="' . (int) $menu_id . '">' . "\n"
			. $body . '</body></html>';

		return self::put( $dir['path'] . '/' . self::filename( $menu_id ), $file );
	}

	/**
	 * Make sure the folder is there and cannot be listed.
	 *
	 * @param string $path Folder.
	 * @return bool
	 */
	public static function ready( $path ) {
		if ( ! wp_mkdir_p( $path ) ) {
			return false;
		}

		if ( ! is_file( $path . '/index.html' ) ) {
			self::put( $path . '/index.html', '' );
		}

		return true;
	}

	/**
	 * Put a file in place in one move.
	 *
	 * WP_Filesystem is meant for updates and may ask for FTP details; this runs
	 * from a page view and from cron, where there is no one to ask. The folder
	 * is the plugin's own, inside uploads.
	 *
	 * @param string $path    Where.
	 * @param string $content What.
	 * @return string 'written', 'same' or 'failed'.
	 */
	private static function put( $path, $content ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_file( $path ) && (string) @file_get_contents( $path ) === $content ) {
			return 'same';
		}

		$temp = $path . '.' . wp_generate_password( 8, false ) . '.tmp';

		if ( strlen( $content ) !== @file_put_contents( $temp, $content ) ) {
			@unlink( $temp );
			return 'failed';
		}

		if ( ! @rename( $temp, $path ) ) {
			@unlink( $temp );
			return 'failed';
		}

		@chmod( $path, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
		// phpcs:enable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged

		return 'written';
	}

	/**
	 * Remove a deleted menu's files.
	 *
	 * @param int $post_id Post id.
	 */
	public static function forget( $post_id ) {
		if ( SEOMAUME_Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		foreach ( self::files( $post_id ) as $file ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * A panel as a plain list of its headings and links.
	 *
	 * This is what the page itself carries. Two elements per link, no pictures,
	 * no icons: enough to be read, crawled and clicked.
	 *
	 * @param string $html Panel markup.
	 * @return string
	 */
	public static function plain( $html ) {
		$out  = '';
		$seen = array();

		preg_match_all(
			'~<a\b[^>]*>.*?</a>|<(?:span|div|p|h[1-6])\b[^>]*\bclass="mmf__heading(?:\s[^"]*)?"[^>]*>~s',
			(string) $html,
			$found,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $found as $match ) {
			list( $tag, $at ) = $match[0];

			if ( 0 !== strpos( $tag, '<a' ) ) {
				// The heading's own words: everything up to where its links start.
				$rest = substr( $html, $at + strlen( $tag ), 2000 );
				$rest = preg_split( '~<a\b|<ul\b|<ol\b|</li>|<li\b|class="mmf__blk~', $rest, 2 );
				$text = self::words( $rest[0] );

				if ( '' !== $text ) {
					$out .= '<li class="mmf__plain-head">' . esc_html( $text ) . '</li>';
				}

				continue;
			}

			if ( ! preg_match( '~\bhref="([^"]*)"~', $tag, $href ) || '' === $href[1] || '#' === $href[1][0] ) {
				continue;
			}

			$url  = esc_url( html_entity_decode( $href[1], ENT_QUOTES, 'UTF-8' ) );
			$text = self::words( $tag );

			// An address esc_url() will not have, such as javascript:.
			if ( '' === $url ) {
				continue;
			}

			// A picture linking where the words beside it already lead.
			if ( '' === $text || false !== strpos( $tag, 'aria-hidden="true"' ) && isset( $seen[ $href[1] ] ) ) {
				continue;
			}

			$key = $href[1] . "\n" . $text;

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ]     = true;
			$seen[ $href[1] ] = true;

			$rel  = preg_match( '~\brel="([^"]*)"~', $tag, $r ) ? ' rel="' . esc_attr( html_entity_decode( $r[1], ENT_QUOTES, 'UTF-8' ) ) . '"' : '';
			$new  = false !== strpos( $tag, 'target="_blank"' ) ? ' target="_blank"' : '';
			$head = false !== strpos( $tag, 'mmf__heading-link' ) ? ' class="mmf__plain-head"' : '';
			$out .= '<li' . $head . '><a href="' . $url . '"' . $rel . $new . '>' . esc_html( $text ) . '</a></li>';
		}

		return '' === $out ? '' : '<ul class="mmf__plain">' . $out . '</ul>';
	}

	/**
	 * The words in a piece of markup, without its badge.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function words( $html ) {
		$html = preg_replace( '~<span class="mmf__badge"[^>]*>.*?</span>~s', '', (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( preg_replace( '~<[^>]+>~', ' ', $html ) ), ENT_QUOTES, 'UTF-8' );

		return trim( (string) preg_replace( '~\s+~u', ' ', $text ) );
	}

	/**
	 * The page's part of a menu without the plain lists.
	 *
	 * Those lists follow the panels. A page holding a slightly older one is
	 * still a good page — the script replaces it — and rebuilding a whole site
	 * for that is what this class exists to avoid.
	 *
	 * @param string $frame Markup.
	 * @return string
	 */
	public static function without_plain( $frame ) {
		return (string) preg_replace( '~<ul class="mmf__plain">.*?</ul>~s', '', (string) $frame );
	}
}
