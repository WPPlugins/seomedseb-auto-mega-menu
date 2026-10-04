<?php
/**
 * The mmf_menu post type. Each menu is one post; the tree lives in post meta as JSON.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Post_Type
 */
class SEOMAUME_Post_Type {

	const POST_TYPE = 'seomaume_menu';
	const META_TREE  = '_mmf_tree';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the post type.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Auto Mega Menu', 'seomedseb-auto-mega-menu' ),
					'singular_name' => __( 'Mega Menu', 'seomedseb-auto-mega-menu' ),
					'add_new_item'  => __( 'New mega menu', 'seomedseb-auto-mega-menu' ),
					'edit_item'     => __( 'Edit mega menu', 'seomedseb-auto-mega-menu' ),
				),
				'public'          => false,
				'show_ui'         => false, // We ship our own builder screen.
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'rewrite'         => false,
				'query_var'       => false,
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Fetch all menus as id => title.
	 *
	 * @return array<int,string>
	 */
	public static function all() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'numberposts'    => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'suppress_filters' => false,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			$out[ $post->ID ] = $post->post_title;
		}
		return $out;
	}
}
