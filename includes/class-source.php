<?php
/**
 * Content sources. This is the bridge between the menu tree and the actual
 * WordPress / WooCommerce data, so labels and URLs never have to be typed by hand.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Source
 */
class SEOMAUME_Source {

	/**
	 * All source kinds available on this install, grouped for the picker UI.
	 *
	 * @return array
	 */
	public static function kinds() {
		$kinds = array();

		if ( class_exists( 'WooCommerce' ) ) {
			$kinds[] = array(
				'group' => __( 'WooCommerce', 'seomedseb-auto-mega-menu' ),
				'items' => array(
					array( 'kind' => 'product_cat', 'type' => 'taxonomy',  'label' => __( 'Product categories', 'seomedseb-auto-mega-menu' ) ),
					array( 'kind' => 'product_tag', 'type' => 'taxonomy',  'label' => __( 'Brands and tags', 'seomedseb-auto-mega-menu' ) ),
					array( 'kind' => 'product',     'type' => 'post_type', 'label' => __( 'Products', 'seomedseb-auto-mega-menu' ) ),
				),
			);

			// Custom product attributes (pa_*) — brands, colours, etc.
			if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
				$attrs = array();
				foreach ( wc_get_attribute_taxonomies() as $attr ) {
					$attrs[] = array(
						'kind'  => 'pa_' . $attr->attribute_name,
						'type'  => 'taxonomy',
						'label' => $attr->attribute_label,
					);
				}
				if ( $attrs ) {
					$kinds[] = array(
						'group' => __( 'Product attributes', 'seomedseb-auto-mega-menu' ),
						'items' => $attrs,
					);
				}
			}
		}

		$kinds[] = array(
			'group' => __( 'Content', 'seomedseb-auto-mega-menu' ),
			'items' => array(
				array( 'kind' => 'page',     'type' => 'post_type', 'label' => __( 'Pages', 'seomedseb-auto-mega-menu' ) ),
				array( 'kind' => 'post',     'type' => 'post_type', 'label' => __( 'Posts', 'seomedseb-auto-mega-menu' ) ),
				array( 'kind' => 'category', 'type' => 'taxonomy',  'label' => __( 'Categories', 'seomedseb-auto-mega-menu' ) ),
				array( 'kind' => 'post_tag', 'type' => 'taxonomy',  'label' => __( 'Tags', 'seomedseb-auto-mega-menu' ) ),
			),
		);

		$kinds[] = array(
			'group' => __( 'Menus', 'seomedseb-auto-mega-menu' ),
			'items' => array(
				array( 'kind' => 'nav_menu', 'type' => 'nav_menu', 'label' => __( 'WordPress menus', 'seomedseb-auto-mega-menu' ) ),
			),
		);

		$kinds[] = array(
			'group' => __( 'Other', 'seomedseb-auto-mega-menu' ),
			'items' => array(
				array( 'kind' => 'custom', 'type' => 'custom', 'label' => __( 'Custom link', 'seomedseb-auto-mega-menu' ) ),
			),
		);

		/**
		 * Filter the available source kinds.
		 *
		 * @param array $kinds Grouped kinds.
		 */
		return apply_filters( 'seomaume_source_kinds', $kinds );
	}

	/**
	 * Is this kind a taxonomy?
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function is_taxonomy( $kind ) {
		return taxonomy_exists( $kind );
	}

	/**
	 * Search a source. Used by the "vælg kategori" autocomplete field.
	 *
	 * @param string $kind   Taxonomy or post type slug.
	 * @param string $search Search string.
	 * @param int    $limit  Max results.
	 * @return array
	 */
	public static function search( $kind, $search = '', $limit = 20 ) {
		$limit = max( 1, min( 100, (int) $limit ) );

		if ( 'nav_menu' === $kind ) {
			return self::search_nav_menus( $search, $limit );
		}

		if ( self::is_taxonomy( $kind ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $kind,
					'hide_empty' => false,
					'number'     => $limit,
					'search'     => $search,
					'orderby'    => 'name',
				)
			);

			if ( is_wp_error( $terms ) ) {
				return array();
			}

			return array_map(
				function ( $term ) use ( $kind ) {
					return self::format_term( $term, $kind, true );
				},
				$terms
			);
		}

		if ( post_type_exists( $kind ) ) {
			$posts = get_posts(
				array(
					'post_type'      => $kind,
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					's'              => $search,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);

			return array_map(
				function ( $post ) use ( $kind ) {
					return self::format_post( $post, $kind );
				},
				$posts
			);
		}

		return array();
	}

	/**
	 * Search every source at once.
	 *
	 * This is what the picker uses by default: you type "herre" and get
	 * matching categories, products, pages and menus in one list, rather than
	 * having to know which type to pick first.
	 *
	 * @param string $search Search string.
	 * @param int    $limit  Max results per kind.
	 * @return array
	 */
	public static function search_all( $search = '', $limit = 6 ) {
		$out = array();

		foreach ( self::kinds() as $group ) {
			foreach ( $group['items'] as $entry ) {
				if ( 'custom' === $entry['kind'] ) {
					continue;
				}

				$results = self::search( $entry['kind'], $search, $limit );

				foreach ( $results as $row ) {
					$row['group'] = $entry['label'];
					$out[]        = $row;
				}
			}
		}

		return $out;
	}

	/**
	 * Search registered WordPress nav menus.
	 *
	 * @param string $search Search string.
	 * @param int    $limit  Max results.
	 * @return array
	 */
	public static function search_nav_menus( $search = '', $limit = 20 ) {
		$menus = wp_get_nav_menus();
		$out   = array();

		foreach ( $menus as $menu ) {
			if ( $search && false === stripos( $menu->name, $search ) ) {
				continue;
			}

			$out[] = array(
				'kind'        => 'nav_menu',
				'type'        => 'nav_menu',
				'id'          => (int) $menu->term_id,
				'label'       => $menu->name,
				'url'         => '',
				'description' => '',
				'count'       => (int) $menu->count,
				'parent'      => 0,
				'image'       => 0,
				'imageUrl'    => '',
				'hasChildren' => true,
				'context'     => sprintf(
					/* translators: %d: number of items */
					_n( '%d item', '%d items', (int) $menu->count, 'seomedseb-auto-mega-menu' ),
					(int) $menu->count
				),
			);

			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Convert an existing WordPress menu into our tree shape, so a menu that
	 * has already been built under Udseende → Menuer can be pulled straight in.
	 *
	 * @param int $menu_id Nav menu term id.
	 * @return array
	 */
	public static function nav_menu_tree( $menu_id ) {
		$items = wp_get_nav_menu_items( (int) $menu_id );

		if ( ! $items ) {
			return array();
		}

		$by_parent = array();

		foreach ( $items as $item ) {
			$parent = (int) $item->menu_item_parent;

			$kind = 'custom';
			$id   = 0;

			if ( 'taxonomy' === $item->type ) {
				$kind = $item->object;
				$id   = (int) $item->object_id;
			} elseif ( 'post_type' === $item->type ) {
				$kind = $item->object;
				$id   = (int) $item->object_id;
			}

			$by_parent[ $parent ][] = array(
				'menuItemId'  => (int) $item->ID,
				'label'       => $item->title,
				'url'         => 'custom' === $kind ? $item->url : '',
				'description' => $item->description,
				'target'      => $item->target,
				'source'      => array( 'kind' => $kind, 'id' => $id ),
			);
		}

		return self::build_nav_branch( $by_parent, 0, 1 );
	}

	/**
	 * Recursive helper for nav_menu_tree().
	 *
	 * @param array $by_parent Items grouped by parent id.
	 * @param int   $parent    Parent id.
	 * @param int   $depth     Current depth.
	 * @return array
	 */
	private static function build_nav_branch( $by_parent, $parent, $depth ) {
		if ( empty( $by_parent[ $parent ] ) || $depth > 3 ) {
			return array();
		}

		$out = array();

		foreach ( $by_parent[ $parent ] as $item ) {
			$node = SEOMAUME_Data::default_item(
				array(
					'id'          => SEOMAUME_Data::uid( 'item' ),
					'label'       => $item['label'],
					'url'         => $item['url'],
					'description' => $item['description'],
					'target'      => $item['target'],
					'source'      => $item['source'],
				)
			);

			$node['children'] = self::build_nav_branch( $by_parent, $item['menuItemId'], $depth + 1 );

			$out[] = $node;
		}

		return $out;
	}

	/**
	 * Return a taxonomy as a nested tree — used to bulk-insert a whole
	 * category branch into the menu in one click.
	 *
	 * @param string $kind   Taxonomy slug.
	 * @param int    $parent Parent term id (0 = top level).
	 * @param int    $depth  How deep to go.
	 * @return array
	 */
	public static function tree( $kind, $parent = 0, $depth = 3 ) {
		if ( ! self::is_taxonomy( $kind ) || $depth < 1 ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $kind,
				'hide_empty' => false,
				'parent'     => (int) $parent,
				'orderby'    => 'menu_order' === get_option( 'seomaume_term_order' ) ? 'name' : 'name',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$out = array();
		foreach ( $terms as $term ) {
			$row             = self::format_term( $term, $kind, true );
			$row['children'] = self::tree( $kind, $term->term_id, $depth - 1 );
			$out[]           = $row;
		}

		return $out;
	}

	/**
	 * Resolve a single source reference to label / url / image.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Object id.
	 * @return array|null
	 */
	public static function resolve( $kind, $id ) {
		$id = (int) $id;

		if ( ! $id || 'custom' === $kind ) {
			return null;
		}

		// Keyed on the same token as every other cache. Without it a renamed
		// category kept its old address here for an hour after the markup had
		// been rebuilt — the one guarantee a category reference exists for.
		$cache_key = 'seomaume_src_' . SEOMAUME_Cache::version() . '_' . $kind . '_' . $id;
		$cached    = wp_cache_get( $cache_key, 'seomaume' );
		if ( false !== $cached ) {
			return $cached;
		}

		$out = null;

		if ( self::is_taxonomy( $kind ) ) {
			$term = get_term( $id, $kind );
			if ( $term && ! is_wp_error( $term ) ) {
				$out = self::format_term( $term, $kind, true );
			}
		} elseif ( post_type_exists( $kind ) ) {
			$post = get_post( $id );
			if ( $post && 'publish' === $post->post_status ) {
				$out = self::format_post( $post, $kind );
			}
		}

		wp_cache_set( $cache_key, $out, 'seomaume', HOUR_IN_SECONDS );

		return $out;
	}

	/**
	 * Get children of a term, honouring block-level ordering/limit options.
	 *
	 * @param array $source Block source config.
	 * @return array
	 */
	public static function children( $source ) {
		$kind = isset( $source['kind'] ) ? $source['kind'] : '';
		$id   = isset( $source['id'] ) ? (int) $source['id'] : 0;

		if ( ! self::is_taxonomy( $kind ) ) {
			return array();
		}

		$args = array(
			'taxonomy'   => $kind,
			'parent'     => $id,
			'hide_empty' => ! empty( $source['hideEmpty'] ),
			'number'     => isset( $source['limit'] ) ? (int) $source['limit'] : 12,
		);

		$by_order    = false;
		$limit_after = 0;

		switch ( isset( $source['orderby'] ) ? $source['orderby'] : 'name' ) {
			case 'count':
				$args['orderby'] = 'count';
				$args['order']   = 'DESC';
				break;
			case 'menu_order':
				// WooCommerce keeps the manual term order in the term meta
				// "order". Asking get_terms to order by it adds a meta_key,
				// and a meta_key drops every term that lacks it — which on a
				// site without WooCommerce is all of them: building a menu
				// from ordinary categories came back empty. So the terms are
				// fetched as usual and sorted here, those without the field
				// keeping their alphabetical place.
				$args['orderby'] = 'name';
				$by_order        = true;
				$limit_after     = isset( $args['number'] ) ? (int) $args['number'] : 0;
				unset( $args['number'] );
				break;
			default:
				$args['orderby'] = 'name';
		}

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		// One meta query for the whole batch instead of one per term.
		if ( $terms && function_exists( 'update_termmeta_cache' ) ) {
			update_termmeta_cache( wp_list_pluck( $terms, 'term_id' ) );
		}

		if ( ! empty( $by_order ) && $terms ) {
			$terms = array_values( $terms );

			// A stable sort: equal positions keep the name order they came in.
			$position = array();
			foreach ( $terms as $i => $term ) {
				$meta                          = get_term_meta( $term->term_id, 'order', true );
				$position[ $term->term_id ] = array( '' === $meta ? PHP_INT_MAX : (int) $meta, $i );
			}

			usort(
				$terms,
				function ( $a, $b ) use ( $position ) {
					return $position[ $a->term_id ] <=> $position[ $b->term_id ];
				}
			);

			if ( ! empty( $limit_after ) ) {
				$terms = array_slice( $terms, 0, $limit_after );
			}
		}

		$out = array();
		foreach ( $terms as $term ) {
			$row = self::format_term( $term, $kind );

			if ( ! empty( $source['depth'] ) && (int) $source['depth'] > 1 ) {
				$sub            = $source;
				$sub['id']      = $term->term_id;
				$sub['depth']   = (int) $source['depth'] - 1;
				$row['children'] = self::children( $sub );
			}

			$out[] = $row;
		}

		return $out;
	}

	/**
	 * The picture belonging to the category a link points at.
	 *
	 * A heading in a hand-built panel often links to a category, and then its
	 * own picture is the obvious one to show. Just as often it does not: a shop
	 * groups a panel the way it wants the panel to read, so "Outdoor dame" can
	 * be a heading with no category behind it. Nothing is shown then, and
	 * nothing is reported: it is an ordinary heading, not a fault.
	 *
	 * Only links on this site are looked up, and the answer is kept for the
	 * request, since a panel asks about the same handful of addresses.
	 *
	 * @param string $url Link.
	 * @return int Attachment id, or 0.
	 */
	public static function image_for_url( $url ) {
		static $seen = array();

		$url = trim( (string) $url );

		if ( '' === $url ) {
			return 0;
		}

		if ( isset( $seen[ $url ] ) ) {
			return $seen[ $url ];
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		$here = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( $host && $here && strtolower( $host ) !== strtolower( $here ) ) {
			return $seen[ $url ] = 0;
		}

		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$parts = array_values( array_filter( explode( '/', trim( $path, '/' ) ) ) );

		if ( ! $parts ) {
			return $seen[ $url ] = 0;
		}

		$slug  = urldecode( (string) end( $parts ) );
		$image = 0;

		foreach ( array( 'product_cat', 'category' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$term = get_term_by( 'slug', $slug, $taxonomy );

			if ( $term && ! is_wp_error( $term ) ) {
				$image = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
				break;
			}
		}

		return $seen[ $url ] = $image;
	}

	/**
	 * Normalise a term into the shape the renderer and the admin UI both use.
	 *
	 * @param WP_Term $term Term.
	 * @param string  $kind Taxonomy.
	 * @return array
	 */
	private static function format_term( $term, $kind, $with_children = false ) {
		$image = 0;

		if ( 'product_cat' === $kind ) {
			$image = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
		}

		return array(
			'kind'        => $kind,
			'type'        => 'taxonomy',
			'id'          => (int) $term->term_id,
			'label'       => $term->name,
			'url'         => get_term_link( $term ),
			'description' => wp_strip_all_tags( $term->description ),
			'count'       => (int) $term->count,
			'parent'      => (int) $term->parent,
			'image'       => $image,
			'imageUrl'    => $image ? wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
			'hasChildren' => $with_children ? (bool) get_term_children( $term->term_id, $kind ) : null,
			'context'     => $with_children ? self::term_path( $term, $kind ) : '',
		);
	}

	/**
	 * Build "Parent › Child" context so the picker is unambiguous.
	 *
	 * @param WP_Term $term Term.
	 * @param string  $kind Taxonomy.
	 * @return string
	 */
	private static function term_path( $term, $kind ) {
		$path   = array();
		$parent = (int) $term->parent;
		$guard  = 0;

		while ( $parent && $guard < 6 ) {
			$p = get_term( $parent, $kind );
			if ( ! $p || is_wp_error( $p ) ) {
				break;
			}
			array_unshift( $path, $p->name );
			$parent = (int) $p->parent;
			$guard++;
		}

		return implode( ' › ', $path );
	}

	/**
	 * Normalise a post.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $kind Post type.
	 * @return array
	 */
	private static function format_post( $post, $kind ) {
		$image = (int) get_post_thumbnail_id( $post );

		return array(
			'kind'        => $kind,
			'type'        => 'post_type',
			'id'          => (int) $post->ID,
			'label'       => $post->post_title,
			'url'         => get_permalink( $post ),
			'description' => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'count'       => 0,
			'parent'      => (int) $post->post_parent,
			'image'       => $image,
			'imageUrl'    => $image ? wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
			'hasChildren' => false,
			'context'     => get_post_type_object( $kind ) ? get_post_type_object( $kind )->labels->singular_name : '',
		);
	}
}
