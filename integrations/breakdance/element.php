<?php
/**
 * Breakdance integration.
 *
 * Breakdance loads elements from a directory of PHP files that each return an
 * element definition. Registration happens on its own hook, and the directory
 * is namespaced so element slugs cannot collide with other plugins.
 *
 * Honest caveat: this has been written against Breakdance's documented
 * registration API but never executed on an install with Breakdance active.
 * The shortcode path below always works, so the menu is usable either way.
 *
 * @package AutoMegaMenu
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'breakdance_loaded',
	function () {
		if ( ! function_exists( '\Breakdance\ElementStudio\registerElementDirectory' ) ) {
			return;
		}

		\Breakdance\ElementStudio\registerElementDirectory(
			SEOMAUME_PATH . 'integrations/breakdance/elements',
			'AutoMegaMenu\\Elements'
		);
	}
);

/**
 * Expose the saved menus to Breakdance's dynamic data picker, so a Shortcode
 * or Rich Text element can pull one in without typing an id.
 */
add_filter(
	'breakdance_dynamic_data_sources',
	function ( $sources ) {
		$sources['auto_mega_menu'] = array(
			'label'    => __( 'Auto Mega Menu', 'seomedseb-auto-mega-menu' ),
			'category' => 'Navigation',
			'options'  => array_map(
				function ( $id, $title ) {
					return array( 'value' => $id, 'label' => $title );
				},
				array_keys( SEOMAUME_Post_Type::all() ),
				array_values( SEOMAUME_Post_Type::all() )
			),
			'callback' => function ( $args ) {
				return SEOMAUME_Renderer::render_id( isset( $args['id'] ) ? (int) $args['id'] : 0 );
			},
		);

		return $sources;
	}
);

/**
 * Breakdance renders its canvas through AJAX, so assets enqueued during a
 * normal page load are not present. Print them into the builder frame.
 */
add_action(
	'breakdance_render_content',
	function () {
		if ( function_exists( 'SEOMAUME_Assets::enqueue' ) ) {
			SEOMAUME_Assets::enqueue();
		}
	}
);
