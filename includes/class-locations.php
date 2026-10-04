<?php
/**
 * Lets a mega menu take over a registered theme menu location, so it works on
 * themes where you cannot drop a widget/element into the header.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Locations
 */
class SEOMAUME_Locations {

	const OPTION = 'seomaume_locations';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'wp_nav_menu', array( __CLASS__, 'replace' ), 20, 2 );
	}

	/**
	 * Map of theme_location => menu id.
	 *
	 * @return array
	 */
	public static function map() {
		$map = get_option( self::OPTION, array() );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Swap the theme's nav output for ours.
	 *
	 * @param string $output Menu HTML.
	 * @param object $args   wp_nav_menu args.
	 * @return string
	 */
	public static function replace( $output, $args ) {
		$location = isset( $args->theme_location ) ? $args->theme_location : '';

		if ( ! $location ) {
			return $output;
		}

		$map = self::map();

		if ( empty( $map[ $location ] ) ) {
			return $output;
		}

		$html = SEOMAUME_Renderer::render_id( (int) $map[ $location ] );

		return $html ? $html : $output;
	}
}
