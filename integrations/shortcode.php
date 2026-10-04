<?php
/**
 * Shortcode + template tag. The universal fallback that works on any theme.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolve a menu reference to a post id.
 *
 * Accepts a numeric id, a slug, or the menu's title, so a shortcode can read
 * [auto_mega_menu name="hovedmenu"] instead of quoting a database id.
 *
 * @param string|int $ref Reference.
 * @return int
 */
function seomaume_resolve_menu( $ref ) {
	$ref = trim( (string) $ref );

	if ( '' === $ref ) {
		return 0;
	}

	if ( is_numeric( $ref ) ) {
		return (int) $ref;
	}

	$post = get_page_by_path( sanitize_title( $ref ), OBJECT, SEOMAUME_Post_Type::POST_TYPE );

	if ( $post ) {
		return (int) $post->ID;
	}

	// Fall back to a title match so the name shown in the builder just works.
	$found = get_posts(
		array(
			'post_type'      => SEOMAUME_Post_Type::POST_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 1,
			'title'          => $ref,
			'fields'         => 'ids',
		)
	);

	return $found ? (int) $found[0] : 0;
}

/**
 * The shortcode callback, shared by every alias.
 *
 * @param array $atts Attributes.
 * @return string
 */
function seomaume_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'id'   => 0,
			'name' => '',
			'slug' => '',
		),
		$atts
	);

	$ref = $atts['name'] ? $atts['name'] : ( $atts['slug'] ? $atts['slug'] : $atts['id'] );

	// Escaped where it leaves the plugin, through the menu's own allowlist.
	return wp_kses( SEOMAUME_Renderer::render_id( seomaume_resolve_menu( $ref ) ), SEOMAUME_Kses::allowed() );
}

// The readable form, plus the original so existing pages keep working.
add_shortcode( 'auto_mega_menu', 'seomaume_shortcode' );

/**
 * Template tag: seomaume_menu( 12 );
 *
 * Declared plainly: wrapping it in function_exists() would let anything that
 * loads first with the same name silently replace it.
 *
 * @param int  $menu_id Menu id.
 * @param bool $echo    Echo or return.
 * @return string
 */
function seomaume_menu( $menu_id, $echo = true ) {
	$html = wp_kses( SEOMAUME_Renderer::render_id( $menu_id ), SEOMAUME_Kses::allowed() );

	if ( $echo ) {
		echo wp_kses( $html, SEOMAUME_Kses::allowed() );
	}

	return $html;
}
