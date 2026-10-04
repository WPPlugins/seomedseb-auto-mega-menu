<?php
/**
 * Breakdance element definition for Auto Mega Menu.
 *
 * @package AutoMegaMenu
 */

defined( 'ABSPATH' ) || exit;

return array(
	'slug'     => 'auto_mega_menu',
	'name'     => __( 'Auto Mega Menu', 'seomedseb-auto-mega-menu' ),
	'category' => 'navigation',
	'icon'     => 'menu',
	'controls' => array(
		array(
			'id'      => 'menu_id',
			'label'   => __( 'Choose a mega menu', 'seomedseb-auto-mega-menu' ),
			'type'    => 'dropdown',
			'items'   => array_map(
				function ( $id, $title ) {
					return array( 'value' => (string) $id, 'text' => $title );
				},
				array_keys( SEOMAUME_Post_Type::all() ),
				array_values( SEOMAUME_Post_Type::all() )
			),
			'default' => '',
		),
	),
	'render'   => function ( $props ) {
		$id = isset( $props['menu_id'] ) ? (int) $props['menu_id'] : 0;

		if ( ! $id ) {
			return '<div class="breakdance-placeholder">' . esc_html__( 'Choose a mega menu.', 'seomedseb-auto-mega-menu' ) . '</div>';
		}

		return SEOMAUME_Renderer::render_id( $id );
	},
);
