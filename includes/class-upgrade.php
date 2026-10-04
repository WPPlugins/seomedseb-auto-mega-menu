<?php
/**
 * Carrying a site across the rename of the plugin's own names.
 *
 * The directory requires prefixes of at least four characters, and this
 * plugin's were three: amm_ and mmf_. Renaming a constant is free; renaming
 * the post type the menus live in, and the options a site has saved, is not.
 * A shop that updated would have found its menus gone — the rows would still
 * be in the database, under a name nothing looks for any more.
 *
 * So the first load after the update moves them. It runs once, it is
 * idempotent, and it leaves nothing behind that a later version has to know
 * about.
 *
 * @package SEOmedSEB_Auto_Mega_Menu
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-time move of data saved under the old names.
 */
class SEOMAUME_Upgrade {

	/**
	 * Marks the options as moved.
	 */
	const FLAG = 'seomaume_renamed_from_amm';

	/**
	 * Marks the menus as moved.
	 *
	 * A flag of its own, and a new one. The first version of this move looked
	 * for the menus under amm_menu — the options' old prefix — when the older
	 * builds stored them as mmf_menu. On a site where it ran, it found nothing,
	 * marked itself done, and the new build opened on an empty list while the
	 * menus sat untouched under their old name. This flag lets the corrected
	 * move run on exactly those sites.
	 */
	const MENUS_FLAG = 'seomaume_menus_moved';

	/**
	 * Every name the menus have been stored under.
	 *
	 * @return array
	 */
	private static function old_types() {
		return array( 'mmf_menu', 'amm_menu' );
	}

	/**
	 * Options that changed name, old => new.
	 *
	 * @return array
	 */
	private static function options() {
		return array(
			'amm_uses_products'            => 'seomaume_uses_products',
			'amm_purged_for'               => 'seomaume_purged_for',
			'amm_delete_data_on_uninstall' => 'seomaume_delete_data_on_uninstall',
			'mmf_locations'                => 'seomaume_locations',
			'mmf_cache_version'            => 'seomaume_cache_version',
			'mmf_term_order'               => 'seomaume_term_order',
		);
	}

	/**
	 * Hook it up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'run' ), 5 );
	}

	/**
	 * Move anything still saved under the old names.
	 */
	public static function run() {
		if ( ! get_option( self::FLAG ) ) {
			foreach ( self::options() as $old => $new ) {
				$value = get_option( $old, null );

				if ( null !== $value && false === get_option( $new, false ) ) {
					update_option( $new, $value, false );
				}

				delete_option( $old );
			}

			update_option( self::FLAG, 1, false );
		}

		if ( get_option( self::MENUS_FLAG ) ) {
			return;
		}

		// The menus themselves. A site has a handful; -1 is safe here and the
		// alternative — a direct query on the posts table — is worse.
		$menus = get_posts(
			array(
				'post_type'              => self::old_types(),
				'post_status'            => 'any',
				'numberposts'            => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $menus as $id ) {
			wp_update_post(
				array(
					'ID'        => $id,
					'post_type' => SEOMAUME_Post_Type::POST_TYPE,
				)
			);
		}

		update_option( self::MENUS_FLAG, 1, false );
	}
}
