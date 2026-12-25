<?php
/**
 * Page-cache refresh: one quiet, deferred update instead of a purge per change.
 *
 * The menu sits inside every page a page cache stores, so a menu change has to
 * reach that cache somehow. Up to 1.0.11 every change did it at once and with
 * the hardest tool available: a full NitroPack purge. On a live shop that
 * threw away more than 8,000 optimised pages in the middle of the Christmas
 * trade, every visitor got unoptimised pages (2–4 s server time, 1–3 MB of
 * HTML) until NitroPack had rebuilt them, and the rebuild spent quota the shop
 * did not have. Creating categories in bulk did it once per category.
 *
 * Three rules replace that:
 *
 * 1. Debounce. A change only records that something happened and schedules
 *    one event a few minutes ahead. Changes that arrive while it waits ride
 *    along; they do not push it back. Twenty new categories are one refresh.
 *
 * 2. Only when visitors would see a difference. The event renders every menu
 *    and its CSS and compares a fingerprint with the last one sent to the page
 *    caches. Same fingerprint, no call at all — so a save that changes nothing
 *    visible, or a plugin update that leaves the markup as it was, costs
 *    nothing.
 *
 * 3. Invalidate, never purge, on NitroPack. An invalidated page keeps being
 *    served, fast, while NitroPack rebuilds it in the background. If the
 *    installed NitroPack cannot invalidate, nothing is sent: an old menu for a
 *    while is better than a slow shop.
 *
 * A menu whose panels live in a file of their own (SEOMAUME_Panels) is told
 * apart in two: a change inside a panel is a new version of that file and
 * nothing else, and only a change to the bar itself reaches a page cache.
 *
 * Every run is written to a short log on the plugin's admin page, so "why was
 * the cache cleared?" always has an answer.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Refresh
 */
class SEOMAUME_Refresh {

	const HOOK          = 'seomaume_refresh_pages';
	const PENDING       = 'seomaume_refresh_pending';
	const FINGERPRINT   = 'seomaume_page_fingerprint';
	const LOG           = 'seomaume_log';
	const LOCK          = 'seomaume_refresh_lock';
	const LOG_SIZE      = 20;
	const SEEN          = 'seomaume_menus_in_use';
	const SEEN_DAYS     = 60;

	/**
	 * Seconds a run may spend making thumbnails. What is left is made by a
	 * run of its own a minute later.
	 */
	const THUMB_SECONDS = 15;
	const DEFAULT_DELAY = 600;

	/**
	 * Reasons whose only effect is new plugin code. With no fingerprint on
	 * record, these set one instead of refreshing: the shop's pages were made
	 * with the same menu, and refreshing a whole site to find that out is
	 * exactly the cost this class exists to avoid.
	 */
	const KIND_UPDATE = 'update';
	const KIND_CHANGE = 'change';

	/**
	 * Hook the scheduled run.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Seconds between the first change and the refresh.
	 *
	 * @return int
	 */
	public static function delay() {
		/**
		 * Filter how long a change waits before the page caches are refreshed.
		 * Everything that changes in the meantime is sent along in one go.
		 *
		 * @param int $seconds Seconds. At least 60.
		 */
		return max( 60, (int) apply_filters( 'seomaume_refresh_delay', self::DEFAULT_DELAY ) );
	}

	/**
	 * Record that the menu may have changed, and make sure a refresh is due.
	 *
	 * Cheap on purpose: this runs inside category saves and menu saves, so it
	 * renders nothing and calls no page cache.
	 *
	 * @param string $reason Why, in a few words, for the log.
	 * @param string $kind   self::KIND_CHANGE or self::KIND_UPDATE.
	 * @param int    $delay  Seconds to wait, 0 for the usual time.
	 * @return int Unix time the refresh is due.
	 */
	public static function request( $reason, $kind = self::KIND_CHANGE, $delay = 0 ) {
		$pending = self::pending();

		if ( empty( $pending['since'] ) ) {
			$pending['since'] = time();
		}

		$pending['count'] = (int) $pending['count'] + 1;

		$reason = (string) $reason;
		if ( ! in_array( $reason, $pending['reasons'], true ) && count( $pending['reasons'] ) < 10 ) {
			$pending['reasons'][] = $reason;
		}

		if ( self::KIND_UPDATE !== $kind ) {
			$pending['change'] = true;
		}

		update_option( self::PENDING, $pending, false );

		$next = wp_next_scheduled( self::HOOK );

		if ( ! $next ) {
			$next = time() + ( $delay > 0 ? $delay : self::delay() );
			wp_schedule_single_event( $next, self::HOOK );
			self::log( 'queued', array( $reason ), null, '' );
		}

		return (int) $next;
	}

	/**
	 * What is waiting to be sent.
	 *
	 * @return array{since:int,count:int,reasons:array,change:bool}
	 */
	public static function pending() {
		$pending = get_option( self::PENDING, array() );
		$pending = is_array( $pending ) ? $pending : array();

		return array(
			'since'   => isset( $pending['since'] ) ? (int) $pending['since'] : 0,
			'count'   => isset( $pending['count'] ) ? (int) $pending['count'] : 0,
			'reasons' => isset( $pending['reasons'] ) && is_array( $pending['reasons'] ) ? array_values( $pending['reasons'] ) : array(),
			'change'  => ! empty( $pending['change'] ),
		);
	}

	/**
	 * The scheduled run: render once, compare, and refresh only on a change.
	 */
	public static function run() {
		// Two runs at once would both see a change and both call the cache.
		// The one that steps aside reschedules itself: WordPress has already
		// removed this event, and without a new one the waiting changes would
		// sit there until something else happened to change.
		if ( get_transient( self::LOCK ) ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
			}
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		$pending = self::pending();
		delete_option( self::PENDING );

		$reasons = $pending['reasons'];
		if ( $pending['count'] > count( $reasons ) ) {
			$reasons[]= sprintf( '%d changes in total', $pending['count'] );
		}

		$menus    = self::menus_in_use();
		$previous = get_option( self::FINGERPRINT, '' );
		$notes    = array();
		$now      = self::fingerprints( $menus, $notes );

		// Up to 1.1.0 this was one fingerprint for every menu together, which
		// cannot be compared with these. After an update alone that is no
		// reason to touch a page cache: the menus are the ones pages have.
		$known = is_array( $previous );

		if ( ! $known && ! $pending['change'] ) {
			update_option( self::FINGERPRINT, $now, false );
			self::log( 'baseline', $reasons, false, self::sentence( 'No page cache called: first check after the update, recorded as the starting point.', $notes ) );
		} elseif ( $known && ! self::changed( $previous, $now ) ) {
			update_option( self::FINGERPRINT, $now, false );
			self::log( 'unchanged', $reasons, (bool) $notes, self::sentence( $notes ? 'No page cache called: nothing in the pages themselves changed.' : 'No page cache called: the menu visitors see is the same.', $notes ) );
		} else {
			$result = self::refresh_page_caches( 'Auto Mega Menu: ' . implode( '; ', $reasons ) );

			// A failed call keeps the old fingerprint, so the next run tries again.
			if ( $result['ok'] ) {
				update_option( self::FINGERPRINT, $now, false );
			}

			self::log( $result['ok'] ? 'refreshed' : 'failed', $reasons, true, self::sentence( implode( ' · ', $result['done'] ), $notes ) );
		}

		delete_transient( self::LOCK );
	}

	/**
	 * Put the notes about panel files in front of what was done.
	 *
	 * @param string   $done  What was done about the page caches.
	 * @param string[] $notes Notes.
	 * @return string
	 */
	private static function sentence( $done, $notes ) {
		return implode( ' · ', array_merge( $notes, array( $done ) ) );
	}

	/**
	 * Did anything that is in the pages change?
	 *
	 * A menu that is no longer in use is not a change: no page has it. One
	 * that is new here is, because it may have been edited since the pages
	 * that show it were stored.
	 *
	 * @param array $before Fingerprints from the last run.
	 * @param array $now    Fingerprints now.
	 * @return bool
	 */
	private static function changed( $before, $now ) {
		foreach ( $now as $key => $hash ) {
			if ( ! isset( $before[ $key ] ) || $before[ $key ] !== $hash ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Note that a page asked for this menu.
	 *
	 * Shops keep menus nobody sees: a backup, a set of campaign buttons put
	 * away for next year. They were counted like the rest, so saving a backup
	 * refreshed every page on the site, and their CSS went out with each one.
	 * A menu counts as in use when a page has asked for it lately.
	 *
	 * @param int $menu_id Menu id.
	 */
	public static function mark_seen( $menu_id ) {
		if ( is_admin() ) {
			return;
		}

		$menu_id = (int) $menu_id;
		$seen    = get_option( self::SEEN, array() );
		$seen    = is_array( $seen ) ? $seen : array();

		// Once a day is enough to know, and keeps a page view from writing.
		if ( isset( $seen[ $menu_id ] ) && $seen[ $menu_id ] > time() - DAY_IN_SECONDS ) {
			return;
		}

		$seen[ $menu_id ] = time();

		foreach ( $seen as $id => $when ) {
			if ( $when < time() - self::SEEN_DAYS * DAY_IN_SECONDS ) {
				unset( $seen[ $id ] );
			}
		}

		update_option( self::SEEN, $seen );
	}

	/**
	 * The menus pages have asked for lately.
	 *
	 * All of them while nothing is known yet, which is what every version up
	 * to 1.1.0 did.
	 *
	 * @return int[]
	 */
	public static function menus_in_use() {
		$all  = array_map( 'intval', array_keys( SEOMAUME_Post_Type::all() ) );
		$seen = get_option( self::SEEN, array() );

		if ( ! is_array( $seen ) || ! $seen ) {
			return $all;
		}

		$since = time() - self::SEEN_DAYS * DAY_IN_SECONDS;
		$used  = array();

		foreach ( $all as $menu_id ) {
			if ( isset( $seen[ $menu_id ] ) && $seen[ $menu_id ] >= $since ) {
				$used[] = $menu_id;
			}
		}

		return $used ? $used : $all;
	}

	/**
	 * A fingerprint per menu of what it puts in a page: the markup and the
	 * CSS. And one for which menu sits in which theme location.
	 *
	 * Panels kept in a file are written here, and left out of the fingerprint:
	 * no page contains them.
	 *
	 * The plugin version is deliberately not part of it. An update that leaves
	 * the markup and CSS as they were has nothing to show visitors, and on a
	 * shop with NitroPack a whole-site refresh is not free.
	 *
	 * @param int[]    $menus Menu ids.
	 * @param string[] $notes Filled with what happened to panel files.
	 * @return array<string,string>
	 */
	public static function fingerprints( $menus, &$notes = array() ) {
		$out = array(
			'locations' => md5( (string) wp_json_encode( get_option( SEOMAUME_Locations::OPTION, array() ) ) ),
		);

		$in_file = false;
		SEOMAUME_Thumbs::start( self::THUMB_SECONDS );

		foreach ( $menus as $menu_id ) {
			$data = SEOMAUME_Data::get( $menu_id );
			$html = '';

			if ( SEOMAUME_Panels::enabled( $data['settings'], $menu_id ) ) {
				$split  = SEOMAUME_Renderer::split( $data );
				$result = $split['panels'] ? SEOMAUME_Panels::store( $menu_id, $split['panels'] ) : 'failed';

				if ( 'failed' !== $result ) {
					$in_file = true;
					$html    = SEOMAUME_Panels::without_plain( $split['frame'] );

					// Only this language's file was written. Where there are
					// others, their pages are the ones that bring them up to
					// date, so a change inside a panel has to count.
					if ( SEOMAUME_Panels::has_variants( $menu_id ) ) {
						$html .= self::without_images( implode( '', $split['panels'] ) );
					}

					if ( 'written' === $result ) {
						$notes[] = 'Panel file updated for menu ' . (int) $menu_id;
					}
				} elseif ( $split['panels'] ) {
					$notes[] = 'Panel file for menu ' . (int) $menu_id . ' could not be written, so its panels stay in the pages';
				}
			}

			if ( '' === $html ) {
				$html = SEOMAUME_Renderer::render( $data );
			}

			$out[ 'menu_' . (int) $menu_id ] = md5( self::stable( $html ) . "\n" . self::stable( SEOMAUME_Css::build( $data ) ) );
		}

		if ( SEOMAUME_Thumbs::stop() > 0 ) {
			self::request( 'more thumbnails to make', self::KIND_UPDATE, MINUTE_IN_SECONDS );
		} elseif ( $in_file ) {
			SEOMAUME_Thumbs::prune();
		}

		return $out;
	}

	/**
	 * Markup without its pictures, whose addresses change as thumbnails are
	 * made.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function without_images( $html ) {
		return (string) preg_replace( '~<img\b[^>]*>~i', '', $html );
	}

	/**
	 * Remove what may differ between two renders of the same menu.
	 *
	 * An item stored without an id is given a random one each time it is read
	 * (SEOMAUME_Data::uid). That id is never seen by a visitor, but it would
	 * make every fingerprint new and every run a refresh.
	 *
	 * @param string $text Markup or CSS.
	 * @return string
	 */
	public static function stable( $text ) {
		return (string) preg_replace( '/\b(item|row|col|sec|blk|li|x)_[0-9a-f]{8}\b/', '$1_*', (string) $text );
	}

	/**
	 * Tell the page caches on the site that the menu changed.
	 *
	 * NitroPack is invalidated, never purged. The other caches keep the purge
	 * they always had: they rebuild a page on its next visit and cost no
	 * quota, and the debounce and fingerprint above already make the call
	 * rare.
	 *
	 * @param string $reason Why.
	 * @return array{ok:bool,done:array}
	 */
	public static function refresh_page_caches( $reason ) {
		$done = array();
		$ok   = true;

		/**
		 * Filter whether the plugin talks to page caches at all.
		 *
		 * @param bool   $refresh Refresh.
		 * @param string $reason  Why.
		 */
		if ( ! apply_filters( 'seomaume_refresh_page_caches', true, $reason ) ) {
			return array(
				'ok'   => true,
				'done' => array( 'Page caches left alone (seomaume_refresh_page_caches filter).' ),
			);
		}

		if ( function_exists( 'nitropack_sdk_invalidate' ) ) {
			try {
				$status = nitropack_sdk_invalidate( null, null, $reason );
				$ok     = false !== $status;
				$done[] = $ok ? 'NitroPack: invalidated (old pages stay fast while rebuilt)' : 'NitroPack: invalidate failed, will retry on the next change';
			} catch ( \Throwable $e ) {
				$ok     = false;
				$done[] = 'NitroPack: invalidate failed, will retry on the next change';
			}
		} elseif ( function_exists( 'nitropack_invalidate' ) ) {
			try {
				// false: the whole site is already covered, no separate listing pass.
				nitropack_invalidate( null, null, $reason, false );
				$done[] = 'NitroPack: invalidation queued (old pages stay fast while rebuilt)';
			} catch ( \Throwable $e ) {
				$ok     = false;
				$done[] = 'NitroPack: invalidate failed, will retry on the next change';
			}
		} elseif ( function_exists( 'nitropack_purge' ) ) {
			$done[] = 'NitroPack: not called. This version cannot invalidate, and a purge would serve unoptimised pages.';
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'WP Rocket: cleared';
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'W3 Total Cache: cleared';
		}

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'WP Super Cache: cleared';
		}

		// LiteSpeed Cache's own documented purge hook; nothing happens if it is
		// not installed. The name is LiteSpeed's, not ours.
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$done[] = 'LiteSpeed: cleared';
		}

		/**
		 * Fires after the menu has told the known page caches it changed.
		 *
		 * @param string $reason Why.
		 */
		do_action( 'seomaume_purge_page_caches', $reason );

		if ( ! $done ) {
			$done[] = 'No page cache found.';
		}

		return array(
			'ok'   => $ok,
			'done' => $done,
		);
	}

	/**
	 * Append to the log, newest first, keeping the last LOG_SIZE entries.
	 *
	 * @param string    $event   queued|baseline|unchanged|refreshed|failed.
	 * @param array     $reasons What triggered it.
	 * @param bool|null $changed Whether the visible menu changed, null if not checked.
	 * @param string    $action  What was done about it.
	 */
	public static function log( $event, $reasons, $changed, $action ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();

		array_unshift(
			$log,
			array(
				't'       => time(),
				'event'   => (string) $event,
				'reasons' => array_values( array_map( 'strval', (array) $reasons ) ),
				'changed' => $changed,
				'action'  => (string) $action,
			)
		);

		update_option( self::LOG, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/**
	 * The log, newest first.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::LOG, array() );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * Stop the scheduled run. Used on deactivation and uninstall.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
