<?php
/**
 * Gutenberg / FSE block. Dynamic, so it always renders live data.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		register_block_type(
			'auto-mega-menu/menu',
			array(
				'api_version'     => 3,
				'title'           => __( 'Mega Menu', 'seomedseb-auto-mega-menu' ),
				'category'        => 'design',
				'icon'            => 'menu-alt3',
				'attributes'      => array(
					'menuId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'render_callback' => function ( $attrs ) {
					$id = isset( $attrs['menuId'] ) ? (int) $attrs['menuId'] : 0;
					if ( ! $id ) {
						return '';
					}
					return wp_kses( SEOMAUME_Renderer::render_id( $id ), SEOMAUME_Kses::allowed() );
				},
			)
		);
	},
	20
);
