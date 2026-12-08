<?php
/**
 * REST API powering the builder UI.
 *
 * @package MegaMenuForge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SEOMAUME_Rest
 */
class SEOMAUME_Rest {

	const NS = 'seomaume/v1';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/menus',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'list_menus' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'create_menu' ),
					'args'                => array(
						'title' => array( 'type' => 'string', 'required' => true ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/menus/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'get_menu' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'save_menu' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'delete_menu' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/sources',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function () {
					return rest_ensure_response( SEOMAUME_Source::kinds() );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/presets',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function () {
					return rest_ensure_response( SEOMAUME_Presets::all() );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/tokens',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function () {
					return rest_ensure_response(
						array(
							'groups'     => SEOMAUME_Tokens::groups(),
							'devices'    => SEOMAUME_Tokens::devices(),
							'imageSizes' => SEOMAUME_Media::sizes(),
						)
					);
				},
			)
		);

		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'search' ),
				'args'                => array(
					'kind'   => array( 'type' => 'string', 'default' => 'all' ),
					'search' => array( 'type' => 'string', 'default' => '' ),
					'limit'  => array( 'type' => 'integer', 'default' => 20 ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/tree',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'tree' ),
				'args'                => array(
					'kind'   => array( 'type' => 'string', 'required' => true ),
					'parent' => array( 'type' => 'integer', 'default' => 0 ),
					'depth'  => array( 'type' => 'integer', 'default' => 3 ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/menus/(?P<id>\d+)/export',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'export' ),
			)
		);

		register_rest_route(
			self::NS,
			'/import',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'import' ),
			)
		);

		register_rest_route(
			self::NS,
			'/options',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => function () {
						return rest_ensure_response(
							array( 'deleteDataOnUninstall' => (bool) get_option( 'seomaume_delete_data_on_uninstall' ) )
						);
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => function ( $req ) {
						$body = $req->get_json_params();
						update_option( 'seomaume_delete_data_on_uninstall', ! empty( $body['deleteDataOnUninstall'] ) );
						return rest_ensure_response( array( 'saved' => true ) );
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/locations',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'get_locations' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'callback'            => array( __CLASS__, 'save_locations' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/icons',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function () {
					return rest_ensure_response( SEOMAUME_Icons::for_picker() );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/resolve',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function ( $req ) {
					return rest_ensure_response(
						SEOMAUME_Source::resolve(
							sanitize_key( $req->get_param( 'kind' ) ),
							(int) $req->get_param( 'id' )
						)
					);
				},
				'args'                => array(
					'kind' => array( 'type' => 'string', 'required' => true ),
					'id'   => array( 'type' => 'integer', 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/menus/(?P<id>\d+)/apply-all',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'apply_all' ),
			)
		);

		register_rest_route(
			self::NS,
			'/autobuild',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'autobuild' ),
			)
		);

		register_rest_route(
			self::NS,
			'/nav-menu/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => function ( $req ) {
					return rest_ensure_response( SEOMAUME_Source::nav_menu_tree( (int) $req['id'] ) );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/preview/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'callback'            => array( __CLASS__, 'preview' ),
			)
		);
	}

	/**
	 * List menus.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_menus() {
		$out = array();
		foreach ( SEOMAUME_Post_Type::all() as $id => $title ) {
			$post = get_post( $id );
			$slug = $post ? $post->post_name : '';

			$out[] = array(
				'id'        => $id,
				'title'     => $title,
				'slug'      => $slug,
				'shortcode' => $slug
					? '[auto_mega_menu name="' . $slug . '"]'
					: '[auto_mega_menu id="' . $id . '"]',
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Create a menu.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_menu( $req ) {
		$id = wp_insert_post(
			array(
				'post_type'   => SEOMAUME_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $req->get_param( 'title' ) ),
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$preset   = $req->get_param( 'preset' );
		$presets  = SEOMAUME_Presets::all();
		$chosen   = ( $preset && isset( $presets[ $preset ] ) ) ? $presets[ $preset ]['settings'] : SEOMAUME_Presets::modern();
		$settings = SEOMAUME_Data::deep_merge( SEOMAUME_Data::default_settings(), $chosen );

		// Full-width panels are what a category menu needs; a 900px box next
		// to the first item is never the right answer for a shop.
		$settings['style']['panel']['width'] = 'full';

		SEOMAUME_Data::save( $id, array( 'settings' => $settings, 'items' => array() ) );

		return rest_ensure_response( self::shape( SEOMAUME_Data::get( $id ) ) );
	}

	/**
	 * Get one menu.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	/**
	 * Make the shape of a response honest about what it is.
	 *
	 * PHP has one array type, and an empty one encodes as [] — a JSON array.
	 * So a settings group with nothing in it arrives at the browser as a list,
	 * and setting a property on a list is quietly lost when it is sent back.
	 *
	 * That cost five separate attempts today: a badge, a style on a menu item,
	 * two breakpoints, and a caret. Each time the request returned 200 and the
	 * value was simply gone. The builder works around it internally; anything
	 * else talking to this API has no reason to expect it.
	 *
	 * Maps come out as objects, whether or not they hold anything. Lists —
	 * items, blocks, columns, rows — stay lists.
	 *
	 * @param array $data Menu data.
	 * @return array Data with its maps typed as objects.
	 */
	private static function shape( $data ) {
		$maps = array( 'style', 'responsive', 'images', 'mobile', 'a11y', 'seo', 'performance' );

		foreach ( $maps as $key ) {
			if ( ! isset( $data['settings'][ $key ] ) ) {
				continue;
			}

			$group = $data['settings'][ $key ];

			if ( is_array( $group ) ) {
				foreach ( $group as $inner => $value ) {
					if ( is_array( $value ) && ! SEOMAUME_Data::is_list( $value ) ) {
						$group[ $inner ] = (object) $value;
					}
				}

				$data['settings'][ $key ] = (object) $group;
			}
		}

		// A menu item's own style is a map too, and empty is its normal state.
		if ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
			$data['items'] = self::shape_items( $data['items'] );
		}

		return $data;
	}

	/**
	 * The same, for every item and its children.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function shape_items( $items ) {
		foreach ( $items as $i => $item ) {
			if ( isset( $item['style'] ) && is_array( $item['style'] ) ) {
				foreach ( $item['style'] as $group => $tokens ) {
					if ( is_array( $tokens ) ) {
						$item['style'][ $group ] = (object) $tokens;
					}
				}

				$item['style'] = (object) $item['style'];
			}

			if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				$item['children'] = self::shape_items( $item['children'] );
			}

			$items[ $i ] = $item;
		}

		return $items;
	}

	public static function get_menu( $req ) {
		$id = (int) $req['id'];

		if ( get_post_type( $id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return new WP_Error( 'seomaume_not_found', __( 'That menu does not exist.', 'seomedseb-auto-mega-menu' ), array( 'status' => 404 ) );
		}

		$data = SEOMAUME_Data::get( $id );
		$post = get_post( $id );

		$data['slug']      = $post ? $post->post_name : '';
		$data['shortcode'] = $data['slug']
			? '[auto_mega_menu name="' . $data['slug'] . '"]'
			: '[auto_mega_menu id="' . $id . '"]';

		return rest_ensure_response( self::shape( $data ) );
	}

	/**
	 * Save a menu.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_menu( $req ) {
		$id = (int) $req['id'];

		if ( get_post_type( $id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return new WP_Error( 'seomaume_not_found', __( 'That menu does not exist.', 'seomedseb-auto-mega-menu' ), array( 'status' => 404 ) );
		}

		$body = $req->get_json_params();

		if ( ! empty( $body['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => sanitize_text_field( $body['title'] ),
				)
			);
		}

		SEOMAUME_Data::save( $id, $body );

		return rest_ensure_response( self::shape( SEOMAUME_Data::get( $id ) ) );
	}

	/**
	 * Delete a menu.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function delete_menu( $req ) {
		$id = (int) $req['id'];

		// The route takes any number. Without this it would trash whatever post
		// that number belonged to — a page, a product — for anyone allowed to
		// edit menus.
		if ( get_post_type( $id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return new WP_Error( 'seomaume_not_found', __( 'That menu does not exist.', 'seomedseb-auto-mega-menu' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'delete_post', $id ) ) {
			return new WP_Error( 'seomaume_forbidden', __( 'You are not allowed to delete this menu.', 'seomedseb-auto-mega-menu' ), array( 'status' => 403 ) );
		}

		wp_trash_post( $id );

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Autocomplete search.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function search( $req ) {
		$kind = sanitize_key( $req->get_param( 'kind' ) );

		// An empty or "all" kind searches every source at once.
		if ( '' === $kind || 'all' === $kind ) {
			return rest_ensure_response(
				SEOMAUME_Source::search_all(
					sanitize_text_field( $req->get_param( 'search' ) ),
					6
				)
			);
		}

		return rest_ensure_response(
			SEOMAUME_Source::search(
				sanitize_key( $req->get_param( 'kind' ) ),
				sanitize_text_field( $req->get_param( 'search' ) ),
				(int) $req->get_param( 'limit' )
			)
		);
	}

	/**
	 * Taxonomy tree for bulk import.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function tree( $req ) {
		return rest_ensure_response(
			SEOMAUME_Source::tree(
				sanitize_key( $req->get_param( 'kind' ) ),
				(int) $req->get_param( 'parent' ),
				(int) $req->get_param( 'depth' )
			)
		);
	}

	/**
	 * Export a menu as portable JSON.
	 *
	 * Source references are exported by slug as well as id, because ids differ
	 * between sites. On import the slug is looked up first and the id is only
	 * a fallback — otherwise a menu moved to another shop would point at
	 * whatever category happened to share the number.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export( $req ) {
		$id = (int) $req['id'];

		if ( get_post_type( $id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return new WP_Error( 'seomaume_not_found', __( 'That menu does not exist.', 'seomedseb-auto-mega-menu' ), array( 'status' => 404 ) );
		}

		$data = SEOMAUME_Data::get( $id );

		return rest_ensure_response(
			array(
				'format'   => 'seomedseb-auto-mega-menu',
				'version'  => SEOMAUME_VERSION,
				'exported' => gmdate( 'c' ),
				'title'    => $data['title'],
				'settings' => $data['settings'],
				'items'    => self::annotate_slugs( $data['items'] ),
			)
		);
	}

	/**
	 * Walk a tree adding a slug alongside every source id.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function annotate_slugs( $items ) {
		foreach ( $items as &$item ) {
			$kind = isset( $item['source']['kind'] ) ? $item['source']['kind'] : '';
			$sid  = isset( $item['source']['id'] ) ? (int) $item['source']['id'] : 0;

			if ( $sid && $kind ) {
				$slug = self::slug_for( $kind, $sid );

				if ( '' !== $slug ) {
					$item['source']['slug'] = $slug;
				}
			}

			if ( ! empty( $item['megamenu']['auto']['source']['id'] ) ) {
				$a         = $item['megamenu']['auto']['source'];
				$auto_slug = self::slug_for( $a['kind'], (int) $a['id'] );

				if ( '' !== $auto_slug ) {
					$item['megamenu']['auto']['source']['slug'] = $auto_slug;
				}
			}

			if ( ! empty( $item['children'] ) ) {
				$item['children'] = self::annotate_slugs( $item['children'] );
			}
		}

		unset( $item );

		return $items;
	}

	/**
	 * Slug for a term or post.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Id.
	 * @return string
	 */
	private static function slug_for( $kind, $id ) {
		if ( taxonomy_exists( $kind ) ) {
			$term = get_term( $id, $kind );
			return ( $term && ! is_wp_error( $term ) ) ? $term->slug : '';
		}

		$post = get_post( $id );

		return $post ? $post->post_name : '';
	}

	/**
	 * Resolve exported slugs back to local ids.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function resolve_slugs( $items ) {
		foreach ( $items as &$item ) {
			if ( isset( $item['source']['slug'] ) ) {
				if ( '' !== $item['source']['slug'] ) {
					$found = self::id_for( $item['source']['kind'], $item['source']['slug'] );

					if ( $found ) {
						$item['source']['id'] = $found;
					}
				}

				// The slug is a transport detail; it never belongs in stored data.
				unset( $item['source']['slug'] );
			}

			if ( isset( $item['megamenu']['auto']['source']['slug'] ) ) {
				$a = $item['megamenu']['auto']['source'];

				if ( '' !== $a['slug'] ) {
					$found = self::id_for( $a['kind'], $a['slug'] );

					if ( $found ) {
						$item['megamenu']['auto']['source']['id'] = $found;
					}
				}

				unset( $item['megamenu']['auto']['source']['slug'] );
			}

			if ( ! empty( $item['children'] ) ) {
				$item['children'] = self::resolve_slugs( $item['children'] );
			}
		}

		unset( $item );

		return $items;
	}

	/**
	 * Local id for an exported slug.
	 *
	 * @param string $kind Kind.
	 * @param string $slug Slug.
	 * @return int
	 */
	private static function id_for( $kind, $slug ) {
		if ( taxonomy_exists( $kind ) ) {
			$term = get_term_by( 'slug', $slug, $kind );
			return $term ? (int) $term->term_id : 0;
		}

		if ( post_type_exists( $kind ) ) {
			$post = get_page_by_path( $slug, OBJECT, $kind );
			return $post ? (int) $post->ID : 0;
		}

		return 0;
	}

	/**
	 * Import a previously exported menu as a new menu.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import( $req ) {
		$body = $req->get_json_params();

		// Files exported before the slug changed carry the old identifier.
		// Refusing them would make a customer's own backups unreadable for
		// no reason other than a rename.
		$accepted = array( 'seomedseb-auto-mega-menu', 'seomedseb-auto-mega-menu' );

		if ( empty( $body['format'] ) || ! in_array( $body['format'], $accepted, true ) ) {
			return new WP_Error( 'seomaume_bad_format', __( 'That file is not an Auto Mega Menu export.', 'seomedseb-auto-mega-menu' ), array( 'status' => 400 ) );
		}

		$title = ! empty( $body['title'] ) ? sanitize_text_field( $body['title'] ) : __( 'Imported menu', 'seomedseb-auto-mega-menu' );

		$id = wp_insert_post(
			array(
				'post_type'   => SEOMAUME_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$items = isset( $body['items'] ) ? self::resolve_slugs( (array) $body['items'] ) : array();

		SEOMAUME_Data::save(
			$id,
			array(
				'settings' => isset( $body['settings'] ) ? $body['settings'] : array(),
				'items'    => $items,
			)
		);

		// Report anything that could not be matched, rather than failing quietly.
		$missing = self::count_missing( SEOMAUME_Data::get( $id )['items'] );

		$fresh              = SEOMAUME_Data::get( $id );
		$fresh['missing']   = $missing;
		$fresh['shortcode'] = '[auto_mega_menu id="' . $id . '"]';

		return rest_ensure_response( $fresh );
	}

	/**
	 * Count items whose source no longer resolves on this site.
	 *
	 * @param array $items Items.
	 * @return int
	 */
	private static function count_missing( $items ) {
		$n = 0;

		foreach ( $items as $item ) {
			$kind = isset( $item['source']['kind'] ) ? $item['source']['kind'] : '';
			$sid  = isset( $item['source']['id'] ) ? (int) $item['source']['id'] : 0;

			if ( $sid && $kind && 'custom' !== $kind && ! SEOMAUME_Source::resolve( $kind, $sid ) ) {
				$n++;
			}

			if ( ! empty( $item['children'] ) ) {
				$n += self::count_missing( $item['children'] );
			}
		}

		return $n;
	}

	/**
	 * Theme menu locations and which menu takes each over.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_locations() {
		$out = array();

		foreach ( get_registered_nav_menus() as $slug => $label ) {
			$out[] = array( 'slug' => $slug, 'label' => $label );
		}

		return rest_ensure_response(
			array(
				'locations' => $out,
				'assigned'  => SEOMAUME_Locations::map(),
			)
		);
	}

	/**
	 * Save the location assignments.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function save_locations( $req ) {
		$body = $req->get_json_params();
		$map  = array();

		if ( ! empty( $body['assigned'] ) && is_array( $body['assigned'] ) ) {
			$valid = array_keys( get_registered_nav_menus() );

			foreach ( $body['assigned'] as $slug => $menu_id ) {
				$slug = sanitize_key( $slug );

				if ( in_array( $slug, $valid, true ) && (int) $menu_id ) {
					$map[ $slug ] = (int) $menu_id;
				}
			}
		}

		update_option( SEOMAUME_Locations::OPTION, $map );
		SEOMAUME_Cache::flush();
		SEOMAUME_Refresh::request( 'menu locations changed' );

		return rest_ensure_response( array( 'assigned' => $map ) );
	}

	/**
	 * Apply panel settings to every top-level item at once.
	 *
	 * Turning the mega panel on one item at a time is busywork; this is the
	 * "make them all behave the same" button.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply_all( $req ) {
		$id = (int) $req['id'];

		if ( get_post_type( $id ) !== SEOMAUME_Post_Type::POST_TYPE ) {
			return new WP_Error( 'seomaume_not_found', __( 'That menu does not exist.', 'seomedseb-auto-mega-menu' ), array( 'status' => 404 ) );
		}

		$body = $req->get_json_params();
		$data = SEOMAUME_Data::get( $id );

		$columns    = isset( $body['columns'] ) ? max( 1, min( 6, absint( $body['columns'] ) ) ) : 4;
		$child_limit = isset( $body['childLimit'] ) ? max( 1, min( 30, absint( $body['childLimit'] ) ) ) : 8;

		foreach ( $data['items'] as &$item ) {
			$item['megamenu']['enabled'] = ! empty( $body['enabled'] );
			$item['megamenu']['mode']    = 'auto';
			$item['megamenu']['width']   = ! empty( $body['width'] ) ? sanitize_key( $body['width'] ) : 'full';
			$item['megamenu']['layout']  = ! empty( $body['layout'] ) ? sanitize_key( $body['layout'] ) : 'grid';

			$existing = isset( $item['megamenu']['auto'] ) ? $item['megamenu']['auto'] : array();

			// Clear any forced source so a curated tree is used as-is.
			if ( ! empty( $body['useChildren'] ) || ! isset( $body['useChildren'] ) ) {
				$existing['source'] = array( 'kind' => '', 'id' => 0 );
			}

			$item['megamenu']['auto'] = array_merge(
				$existing,
				array(
					'columns'      => $columns,
					'childLimit'   => $child_limit,
					'linkImages'   => ! empty( $body['linkImages'] ),
					'showImages'   => ! empty( $body['showImages'] ),
					'showCount'    => ! empty( $body['showCount'] ),
					'headingLinks' => ! isset( $body['headingLinks'] ) || ! empty( $body['headingLinks'] ),
					'viewAll'      => ! isset( $body['viewAll'] ) || ! empty( $body['viewAll'] ),
					'depth'        => 2,
				)
			);
		}

		unset( $item );

		// Panel width is a global too, so the whole menu matches.
		$data['settings']['style']['panel']['width'] = ! empty( $body['width'] ) ? sanitize_key( $body['width'] ) : 'full';

		SEOMAUME_Data::save( $id, $data );

		$fresh = SEOMAUME_Data::get( $id );
		$post  = get_post( $id );

		$fresh['slug']      = $post ? $post->post_name : '';
		$fresh['shortcode'] = $fresh['slug']
			? '[auto_mega_menu name="' . $fresh['slug'] . '"]'
			: '[auto_mega_menu id="' . $id . '"]';

		return rest_ensure_response( $fresh );
	}

	/**
	 * Build an entire menu from a taxonomy in one call.
	 *
	 * Every top-level category becomes a menu item with an auto panel wired to
	 * it, so a shop with a sensible category tree gets a finished mega menu
	 * without a single link being typed.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function autobuild( $req ) {
		$body = $req->get_json_params();

		$kind    = ! empty( $body['kind'] ) ? sanitize_key( $body['kind'] ) : 'product_cat';
		$parent  = isset( $body['parent'] ) ? absint( $body['parent'] ) : 0;
		$columns = isset( $body['columns'] ) ? max( 1, min( 6, absint( $body['columns'] ) ) ) : 4;
		$images  = ! isset( $body['showImages'] ) || ! empty( $body['showImages'] );
		$limit   = isset( $body['limit'] ) ? max( 1, min( 30, absint( $body['limit'] ) ) ) : 12;

		if ( ! SEOMAUME_Source::is_taxonomy( $kind ) ) {
			return new WP_Error( 'seomaume_bad_kind', __( 'Unknown taxonomy.', 'seomedseb-auto-mega-menu' ), array( 'status' => 400 ) );
		}

		$tops = SEOMAUME_Source::children(
			array(
				'kind'      => $kind,
				'id'        => $parent,
				'depth'     => 1,
				'limit'     => $limit,
				'orderby'   => 'menu_order',
				'hideEmpty' => ! empty( $body['hideEmpty'] ),
			)
		);

		$items = array();

		foreach ( $tops as $term ) {
			$item = SEOMAUME_Data::default_item(
				array(
					'id'     => SEOMAUME_Data::uid( 'item' ),
					'label'  => '',
					'url'    => '',
					'source' => array( 'kind' => $kind, 'id' => $term['id'] ),
				)
			);

			// Every top-level item gets a panel. An empty one renders nothing,
			// which is far better than silently falling back to a dropdown.
			{
				$item['megamenu'] = array(
					'enabled' => true,
					'mode'    => 'auto',
					'width'   => 'inherit',
					'rows'    => array(),
					'auto'    => array(
						'source'       => array( 'kind' => $kind, 'id' => $term['id'] ),
						'columns'      => $columns,
						'depth'        => 2,
						'limit'        => 24,
						'childLimit'   => 8,
						'orderby'      => 'menu_order',
						'showImages'   => false,
						'linkImages'   => $images,
						'showCount'    => false,
						'headingLinks' => true,
						'viewAll'      => true,
						'overrides'    => array(),
						'extras'       => array(),
					),
				);
			}

			$items[] = $item;
		}

		return rest_ensure_response( SEOMAUME_Data::sanitize_items( $items ) );
	}

	/**
	 * Render unsaved data for the live preview pane.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function preview( $req ) {
		$id   = (int) $req['id'];
		$body = $req->get_json_params();

		$data = array(
			'id'       => $id,
			'settings' => SEOMAUME_Data::merge_settings( isset( $body['settings'] ) ? $body['settings'] : array() ),
			'items'    => SEOMAUME_Data::sanitize_items( isset( $body['items'] ) ? $body['items'] : array() ),
		);

		// Stash the unsaved state, then point the builder at a real front-end
		// render of it. Rebuilding the markup inside the admin page could never
		// match the live site, because most of the styling is inherited from
		// the theme.
		SEOMAUME_Preview::store_draft( $data );

		return rest_ensure_response(
			array(
				'url'  => SEOMAUME_Preview::url( $id ),
				'html' => SEOMAUME_Renderer::render( $data ),
				'css'  => SEOMAUME_Css::build( $data ),
			)
		);
	}
}
