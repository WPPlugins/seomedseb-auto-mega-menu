/**
 * MegaMenu Forge — builder app.
 *
 * Built on wp.element (React shipped by WordPress core) with no JSX and no
 * build step, so the plugin can be dropped onto any site as-is. If you later
 * want JSX, swap this file for an @wordpress/scripts build — the component
 * boundaries below map 1:1.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useCallback = wp.element.useCallback;
	var useRef = wp.element.useRef;
	var render = wp.element.createRoot ? null : wp.element.render;

	var C = wp.components;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;

	apiFetch.use( apiFetch.createNonceMiddleware( window.SEOMAUMEAdmin.nonce ) );

	/* ------------------------------------------------------------ helpers */

	function uid( p ) {
		return ( p || 'x' ) + '_' + Math.random().toString( 36 ).slice( 2, 10 );
	}

	function clone( v ) {
		return JSON.parse( JSON.stringify( v ) );
	}

	/** Walk the tree and run fn on the item with the given id. */
	function mutate( items, id, fn ) {
		return items.map( function ( item ) {
			if ( item.id === id ) {
				return fn( clone( item ) );
			}
			if ( item.children && item.children.length ) {
				return Object.assign( {}, item, { children: mutate( item.children, id, fn ) } );
			}
			return item;
		} );
	}

	function removeItem( items, id ) {
		return items
			.filter( function ( i ) {
				return i.id !== id;
			} )
			.map( function ( i ) {
				return i.children && i.children.length
					? Object.assign( {}, i, { children: removeItem( i.children, id ) } )
					: i;
			} );
	}

	/** How many items sit underneath this one, at any depth. */
	function countDescendants( item ) {
		var n = 0;

		( item.children || [] ).forEach( function ( child ) {
			n += 1 + countDescendants( child );
		} );

		return n;
	}

	function findItem( items, id ) {
		for ( var i = 0; i < items.length; i++ ) {
			if ( items[ i ].id === id ) {
				return items[ i ];
			}
			if ( items[ i ].children ) {
				var hit = findItem( items[ i ].children, id );
				if ( hit ) {
					return hit;
				}
			}
		}
		return null;
	}

	/**
	 * Flatten for the drag list, skipping the contents of collapsed branches.
	 *
	 * A shop with 200+ categories produced a list thousands of pixels long,
	 * which made everything else on the screen unreachable.
	 */
	function flatten( items, depth, parentId, out, collapsed ) {
		out = out || [];
		depth = depth || 1;
		collapsed = collapsed || {};

		items.forEach( function ( item, index ) {
			var kids = item.children && item.children.length ? item.children.length : 0;

			out.push( {
				item: item,
				depth: depth,
				parentId: parentId || null,
				index: index,
				childCount: kids,
			} );

			if ( kids && ! collapsed[ item.id ] ) {
				flatten( item.children, depth + 1, item.id, out, collapsed );
			}
		} );

		return out;
	}

	/** Every id that has children — used to collapse or expand everything. */
	function branchIds( items, out ) {
		out = out || {};
		items.forEach( function ( item ) {
			if ( item.children && item.children.length ) {
				out[ item.id ] = true;
				branchIds( item.children, out );
			}
		} );
		return out;
	}

	function newItem( over ) {
		return Object.assign(
			{
				id: uid( 'item' ),
				label: __( 'New item', 'seomedseb-auto-mega-menu' ),
				source: { kind: 'custom', id: 0 },
				url: '',
				description: '',
				image: 0,
				icon: '',
				badge: '',
				target: '',
				cssClass: '',
				megamenu: { enabled: false, width: 'inherit', rows: [] },
				children: [],
			},
			over || {}
		);
	}

	var SourcePicker = window.MMFPicker.SourcePicker;
	var IconPicker = window.MMFPicker.IconPicker;
	var OverrideFields = window.MMFPicker.OverrideFields;

	/* ------------------------------------------------------- image control */

	function ImagePicker( props ) {
		// Show the picture that was chosen. The field kept only an id and
		// offered two buttons, so a shop picking one for each of thirty-odd
		// groups could not see which picture any group had — or whether it had
		// one at all.
		var thumbState = useState( '' );
		var thumb = thumbState[ 0 ];
		var setThumb = thumbState[ 1 ];

		useEffect( function () {
			if ( ! props.value || ! window.wp || ! wp.media ) {
				setThumb( '' );
				return;
			}

			var att = wp.media.attachment( props.value );
			var show = function () {
				var data = att.toJSON();
				setThumb( ( data.sizes && data.sizes.thumbnail ? data.sizes.thumbnail.url : data.url ) || '' );
			};

			if ( att.get( 'url' ) ) {
				show();
				return;
			}

			// The picture may have been deleted from the library since.
			att.fetch().then( show, function () {
				setThumb( '' );
			} );
		}, [ props.value ] );

		return el(
			C.BaseControl,
			{ label: props.label, __nextHasNoMarginBottom: true },
			el(
				'div',
				{ className: 'mmf-image-picker' },
				props.value
					? el( 'img', {
						className: 'mmf-image-picker__thumb',
						src: thumb,
						alt: '',
						style: thumb ? null : { visibility: 'hidden' },
					} )
					: null,
				el(
					C.Button,
					{
						variant: 'secondary',
						onClick: function () {
							var frame = wp.media( {
								title: props.label,
								multiple: false,
								library: { type: 'image' },
							} );
							frame.on( 'select', function () {
								var att = frame.state().get( 'selection' ).first().toJSON();
								props.onChange( att.id );
							} );
							frame.open();
						},
					},
					props.value ? __( 'Change image', 'seomedseb-auto-mega-menu' ) : __( 'Choose an image', 'seomedseb-auto-mega-menu' )
				),
				props.value
					? el(
							C.Button,
							{
								variant: 'tertiary',
								isDestructive: true,
								onClick: function () {
									props.onChange( 0 );
								},
							},
							__( 'Remove', 'seomedseb-auto-mega-menu' )
					  )
					: null
			)
		);
	}

	/* ----------------------------------------------------- mega panel editor */

	var BLOCK_TYPES = [
		{ value: 'heading', label: __( 'Heading', 'seomedseb-auto-mega-menu' ) },
		{ value: 'list', label: __( 'Auto list (categories)', 'seomedseb-auto-mega-menu' ) },
		{ value: 'links', label: __( 'Manual links', 'seomedseb-auto-mega-menu' ) },
		{ value: 'image', label: __( 'Image', 'seomedseb-auto-mega-menu' ) },
		{ value: 'button', label: __( 'Button', 'seomedseb-auto-mega-menu' ) },
		{ value: 'text', label: __( 'Text', 'seomedseb-auto-mega-menu' ) },
		{ value: 'shortcode', label: __( 'Shortcode', 'seomedseb-auto-mega-menu' ) },
		{ value: 'logo', label: __( 'Logo', 'seomedseb-auto-mega-menu' ) },
		{ value: 'promo', label: __( 'Promo card', 'seomedseb-auto-mega-menu' ) },
		{ value: 'products', label: __( 'Product grid', 'seomedseb-auto-mega-menu' ) },
		{ value: 'search', label: __( 'Search field', 'seomedseb-auto-mega-menu' ) },
		{ value: 'widget', label: __( 'Widget area', 'seomedseb-auto-mega-menu' ) },
		{ value: 'section', label: __( 'Heading (not clickable)', 'seomedseb-auto-mega-menu' ) },
		{ value: 'divider', label: __( 'Divider', 'seomedseb-auto-mega-menu' ) },
		{ value: 'spacer', label: __( 'Spacer', 'seomedseb-auto-mega-menu' ) },
		// Present in the data and in the renderer since the beginning, but
		// never offered here — so a block type the plugin fully supports could
		// not be added by anyone.
		{ value: 'html', label: __( 'Custom HTML', 'seomedseb-auto-mega-menu' ) },
	];

	function BlockEditor( props ) {
		var b = props.block;
		var set = function ( patch ) {
			props.onChange( Object.assign( {}, b, patch ) );
		};

		var body = null;

		if ( 'heading' === b.type ) {
			body = el(
				Fragment,
				null,
				el( C.TextControl, {
					label: __( 'Text', 'seomedseb-auto-mega-menu' ),
					value: b.text || '',
					onChange: function ( v ) {
						set( { text: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				// A heading can hold an icon too, and could all along — the
				// field was stored and rendered, just never offered.
				el( IconPicker, {
					label: __( 'Icon', 'seomedseb-auto-mega-menu' ),
					help: __( 'Shown before the heading. Empty means no icon.', 'seomedseb-auto-mega-menu' ),
					value: b.icon,
					onChange: function ( v ) {
						set( { icon: v } );
					},
				} ),
				el( C.TextControl, {
					label: __( 'Link (optional)', 'seomedseb-auto-mega-menu' ),
					value: b.url || '',
					onChange: function ( v ) {
						set( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),

				// One picture for the whole group — or a picture on every
				// link below it, as before. The menu sets the house style and a
				// group can say otherwise.
				el( C.SelectControl, {
					label: __( 'Heading image', 'seomedseb-auto-mega-menu' ),
					help: __( 'Automatically asks the category this heading links to, and falls back to the first category in the group when the heading links nowhere. A group with no categories at all gets no image.', 'seomedseb-auto-mega-menu' ),
					value: b.imageSource || 'default',
					options: [
						{ value: 'default', label: __( 'Follow the menu — set under Images', 'seomedseb-auto-mega-menu' ) },
						{ value: 'auto', label: __( 'Automatically from the group\'s categories', 'seomedseb-auto-mega-menu' ) },
						{ value: 'media', label: __( 'Your own image', 'seomedseb-auto-mega-menu' ) },
						{ value: 'none', label: __( 'No image', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( { imageSource: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				'media' === b.imageSource
					? el( ImagePicker, {
						label: __( 'Image', 'seomedseb-auto-mega-menu' ),
						value: b.image || 0,
						onChange: function ( v ) {
							set( { image: v } );
						},
					} )
					: null,
				'none' !== ( b.imageSource || 'default' )
					? el( C.SelectControl, {
						label: __( 'Heading image position', 'seomedseb-auto-mega-menu' ),
						help: __( 'Beside matches the category thumbnails and keeps the panel compact. Above spans the column like a card; its shape is under Design → Headings in the panel.', 'seomedseb-auto-mega-menu' ),
						value: b.imagePlace || 'beside',
						options: [
							{ value: 'beside', label: __( 'Beside the text', 'seomedseb-auto-mega-menu' ) },
							{ value: 'above', label: __( 'Above the text', 'seomedseb-auto-mega-menu' ) },
						],
						onChange: function ( v ) {
							set( { imagePlace: v } );
						},
						__nextHasNoMarginBottom: true,
					} )
					: null,
				el( C.SelectControl, {
					label: __( 'Images on this group\'s categories', 'seomedseb-auto-mega-menu' ),
					help: __( 'A group that shows one image on its heading usually reads better with plain text below it.', 'seomedseb-auto-mega-menu' ),
					value: b.linkImages || 'default',
					options: [
						{ value: 'default', label: __( 'Follow the menu — set under Images', 'seomedseb-auto-mega-menu' ) },
						{ value: 'show', label: __( 'Show them', 'seomedseb-auto-mega-menu' ) },
						{ value: 'hide', label: __( 'Hide them', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( { linkImages: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'list' === b.type ) {
			body = el(
				Fragment,
				null,
				el( SourcePicker, {
					label: __( 'Take subcategories from', 'seomedseb-auto-mega-menu' ),
					value: b.source,
					onChange: function ( source, resolved ) {
						set( {
							source: Object.assign( {}, b.source, {
								kind: source.kind,
								id: source.id,
							} ),
						} );
						if ( resolved && props.onResolve ) {
							props.onResolve( resolved );
						}
					},
				} ),
				el( C.RangeControl, {
					label: __( 'Levels', 'seomedseb-auto-mega-menu' ),
					min: 1,
					max: 2,
					value: ( b.source && b.source.depth ) || 1,
					onChange: function ( v ) {
						set( { source: Object.assign( {}, b.source, { depth: v } ) } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.RangeControl, {
					label: __( 'Maximum', 'seomedseb-auto-mega-menu' ),
					min: 1,
					max: 50,
					value: ( b.source && b.source.limit ) || 12,
					onChange: function ( v ) {
						set( { source: Object.assign( {}, b.source, { limit: v } ) } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( IconPicker, {
					label: __( 'Icon before every link', 'seomedseb-auto-mega-menu' ),
					help: __( 'The same icon on every item in the list.', 'seomedseb-auto-mega-menu' ),
					value: b.icon,
					onChange: function ( v ) {
						set( { icon: v } );
					},
				} ),

				el( C.ToggleControl, {
					label: __( 'Show images', 'seomedseb-auto-mega-menu' ),
					checked: !! b.showImages,
					onChange: function ( v ) {
						set( { showImages: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Show product count', 'seomedseb-auto-mega-menu' ),
					checked: !! b.showCount,
					onChange: function ( v ) {
						set( { showCount: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Show description', 'seomedseb-auto-mega-menu' ),
					checked: !! b.showDesc,
					onChange: function ( v ) {
						set( { showDesc: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el(
					'p',
					{ className: 'mmf-hint' },
					__(
						'Titles and links come from WooCommerce. Rename individual items under \"Override names\".',
						'seomedseb-auto-mega-menu'
					)
				)
			);
		} else if ( 'links' === b.type ) {
			body = el(
				Fragment,
				null,
				( b.items || [] ).map( function ( li, i ) {
					// Closed by default, and titled with the link itself.
					//
					// A panel of seven categories is sixty-nine of these, and
					// every one used to stand open: the editing pane measured
					// fourteen thousand pixels — twenty-five screens of
					// scrolling to reach the last group of one menu item.
					// Nobody edits sixty-nine links at once; they edit one.
					var summary = ( li.label || '' ).trim() ||
						( li.source && li.source.id ? __( 'Category', 'seomedseb-auto-mega-menu' ) : __( 'Link', 'seomedseb-auto-mega-menu' ) );

					if ( li.badge && li.badge.text ) {
						summary += '  •  ' + li.badge.text;
					}

					// The drag sits on a wrapper: Card, like PanelBody, keeps the
					// props it knows and drops the rest.
					return el(
						'div',
						Object.assign( { key: li.id, className: 'mmf-link-wrap' }, linkDragProps( b, i, set ) ),
						el(
						C.Card,
						{ size: 'small', className: 'mmf-subcard' },
						el(
							C.PanelBody,
							{ title: summary + '  ⠿', initialOpen: false, className: 'mmf-subcard__body' },
							el( SourcePicker, {
								label: __( 'Points at', 'seomedseb-auto-mega-menu' ),
								value: li.source,
								customLabel: li.label,
								onChange: function ( source, resolved ) {
									var items = clone( b.items );
									items[ i ].source = source;
									if ( 'custom' === source.kind && resolved ) {
										items[ i ].label = resolved.label;
										items[ i ].url = resolved.url;
									} else {
										items[ i ].label = '';
										items[ i ].url = '';
									}
									set( { items: items } );
								},
							} ),
							el( C.TextControl, {
								label: __( 'Title (override)', 'seomedseb-auto-mega-menu' ),
								value: li.label || '',
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].label = v;
									set( { items: items } );
								},
								__nextHasNoMarginBottom: true,
							} ),
							el( C.TextControl, {
								label: __( 'URL', 'seomedseb-auto-mega-menu' ),
								value: li.url || '',
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].url = v;
									set( { items: items } );
								},
								__nextHasNoMarginBottom: true,
							} ),

							// The same badge editor the top-level items use: colour
							// pickers rather than a box to type a hex code into, and
							// one place to change if badges ever gain a field.
							// The data has carried an icon per link since the start,
							// and nothing ever offered one — so the library of
							// forty-four was reachable on a menu item but not on
							// the links inside a panel, which is where a shop
							// actually wants a truck beside "Versand".
							el( C.TextControl, {
								label: __( 'Description', 'seomedseb-auto-mega-menu' ),
								help: __( 'A line under the link. Empty shows none.', 'seomedseb-auto-mega-menu' ),
								value: li.desc || '',
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].desc = v;
									set( { items: items } );
								},
								__nextHasNoMarginBottom: true,
							} ),

							el( C.SelectControl, {
								label: __( 'Image', 'seomedseb-auto-mega-menu' ),
								help: __( 'Automatically uses the category\'s own image.', 'seomedseb-auto-mega-menu' ),
								value: li.imageMode || 'auto',
								options: [
									{ value: 'auto', label: __( 'Automatic from the category', 'seomedseb-auto-mega-menu' ) },
									{ value: 'none', label: __( 'No image', 'seomedseb-auto-mega-menu' ) },
								],
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].imageMode = v;
									set( { items: items } );
								},
								__nextHasNoMarginBottom: true,
							} ),

							el( IconPicker, {
								label: __( 'Icon', 'seomedseb-auto-mega-menu' ),
								help: __( 'Shown before the link. Empty means no icon.', 'seomedseb-auto-mega-menu' ),
								value: li.icon,
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].icon = v;
									set( { items: items } );
								},
							} ),

							el( BadgeEditor, {
								value: li.badge || {},
								onChange: function ( v ) {
									var items = clone( b.items );
									items[ i ].badge = v;
									set( { items: items } );
								},
							} ),

							el(
								C.Button,
								{
									isDestructive: true,
									variant: 'tertiary',
									onClick: function () {
										set( {
											items: b.items.filter( function ( x ) {
												return x.id !== li.id;
											} ),
										} );
									},
								},
								__( 'Remove link', 'seomedseb-auto-mega-menu' )
							),

							// The same move without a mouse, for a keyboard or a
							// trackpad that makes dragging awkward.
							el(
								'div',
								{ className: 'mmf-link-move' },
								el( C.Button, {
									icon: 'arrow-up-alt2',
									label: __( 'Move up', 'seomedseb-auto-mega-menu' ),
									disabled: 0 === i,
									onClick: function () {
										set( { items: moveItem( b.items, i, i - 1 ) } );
									},
								} ),
								el( C.Button, {
									icon: 'arrow-down-alt2',
									label: __( 'Move down', 'seomedseb-auto-mega-menu' ),
									disabled: i === b.items.length - 1,
									onClick: function () {
										set( { items: moveItem( b.items, i, i + 1 ) } );
									},
								} )
							)
						)
						)
					);
				} ),
				el(
					C.Button,
					{
						variant: 'secondary',
						onClick: function () {
							set( {
								items: ( b.items || [] ).concat( [
									{ id: uid( 'li' ), label: '', url: '', source: { kind: 'custom', id: 0 } },
								] ),
							} );
						},
					},
					__( '+ Add link', 'seomedseb-auto-mega-menu' )
				)
			);
		} else if ( 'image' === b.type ) {
			body = el(
				Fragment,
				null,
				el( ImagePicker, {
					label: __( 'Image', 'seomedseb-auto-mega-menu' ),
					value: b.image,
					onChange: function ( v ) {
						set( { image: v } );
					},
				} ),
				el( C.TextControl, {
					label: __( 'Link', 'seomedseb-auto-mega-menu' ),
					value: b.url || '',
					onChange: function ( v ) {
						set( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'Caption', 'seomedseb-auto-mega-menu' ),
					value: b.caption || '',
					onChange: function ( v ) {
						set( { caption: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'button' === b.type ) {
			body = el(
				Fragment,
				null,
				el( C.TextControl, {
					label: __( 'Text', 'seomedseb-auto-mega-menu' ),
					value: b.text || '',
					onChange: function ( v ) {
						set( { text: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'URL', 'seomedseb-auto-mega-menu' ),
					value: b.url || '',
					onChange: function ( v ) {
						set( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'logo' === b.type ) {
			body = el(
				Fragment,
				null,
				el( ImagePicker, {
					label: __( 'Logo', 'seomedseb-auto-mega-menu' ),
					value: b.image,
					onChange: function ( v ) {
						set( { image: v } );
					},
				} ),
				el( C.TextControl, {
					label: __( 'Link', 'seomedseb-auto-mega-menu' ),
					value: b.url || '',
					onChange: function ( v ) {
						set( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Inline the SVG so it can be coloured', 'seomedseb-auto-mega-menu' ),
					checked: false !== b.inlineSvg,
					onChange: function ( v ) {
						set( { inlineSvg: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'promo' === b.type ) {
			body = el(
				Fragment,
				null,
				el( ImagePicker, {
					label: __( 'Image', 'seomedseb-auto-mega-menu' ),
					value: b.image,
					onChange: function ( v ) {
						set( { image: v } );
					},
				} ),
				el( C.TextControl, {
					label: __( 'Small line above', 'seomedseb-auto-mega-menu' ),
					value: b.eyebrow || '',
					onChange: function ( v ) {
						set( { eyebrow: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'Title', 'seomedseb-auto-mega-menu' ),
					value: b.title || '',
					onChange: function ( v ) {
						set( { title: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'Body text', 'seomedseb-auto-mega-menu' ),
					value: b.text || '',
					onChange: function ( v ) {
						set( { text: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'Button text', 'seomedseb-auto-mega-menu' ),
					value: b.cta || '',
					onChange: function ( v ) {
						set( { cta: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'Link', 'seomedseb-auto-mega-menu' ),
					value: b.url || '',
					onChange: function ( v ) {
						set( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'products' === b.type ) {
			body = el(
				Fragment,
				null,
				el( SourcePicker, {
					label: __( 'Products from', 'seomedseb-auto-mega-menu' ),
					value: b.source || { kind: 'product_cat', id: 0 },
					onChange: function ( source ) {
						set( { source: source } );
					},
				} ),
				el( C.RangeControl, {
					label: __( 'Count', 'seomedseb-auto-mega-menu' ),
					min: 1,
					max: 12,
					value: b.limit || 4,
					onChange: function ( v ) {
						set( { limit: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.RangeControl, {
					label: __( 'Columns', 'seomedseb-auto-mega-menu' ),
					min: 1,
					max: 6,
					value: b.columns || 4,
					onChange: function ( v ) {
						set( { columns: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'On sale only', 'seomedseb-auto-mega-menu' ),
					checked: !! b.onSale,
					onChange: function ( v ) {
						set( { onSale: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Show price', 'seomedseb-auto-mega-menu' ),
					checked: false !== b.showPrice,
					onChange: function ( v ) {
						set( { showPrice: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'search' === b.type ) {
			body = el(
				Fragment,
				null,
				el( C.TextControl, {
					label: __( 'Placeholder text', 'seomedseb-auto-mega-menu' ),
					value: b.placeholder || '',
					onChange: function ( v ) {
						set( { placeholder: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Search products only', 'seomedseb-auto-mega-menu' ),
					checked: !! b.productsOnly,
					onChange: function ( v ) {
						set( { productsOnly: v } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		} else if ( 'widget' === b.type ) {
			body = el( C.SelectControl, {
				label: __( 'Widget area', 'seomedseb-auto-mega-menu' ),
				value: b.sidebar || '',
				options: window.SEOMAUMEAdmin.sidebars || [],
				onChange: function ( v ) {
					set( { sidebar: v } );
				},
				__nextHasNoMarginBottom: true,
			} );
		} else if ( 'section' === b.type ) {
			body = el( C.TextControl, {
				label: __( 'Heading', 'seomedseb-auto-mega-menu' ),
				help: __( 'Not a link — it only divides.', 'seomedseb-auto-mega-menu' ),
				value: b.text || '',
				onChange: function ( v ) {
					set( { text: v } );
				},
				__nextHasNoMarginBottom: true,
			} );
		} else if ( 'spacer' === b.type ) {
			body = el( C.RangeControl, {
				label: __( 'Height (px)', 'seomedseb-auto-mega-menu' ),
				min: 4,
				max: 120,
				value: b.height || 16,
				onChange: function ( v ) {
					set( { height: v } );
				},
				__nextHasNoMarginBottom: true,
			} );
		} else if ( 'divider' === b.type ) {
			body = el(
				'p',
				{ className: 'mmf-hint' },
				__( 'Styled under Design → Dividers and spacing.', 'seomedseb-auto-mega-menu' )
			);
		} else if ( 'html' === b.type ) {
			// Its own field, and its own branch. The catch-all below writes to
			// "text", which the html block never reads — so the block would
			// have accepted what was typed and rendered nothing.
			body = el( C.TextareaControl, {
				label: __( 'HTML', 'seomedseb-auto-mega-menu' ),
				help: __( 'Saved through WordPress\'s own filter, so scripts and unsafe tags are removed.', 'seomedseb-auto-mega-menu' ),
				value: b.html || '',
				rows: 6,
				onChange: function ( v ) {
					set( { html: v } );
				},
				__nextHasNoMarginBottom: true,
			} );
		} else {
			body = el( C.TextareaControl, {
				label: __( 'Content', 'seomedseb-auto-mega-menu' ),
				value: b.text || b.shortcode || '',
				onChange: function ( v ) {
					set( 'shortcode' === b.type ? { shortcode: v } : { text: v } );
				},
				__nextHasNoMarginBottom: true,
			} );
		}

		return el(
			C.Card,
			{ size: 'small', className: 'mmf-block' },
			el(
				C.CardHeader,
				null,
				el( 'strong', null, ( BLOCK_TYPES.find( function ( t ) {
					return t.value === b.type;
				} ) || {} ).label || b.type ),
				el(
					C.Button,
					{ isDestructive: true, variant: 'tertiary', onClick: props.onRemove },
					'✕'
				)
			),
			el( C.CardBody, null, body )
		);
	}

	/**
	 * Rows of columns of blocks. Used by a hand-built panel and by each extra
	 * section under an automatic one.
	 */
	/**
	 * Column width only means something in some layouts.
	 *
	 * Measured, not assumed: in "columns" and "flyout" the stylesheet gives
	 * every column its own sizing and the span is never read, so the slider
	 * moves and nothing happens. A control that cannot do anything is worse
	 * than no control — the person is left wondering what they did wrong.
	 */
	function spanApplies( layout ) {
		return [ 'grid', 'tabs', 'rows' ].indexOf( layout || 'grid' ) > -1;
	}

	/**
	 * Where a group sits, if the shop wants to say.
	 *
	 * Two plain selects rather than drag and drop: a person who wants
	 * "Kopfbedeckung in column two, at the top" can say exactly that and read
	 * it back later. Both default to automatic, and automatic groups fill in
	 * around the pinned ones, so nobody has to place all seven to place one.
	 */
	/**
	 * Move a group to a place, and renumber what it landed among.
	 *
	 * Choosing a place that is taken must not be refused: the intention "this
	 * one goes first" is one action, and making the person empty the slot
	 * first turns it into two. Nor should the two swap — when the moved group
	 * had no place to begin with there is nothing to swap back, so the
	 * occupant would be quietly made automatic, a change to a group the person
	 * never touched.
	 *
	 * So the occupant moves down and the column is renumbered. What changes is
	 * other groups' numbers, which is the plain consequence of putting
	 * something in front of them. Afterwards the numbers read 1, 2, 3 with no
	 * gaps and no duplicates — so the number on screen means what it says.
	 *
	 * @param {Array}  columns The row's columns.
	 * @param {number} index   The group being moved.
	 * @param {Object} place   Requested { col, pos }.
	 * @return {Array} Columns with places rewritten.
	 */
	function applyPlacement( columns, index, place ) {
		var next = clone( columns );
		var was = ( next[ index ].place && next[ index ].place.col ) || 0;
		var wants = place.col || 0;

		next[ index ].place = { col: wants, pos: wants ? ( place.pos || 0 ) : 0 };

		var renumber = function ( colNumber ) {
			if ( ! colNumber ) {
				return;
			}

			// Everyone pinned to this column, in the order they should end up.
			var members = [];

			next.forEach( function ( c, i ) {
				if ( c.place && c.place.col === colNumber ) {
					members.push( { i: i, pos: c.place.pos || 0 } );
				}
			} );

			members.sort( function ( a, b ) {
				// The group being moved wins its requested slot; anything
				// already sitting there is pushed down by the half-step.
				var ap = a.pos || 999;
				var bp = b.pos || 999;

				if ( ap === bp ) {
					if ( a.i === index ) { return -1; }
					if ( b.i === index ) { return 1; }
					return a.i - b.i;
				}

				return ap - bp;
			} );

			members.forEach( function ( m, n ) {
				next[ m.i ].place = { col: colNumber, pos: n + 1 };
			} );
		};

		renumber( wants );

		if ( was && was !== wants ) {
			renumber( was );
		}

		return next;
	}

	/**
	 * What to call a group when it is closed.
	 *
	 * Its heading, if it has one — that is what the shop calls it, and what
	 * they will look for. Failing that, whatever the group holds.
	 */
	function groupTitle( col ) {
		var blocks = col.blocks || [];
		var heading = null;
		var links = 0;

		blocks.forEach( function ( b ) {
			if ( 'heading' === b.type && ! heading ) {
				heading = ( b.text || '' ).trim();
			}
			if ( 'links' === b.type ) {
				links += ( b.items || [] ).length;
			}
		} );

		var name = heading || ( blocks.length
			? __( 'Group', 'seomedseb-auto-mega-menu' )
			: __( 'Empty group', 'seomedseb-auto-mega-menu' ) );

		return links ? name + '  (' + links + ')' : name;
	}

	/**
	 * Move a group by dragging it onto another.
	 *
	 * Groups flow into columns automatically and must not be broken across
	 * one, so a tall group pushes everything after it down: measured on a live
	 * shop, four columns came out 562, 562, 728 and 938 pixels tall, and the
	 * panel had to be tall enough for the worst of them. Reordering is how
	 * that is evened out — and until now the only way was two dropdowns,
	 * "column" and "position", which ask the shop to work out in numbers what
	 * they can see with their eyes.
	 *
	 * Order here is source order: what the browser flows. Pinning a group to a
	 * fixed column is still the placement control beside it, for the cases
	 * where the answer must not move.
	 */
	/**
	 * Only a title bar starts a drag.
	 *
	 * A draggable element swallows the mouse: with the whole card draggable,
	 * pressing in a text field and moving to select a word picks the card up
	 * instead. So the element becomes draggable for one press, and only when
	 * that press lands on its own title bar — not on a field, and not on the
	 * title bar of something nested inside it.
	 */
	function armOnTitle( e, ownWrapClass ) {
		var toggle = e.target.closest ? e.target.closest( '.components-panel__body-toggle' ) : null;
		var mine = toggle && toggle.closest( '.' + ownWrapClass ) === e.currentTarget;

		e.currentTarget.draggable = !! mine;
	}

	/**
	 * Move a link within its group by dragging it onto another.
	 *
	 * Links could be added and removed but not moved: putting "Skaljakker"
	 * above "Softshell jakker" meant deleting one and adding it again at the
	 * bottom. The order here is the order in the panel and in the drawer.
	 */
	var draggingLink = null;

	function moveItem( list, from, to ) {
		var next = list.slice();
		var it = next.splice( from, 1 )[ 0 ];

		next.splice( to, 0, it );
		return next;
	}

	function linkDragProps( b, i, set ) {
		return {
			draggable: false,
			onMouseDown: function ( e ) {
				armOnTitle( e, 'mmf-link-wrap' );
			},
			onDragStart: function ( e ) {
				// The group around it is draggable too; this drag is the
				// link's, not the group's.
				e.stopPropagation();
				draggingLink = { block: b.id, from: i };
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/mmf-link', String( i ) );
			},
			onDragEnd: function ( e ) {
				draggingLink = null;
				e.currentTarget.draggable = false;
			},
			onDragOver: function ( e ) {
				// Only a link from this same group lands here.
				if ( ! draggingLink || draggingLink.block !== b.id ) {
					return;
				}

				e.preventDefault();
				e.stopPropagation();
				e.dataTransfer.dropEffect = 'move';
				e.currentTarget.classList.add( 'mmf-link--drop' );
			},
			onDragLeave: function ( e ) {
				e.currentTarget.classList.remove( 'mmf-link--drop' );
			},
			onDrop: function ( e ) {
				e.currentTarget.classList.remove( 'mmf-link--drop' );

				if ( ! draggingLink || draggingLink.block !== b.id ) {
					return;
				}

				e.preventDefault();
				e.stopPropagation();

				var from = draggingLink.from;

				draggingLink = null;

				if ( from !== i ) {
					set( { items: moveItem( b.items, from, i ) } );
				}
			},
		};
	}

	/**
	 * The order the groups appear in on a phone.
	 *
	 * On a wide screen the groups flow into columns, and their order decides
	 * which lands where — so the order is a layout decision. In the drawer the
	 * same order is a list, and there it is a priority decision. One list
	 * cannot be both: the group a shop wants first in a panel is rarely the
	 * one it wants first under a thumb.
	 *
	 * So this is a second order, used only when the menu is a drawer. Empty
	 * means the two agree, which is the right default and costs nothing.
	 */
	function MobileOrder( props ) {
		var cols = props.columns || [];
		var order = ( props.order && props.order.length ) ? props.order : cols.map( function ( c ) {
			return c.id;
		} );

		var byId = {};

		cols.forEach( function ( c ) {
			byId[ c.id ] = c;
		} );

		var move = function ( from, to ) {
			if ( to < 0 || to >= order.length ) {
				return;
			}

			var next = order.slice();
			var it = next.splice( from, 1 )[ 0 ];

			next.splice( to, 0, it );
			props.onChange( next );
		};

		return el(
			C.PanelBody,
			{ title: __( 'Order on phones and tablets', 'seomedseb-auto-mega-menu' ), initialOpen: false },
			el( 'p', { className: 'mmf-hint' },
				__( 'The drawer lists the groups from the top. Leave this alone and it follows the order the panel uses.', 'seomedseb-auto-mega-menu' ) ),

			order.map( function ( id, i ) {
				var col = byId[ id ];

				if ( ! col ) {
					return null;
				}

				return el(
					'div',
					{ key: id, className: 'mmf-order-row' },
					el( 'span', { className: 'mmf-order-row__name' }, groupTitle( col ) ),
					el( C.Button, {
						icon: 'arrow-up-alt2',
						label: __( 'Move up', 'seomedseb-auto-mega-menu' ),
						disabled: 0 === i,
						onClick: function () {
							move( i, i - 1 );
						},
					} ),
					el( C.Button, {
						icon: 'arrow-down-alt2',
						label: __( 'Move down', 'seomedseb-auto-mega-menu' ),
						disabled: i === order.length - 1,
						onClick: function () {
							move( i, i + 1 );
						},
					} )
				);
			} ),

			props.order && props.order.length
				? el( C.Button, {
					variant: 'link',
					isDestructive: true,
					onClick: function () {
						props.onChange( [] );
					},
				}, __( 'Follow the panel order again', 'seomedseb-auto-mega-menu' ) )
				: null
		);
	}

	function groupDragProps( rows, ri, ci, setRows ) {
		return {
			draggable: false,
			onMouseDown: function ( e ) {
				armOnTitle( e, 'mmf-col-wrap' );
			},
			onDragEnd: function ( e ) {
				e.currentTarget.draggable = false;
			},
			onDragStart: function ( e ) {
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/mmf-group', String( ci ) );
			},
			onDragOver: function ( e ) {
				if ( -1 === Array.prototype.indexOf.call( e.dataTransfer.types, 'text/mmf-group' ) ) {
					return;
				}

				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				e.currentTarget.classList.add( 'mmf-col--drop' );
			},
			onDragLeave: function ( e ) {
				e.currentTarget.classList.remove( 'mmf-col--drop' );
			},
			onDrop: function ( e ) {
				e.preventDefault();
				e.currentTarget.classList.remove( 'mmf-col--drop' );

				var from = parseInt( e.dataTransfer.getData( 'text/mmf-group' ), 10 );

				if ( isNaN( from ) || from === ci ) {
					return;
				}

				var next = clone( rows );
				var cols = next[ ri ].columns;
				var moved = cols.splice( from, 1 )[ 0 ];

				cols.splice( ci, 0, moved );

				// A pinned group dragged somewhere else is no longer pinned:
				// the two would contradict each other, and the drag is the
				// more recent instruction.
				if ( moved.place && ( moved.place.col || moved.place.pos ) ) {
					moved.place = { col: 0, pos: 0 };
				}

				setRows( next );
			},
		};
	}

	function placementControls( col, onChange ) {
		var place = col.place || { col: 0, pos: 0 };

		var choices = function ( label, count ) {
			var out = [ { value: 0, label: __( 'Automatic', 'seomedseb-auto-mega-menu' ) } ];
			for ( var n = 1; n <= count; n++ ) {
				out.push( { value: n, label: label + ' ' + n } );
			}
			return out;
		};

		return el(
			'div',
			{ className: 'mmf-place' },
			el( C.SelectControl, {
				label: __( 'Column', 'seomedseb-auto-mega-menu' ),
				value: place.col || 0,
				options: choices( __( 'Column', 'seomedseb-auto-mega-menu' ), 6 ),
				onChange: function ( v ) {
					onChange( { col: parseInt( v, 10 ) || 0, pos: place.pos || 0 } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el( C.SelectControl, {
				label: __( 'Position in the column', 'seomedseb-auto-mega-menu' ),
				value: place.pos || 0,
				options: choices( __( 'No.', 'seomedseb-auto-mega-menu' ), 8 ),
				disabled: ! place.col,
				onChange: function ( v ) {
					onChange( { col: place.col || 0, pos: parseInt( v, 10 ) || 0 } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el(
				'p',
				{ className: 'mmf-place__note' },
				place.col
					? __( 'Groups without a place of their own fill in around this one.', 'seomedseb-auto-mega-menu' )
					: __( 'The panel places this group itself, according to the room.', 'seomedseb-auto-mega-menu' )
			)
		);
	}

	function columnWidthControl( layout, col, onChange ) {
		if ( spanApplies( layout ) ) {
			return el( C.RangeControl, {
				label: __( 'Width (of 12)', 'seomedseb-auto-mega-menu' ),
				help: __( 'The column\'s share of the row\'s 12 parts.', 'seomedseb-auto-mega-menu' ),
				min: 1,
				max: 12,
				value: col.span,
				onChange: onChange,
				__nextHasNoMarginBottom: true,
			} );
		}

		return el(
			'p',
			{ className: 'mmf-col__note' },
			'columns' === layout
				? __( 'The columns share the width themselves according to the room. Set \"Minimum column width\" under the panel settings.', 'seomedseb-auto-mega-menu' )
				: __( 'This layout gives the columns their width itself.', 'seomedseb-auto-mega-menu' )
		);
	}

	function RowsEditor( props ) {
		var rows = props.rows || [];

		var setRows = function ( next ) {
			props.onChange( next );
		};

		return el(
			Fragment,
			null,
			rows.map( function ( row, ri ) {
				return el(
					C.Card,
					{ key: row.id, className: 'mmf-row-card' },
					// A heading and a delete button only when there is more than
					// one row. "Row 1" over the only row named something the shop
					// had no reason to know about, and deleting the only row left
					// an empty panel.
					rows.length < 2 ? null : el(
						C.CardHeader,
						null,
						el( 'strong', null, __( 'Row', 'seomedseb-auto-mega-menu' ) + ' ' + ( ri + 1 ) ),
						el(
							C.Button,
							{
								isDestructive: true,
								variant: 'tertiary',
								onClick: function () {
									setRows( rows.filter( function ( r ) {
										return r.id !== row.id;
									} ) );
								},
							},
							__( 'Delete row', 'seomedseb-auto-mega-menu' )
						)
					),
					el(
						C.CardBody,
						null,
						el(
							'div',
							{ className: 'mmf-cols' },
							row.columns.map( function ( col, ci ) {
								// Closed, and named by its own heading. Seven open
								// groups is most of the height of the editing pane;
								// seven lines is a list you can read.
								// The drag lives on a wrapper, not on the panel.
								// PanelBody keeps the props it knows and drops the
								// rest, so draggable and the drop handlers never
								// reached the DOM: the grab handle showed, and
								// nothing could be moved.
								return el(
									'div',
									Object.assign(
										{ key: col.id, className: 'mmf-col-wrap' },
										groupDragProps( rows, ri, ci, setRows )
									),
									el(
										C.PanelBody,
										{
											className: 'mmf-col',
											title: groupTitle( col ) + '  ⠿',
											initialOpen: false,
										},
									columnWidthControl( props.layout, col, function ( v ) {
											var next = clone( rows );
											next[ ri ].columns[ ci ].span = v;
											setRows( next );
									} ),

									placementControls( col, function ( place ) {
										var next = clone( rows );
										next[ ri ].columns = applyPlacement( next[ ri ].columns, ci, place );
										setRows( next );
									} ),

									col.blocks.map( function ( block, bi ) {
										return el( BlockEditor, {
											key: block.id,
											block: block,
											onChange: function ( nb ) {
												var next = clone( rows );
												next[ ri ].columns[ ci ].blocks[ bi ] = nb;
												setRows( next );
											},
											onRemove: function () {
												var next = clone( rows );
												next[ ri ].columns[ ci ].blocks.splice( bi, 1 );
												setRows( next );
											},
										} );
									} ),

									el( C.SelectControl, {
										value: '',
										options: [ { value: '', label: __( '+ Add block…', 'seomedseb-auto-mega-menu' ) } ].concat( BLOCK_TYPES ),
										onChange: function ( type ) {
											if ( ! type ) {
												return;
											}
											var next = clone( rows );
											var blk = { id: uid( 'blk' ), type: type };
											if ( 'list' === type ) {
												blk.source = { kind: window.SEOMAUMEAdmin.hasWoo ? 'product_cat' : 'category', id: 0, depth: 1, limit: 12 };
											}
											if ( 'links' === type ) {
												blk.items = [];
											}
											next[ ri ].columns[ ci ].blocks.push( blk );
											setRows( next );
										},
										__nextHasNoMarginBottom: true,
									} ),

									el(
										C.Button,
										{
											isDestructive: true,
											variant: 'tertiary',
											onClick: function () {
												var next = clone( rows );
												next[ ri ].columns.splice( ci, 1 );
												setRows( next );
											},
										},
										__( 'Delete column', 'seomedseb-auto-mega-menu' )
									)
								)
								);
							} )
						),

						el( MobileOrder, {
							columns: row.columns,
							order: row.mobileOrder || [],
							onChange: function ( next ) {
								var rows2 = clone( rows );
								rows2[ ri ].mobileOrder = next;
								setRows( rows2 );
							},
						} ),
						el(
							C.Button,
							{
								variant: 'secondary',
								onClick: function () {
									var next = clone( rows );
									next[ ri ].columns.push( { id: uid( 'col' ), span: 3, blocks: [] } );
									setRows( next );
								},
							},
							__( '+ Column', 'seomedseb-auto-mega-menu' )
						)
					)
				);
			} ),

			el(
				C.Button,
				{
					variant: 'secondary',
					onClick: function () {
						setRows( rows.concat( [ { id: uid( 'row' ), columns: [ { id: uid( 'col' ), span: 3, blocks: [] } ] } ] ) );
					},
				},
				__( '+ Add a row below', 'seomedseb-auto-mega-menu' )
			),
			el( 'p', { className: 'mmf-hint' }, __( 'Rows stack from top to bottom. The groups above flow into columns on their own; a second row is a separate band beneath them — offers, a promotion, a line of links.', 'seomedseb-auto-mega-menu' ) )
		);
	}

	/**
	 * Sections stacked under the generated categories.
	 *
	 * The automatic part keeps updating itself from WooCommerce; anything you
	 * add here sits below it and is yours to arrange.
	 */
	function SectionsEditor( props ) {
		var sections = props.sections || [];

		var setSections = function ( next ) {
			props.onChange( next );
		};

		return el(
			C.PanelBody,
			{
				title: __( 'Extra sections', 'seomedseb-auto-mega-menu' ) + ( sections.length ? ' (' + sections.length + ')' : '' ),
				initialOpen: false,
			},
			el(
				'p',
				{ className: 'mmf-hint' },
				__( 'Split the panel. The categories sit on top and keep themselves up to date; below you can put your own rows, such as a \"Find your backpack\" guide or a promotion.', 'seomedseb-auto-mega-menu' )
			),

			sections.map( function ( section, si ) {
				return el(
					C.Card,
					{ key: section.id, className: 'mmf-row-card' },
					el(
						C.CardHeader,
						null,
						el( 'strong', null, section.title || __( 'Section', 'seomedseb-auto-mega-menu' ) + ' ' + ( si + 1 ) ),
						el(
							C.Button,
							{
								isDestructive: true,
								variant: 'tertiary',
								onClick: function () {
									setSections( sections.filter( function ( x ) {
										return x.id !== section.id;
									} ) );
								},
							},
							__( 'Delete', 'seomedseb-auto-mega-menu' )
						)
					),
					el(
						C.CardBody,
						null,
						el( C.TextControl, {
							label: __( 'Heading', 'seomedseb-auto-mega-menu' ),
							help: __( 'Optional. Shown above the section.', 'seomedseb-auto-mega-menu' ),
							value: section.title || '',
							onChange: function ( v ) {
								var next = clone( sections );
								next[ si ].title = v;
								setSections( next );
							},
							__nextHasNoMarginBottom: true,
						} ),

						el( C.SelectControl, {
							label: __( 'On mobile', 'seomedseb-auto-mega-menu' ),
							help: __( 'Columns side by side only work on a wide screen. In a drawer they become one long stack that pushes the categories down.', 'seomedseb-auto-mega-menu' ),
							value: section.mobile || 'hidden',
							options: [
								{ value: 'hidden', label: __( 'Hide the section', 'seomedseb-auto-mega-menu' ) },
								{ value: 'stack', label: __( 'Show it stacked in one column', 'seomedseb-auto-mega-menu' ) },
							],
							onChange: function ( v ) {
								var next = clone( sections );
								next[ si ].mobile = v;
								setSections( next );
							},
							__nextHasNoMarginBottom: true,
						} ),

						'hidden' === ( section.mobile || 'hidden' ) &&
							el(
								'p',
								{ className: 'mmf-hint' },
								__( 'If something similar should appear on mobile, there are dedicated fields under Settings → Content in the mobile menu.', 'seomedseb-auto-mega-menu' )
							),

						el( C.ToggleControl, {
							label: __( 'Divider above', 'seomedseb-auto-mega-menu' ),
							checked: !! section.divider,
							onChange: function ( v ) {
								var next = clone( sections );
								next[ si ].divider = v;
								setSections( next );
							},
							__nextHasNoMarginBottom: true,
						} ),

						el( VisibilityControl, {
							value: section.hideOn,
							onChange: function ( v ) {
								var next = clone( sections );
								next[ si ].hideOn = v;
								setSections( next );
							},
						} ),

						el( RowsEditor, {
							rows: section.rows,
							layout: section.layout || 'grid',
							onChange: function ( rows ) {
								var next = clone( sections );
								next[ si ].rows = rows;
								setSections( next );
							},
						} )
					)
				);
			} ),

			el(
				C.Button,
				{
					variant: 'primary',
					onClick: function () {
						setSections(
							sections.concat( [ {
								id: uid( 'sec' ),
								title: '',
								divider: true,
								mobile: 'hidden',
								hideOn: [],
								rows: [ { id: uid( 'row' ), columns: [ { id: uid( 'col' ), span: 3, blocks: [] } ] } ],
							} ] )
						);
					},
				},
				__( '+ Add section', 'seomedseb-auto-mega-menu' )
			)
		);
	}

	/**
	 * The auto panel: a rule instead of a layout. You point it at a category
	 * and the columns, headings and links are generated at render time, so new
	 * categories in WooCommerce show up without anyone editing the menu.
	 */
	function AutoPanelEditor( props ) {
		var auto = props.value || {};

		var set = function ( patch ) {
			props.onChange( Object.assign( {}, auto, patch ) );
		};

		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'mmf-hint mmf-hint--auto' },
				__( 'The panel is built from the category tree. Subcategories become column headings and their own subcategories become links.', 'seomedseb-auto-mega-menu' )
			),

			el( SourcePicker, {
				label: __( 'Build from', 'seomedseb-auto-mega-menu' ),
				help: __( 'Empty uses the item\'s own category.', 'seomedseb-auto-mega-menu' ),
				value: auto.source || { kind: 'custom', id: 0 },
				customLabel: __( 'The item\'s own category', 'seomedseb-auto-mega-menu' ),
				onChange: function ( source ) {
					set( { source: source } );
				},
			} ),

			el( C.SelectControl, {
				label: __( 'Columns', 'seomedseb-auto-mega-menu' ),
				help: __( 'Automatic picks the number from how many subcategories there are, so you get neither empty columns nor a wall of text.', 'seomedseb-auto-mega-menu' ),
				value: 'auto' === ( auto.columns || 'auto' ) ? 'auto' : String( auto.columns ),
				options: [ { value: 'auto', label: __( 'Automatic', 'seomedseb-auto-mega-menu' ) } ].concat(
					[ 1, 2, 3, 4, 5, 6 ].map( function ( n ) {
						return { value: String( n ), label: String( n ) };
					} )
				),
				onChange: function ( v ) {
					set( { columns: 'auto' === v ? 'auto' : parseInt( v, 10 ) } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.RangeControl, {
				label: __( 'At most this many categories', 'seomedseb-auto-mega-menu' ),
				help: __( 'How many subcategories the panel may show in total. The rest are reached through \"See all\". This applies at every screen size: the content is the same everywhere.', 'seomedseb-auto-mega-menu' ),
				min: 1,
				max: 60,
				value: auto.limit || 12,
				onChange: function ( v ) {
					set( { limit: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.SelectControl, {
				label: __( 'Column distribution', 'seomedseb-auto-mega-menu' ),
				help: __( 'Packing tightly lets a short category end where it ends. Aligning in rows gives every column in a row the same height, which looks tidy when the categories are a similar length and leaves large gaps when they are not.', 'seomedseb-auto-mega-menu' ),
				value: auto.packing || 'pack',
				options: [
					{ value: 'pack', label: __( 'Pack tightly — no empty gaps', 'seomedseb-auto-mega-menu' ) },
					{ value: 'rows', label: __( 'Align in rows', 'seomedseb-auto-mega-menu' ) },
				],
				onChange: function ( v ) {
					set( { packing: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			'auto' === ( auto.columns || 'auto' ) &&
				el( C.RangeControl, {
					label: __( 'At most this many columns', 'seomedseb-auto-mega-menu' ),
					min: 1,
					max: 8,
					value: auto.maxColumns || 5,
					onChange: function ( v ) {
						set( { maxColumns: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),

			el( C.SelectControl, {
				label: __( 'Links per column', 'seomedseb-auto-mega-menu' ),
				help: __( 'Automatic shows everything there is room for and only cuts when a column would grow too tall.', 'seomedseb-auto-mega-menu' ),
				value: String( auto.childLimit || 'auto' ),
				options: [
					{ value: 'auto', label: __( 'Automatic', 'seomedseb-auto-mega-menu' ) },
					{ value: 'all', label: __( 'Show all categories', 'seomedseb-auto-mega-menu' ) },
				].concat(
					[ 4, 6, 8, 10, 12, 15, 20, 30 ].map( function ( n ) {
						return { value: String( n ), label: String( n ) };
					} )
				),
				onChange: function ( v ) {
					set( {
						childLimit:
							'auto' === v || 'all' === v ? v : parseInt( v, 10 ),
					} );
				},
				__nextHasNoMarginBottom: true,
			} ),

			'auto' === ( auto.childLimit || 'auto' ) &&
				el( C.RangeControl, {
					label: __( 'At most this many rows in a column', 'seomedseb-auto-mega-menu' ),
					min: 4,
					max: 40,
					value: auto.maxRows || 14,
					onChange: function ( v ) {
						set( { maxRows: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),

			el( C.SelectControl, {
				label: __( 'Order', 'seomedseb-auto-mega-menu' ),
				value: auto.orderby || 'menu_order',
				options: [
					{ value: 'menu_order', label: __( 'As in WooCommerce', 'seomedseb-auto-mega-menu' ) },
					{ value: 'name', label: __( 'Alphabetical', 'seomedseb-auto-mega-menu' ) },
					{ value: 'count', label: __( 'Most products first', 'seomedseb-auto-mega-menu' ) },
				],
				onChange: function ( v ) {
					set( { orderby: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'Thumbnail beside each link', 'seomedseb-auto-mega-menu' ),
				help: __( 'A small image to the left of each subcategory.', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.linkImages,
				onChange: function ( v ) {
					set( { linkImages: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'A large image above each column', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.showImages,
				onChange: function ( v ) {
					set( { showImages: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'Show product count', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.showCount,
				onChange: function ( v ) {
					set( { showCount: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'Hide empty categories', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.hideEmpty,
				onChange: function ( v ) {
					set( { hideEmpty: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'Headings are clickable', 'seomedseb-auto-mega-menu' ),
				help: __( 'Turned off they become plain text headings with no link.', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.headingLinks,
				onChange: function ( v ) {
					set( { headingLinks: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( '\"See all\" when the list is cut short', 'seomedseb-auto-mega-menu' ),
				checked: !! auto.viewAll,
				onChange: function ( v ) {
					set( { viewAll: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.TextControl, {
				label: __( 'Heading above the categories', 'seomedseb-auto-mega-menu' ),
				help: __( 'Optional. Useful when the panel has several sections.', 'seomedseb-auto-mega-menu' ),
				value: auto.title || '',
				onChange: function ( v ) {
					set( { title: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( AutoOverrides, {
				auto: auto,
				onChange: props.onChange,
			} ),

			el( SectionsEditor, {
				sections: auto.sections,
				onChange: function ( sections ) {
					set( { sections: sections } );
				},
			} )
		);
	}

	/**
	 * Rename, reorder or hide individual generated categories without cutting
	 * the live connection for the rest.
	 */
	function AutoOverrides( props ) {
		var auto = props.auto;
		var termsState = useState( [] );
		var terms = termsState[ 0 ];
		var setTerms = termsState[ 1 ];

		var source = auto.source && auto.source.id ? auto.source : null;

		useEffect(
			function () {
				if ( ! source ) {
					setTerms( [] );
					return;
				}
				apiFetch( {
					path: '/seomaume/v1/tree?kind=' + source.kind + '&parent=' + source.id + '&depth=1',
				} )
					.then( setTerms )
					.catch( function () {
						setTerms( [] );
					} );
			},
			[ source && source.kind, source && source.id ]
		);

		if ( ! terms.length ) {
			return null;
		}

		var overrides = auto.overrides || {};

		var setOverride = function ( id, patch ) {
			var next = Object.assign( {}, overrides );
			next[ id ] = Object.assign( {}, next[ id ] || {}, patch );
			props.onChange( Object.assign( {}, auto, { overrides: next } ) );
		};

		return el(
			C.PanelBody,
			{ title: __( 'Override individual categories', 'seomedseb-auto-mega-menu' ), initialOpen: false },
			el(
				'p',
				{ className: 'mmf-hint' },
				__( 'Anything you do not touch here follows WooCommerce.', 'seomedseb-auto-mega-menu' )
			),
			terms.map( function ( term ) {
				var ov = overrides[ term.id ] || {};
				return el(
					'div',
					{ key: term.id, className: 'mmf-override-row' + ( ov.hidden ? ' is-hidden' : '' ) },
					el( 'input', {
						type: 'text',
						className: 'components-text-control__input',
						placeholder: term.label,
						value: ov.label || '',
						onChange: function ( e ) {
							setOverride( term.id, { label: e.target.value } );
						},
					} ),
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-override-row__btn',
							title: ov.hidden
								? __( 'Show again', 'seomedseb-auto-mega-menu' )
								: __( 'Hide', 'seomedseb-auto-mega-menu' ),
							onClick: function () {
								setOverride( term.id, { hidden: ! ov.hidden } );
							},
						},
						ov.hidden ? '🚫' : '👁'
					),
					el(
						C.Dropdown,
						{
							contentClassName: 'mmf-picker-popover mmf-icons-popover',
							position: 'bottom right',
							renderToggle: function ( toggle ) {
								return el(
									'button',
									{
										type: 'button',
										className: 'mmf-override-row__btn',
										title: __( 'Icon', 'seomedseb-auto-mega-menu' ),
										onClick: toggle.onToggle,
									},
									ov.icon && 'none' !== ov.icon.type ? '★' : '☆'
								);
							},
							renderContent: function ( toggle ) {
								return el( IconPicker, {
									label: __( 'Icon for this category', 'seomedseb-auto-mega-menu' ),
									value: ov.icon,
									onChange: function ( v ) {
										setOverride( term.id, { icon: v } );
										toggle.onClose();
									},
								} );
							},
						}
					),
					el(
						C.Dropdown,
						{
							contentClassName: 'mmf-picker-popover',
							position: 'bottom right',
							renderToggle: function ( toggle ) {
								var has = ov.badge && ov.badge.text;
								return el(
									'button',
									{
										type: 'button',
										className: 'mmf-override-row__btn' + ( has ? ' is-on' : '' ),
										title: __( 'Badge', 'seomedseb-auto-mega-menu' ),
										onClick: toggle.onToggle,
									},
									has ? '🏷' : '🏷'
								);
							},
							renderContent: function () {
								return el(
									'div',
									{ style: { padding: '4px' } },
									el( BadgeEditor, {
										value: ov.badge,
										onChange: function ( v ) {
											setOverride( term.id, { badge: v } );
										},
									} )
								);
							},
						}
					)
				);
			} )
		);
	}

	function PanelEditor( props ) {
		var mm = props.value;

		var setRows = function ( rows ) {
			props.onChange( Object.assign( {}, mm, { rows: rows } ) );
		};

		var mode = mm.mode || 'auto';

		return el(
			'div',
			{ className: 'mmf-panel-editor' },

			el(
				'div',
				{ className: 'mmf-modes' },
				[
					{ value: 'auto', label: __( 'Automatic', 'seomedseb-auto-mega-menu' ) },
					{ value: 'manual', label: __( 'Build your own', 'seomedseb-auto-mega-menu' ) },
				].map( function ( m ) {
					return el(
						'button',
						{
							key: m.value,
							type: 'button',
							className: 'mmf-modes__btn' + ( mode === m.value ? ' is-active' : '' ),
							onClick: function () {
								props.onChange( Object.assign( {}, mm, { mode: m.value } ) );
							},
						},
						m.label
					);
				} )
			),

			'auto' === mode &&
				el( AutoPanelEditor, {
					value: mm.auto || {},
					onChange: function ( auto ) {
						props.onChange( Object.assign( {}, mm, { auto: auto } ) );
					},
				} ),

			'auto' === mode && null,
			el( C.SelectControl, {
				label: __( 'Panel layout', 'seomedseb-auto-mega-menu' ),
				help: __( 'The long column style puts every heading into one tall column flow.', 'seomedseb-auto-mega-menu' ),
				value: mm.layout || 'grid',
				options: [
					{ value: 'grid', label: __( 'Grid — columns side by side', 'seomedseb-auto-mega-menu' ) },
					{ value: 'columns', label: __( 'Long columns — flowing', 'seomedseb-auto-mega-menu' ) },
					{ value: 'flyout', label: __( 'Flyout — opens sideways', 'seomedseb-auto-mega-menu' ) },
					{ value: 'tabs', label: __( 'Tabs — category list on the left', 'seomedseb-auto-mega-menu' ) },
				],
				onChange: function ( v ) {
					props.onChange( Object.assign( {}, mm, { layout: v } ) );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.SelectControl, {
				label: __( 'Panel width', 'seomedseb-auto-mega-menu' ),
				value: mm.width,
				options: [
					{ value: 'inherit', label: __( 'As set globally', 'seomedseb-auto-mega-menu' ) },
					{ value: 'full', label: __( 'Full width', 'seomedseb-auto-mega-menu' ) },
					{ value: 'container', label: __( 'Container', 'seomedseb-auto-mega-menu' ) },
					{ value: 'custom', label: __( 'Custom width', 'seomedseb-auto-mega-menu' ) },
				],
				onChange: function ( v ) {
					props.onChange( Object.assign( {}, mm, { width: v } ) );
				},
				__nextHasNoMarginBottom: true,
			} ),

			'manual' === mode && ( mm.rows || [] ).map( function ( row, ri ) {
				return el(
					C.Card,
					{ key: row.id, className: 'mmf-row-card' },
					// A heading and a delete button only when there is more than
					// one row. "Row 1" over the only row named something the shop
					// had no reason to know about, and deleting the only row left
					// an empty panel.
					( mm.rows || [] ).length < 2 ? null : el(
						C.CardHeader,
						null,
						el( 'strong', null, __( 'Row', 'seomedseb-auto-mega-menu' ) + ' ' + ( ri + 1 ) ),
						el(
							C.Button,
							{
								isDestructive: true,
								variant: 'tertiary',
								onClick: function () {
									setRows(
										mm.rows.filter( function ( r ) {
											return r.id !== row.id;
										} )
									);
								},
							},
							__( 'Delete row', 'seomedseb-auto-mega-menu' )
						)
					),
					el(
						C.CardBody,
						null,
						el(
							'div',
							{ className: 'mmf-cols' },
							row.columns.map( function ( col, ci ) {
								// Closed, and named by its own heading. Seven open
								// groups is most of the height of the editing pane;
								// seven lines is a list you can read.
								// The drag lives on a wrapper, not on the panel.
								// PanelBody keeps the props it knows and drops the
								// rest, so draggable and the drop handlers never
								// reached the DOM: the grab handle showed, and
								// nothing could be moved.
								return el(
									'div',
									Object.assign(
										{ key: col.id, className: 'mmf-col-wrap' },
										groupDragProps( mm.rows, ri, ci, setRows )
									),
									el(
										C.PanelBody,
										{
											className: 'mmf-col',
											title: groupTitle( col ) + '  ⠿',
											initialOpen: false,
										},
									columnWidthControl( mm.layout, col, function ( v ) {
											var rows = clone( mm.rows );
											rows[ ri ].columns[ ci ].span = v;
											setRows( rows );
									} ),

									placementControls( col, function ( place ) {
										var next = clone( mm.rows );
										next[ ri ].columns = applyPlacement( next[ ri ].columns, ci, place );
										setRows( next );
									} ),

									col.blocks.map( function ( block, bi ) {
										return el( BlockEditor, {
											key: block.id,
											block: block,
											onChange: function ( nb ) {
												var rows = clone( mm.rows );
												rows[ ri ].columns[ ci ].blocks[ bi ] = nb;
												setRows( rows );
											},
											onRemove: function () {
												var rows = clone( mm.rows );
												rows[ ri ].columns[ ci ].blocks.splice( bi, 1 );
												setRows( rows );
											},
										} );
									} ),

									el( C.SelectControl, {
										value: '',
										options: [ { value: '', label: __( '+ Add block…', 'seomedseb-auto-mega-menu' ) } ].concat(
											BLOCK_TYPES
										),
										onChange: function ( type ) {
											if ( ! type ) {
												return;
											}
											var rows = clone( mm.rows );
											var blk = { id: uid( 'blk' ), type: type };
											if ( 'list' === type ) {
												blk.source = {
													kind: window.SEOMAUMEAdmin.hasWoo ? 'product_cat' : 'category',
													id: 0,
													depth: 1,
													limit: 12,
												};
											}
											if ( 'links' === type ) {
												blk.items = [];
											}
											rows[ ri ].columns[ ci ].blocks.push( blk );
											setRows( rows );
										},
										__nextHasNoMarginBottom: true,
									} ),

									el(
										C.Button,
										{
											isDestructive: true,
											variant: 'tertiary',
											onClick: function () {
												var rows = clone( mm.rows );
												rows[ ri ].columns.splice( ci, 1 );
												setRows( rows );
											},
										},
										__( 'Delete column', 'seomedseb-auto-mega-menu' )
									)
								)
								);
							} )
						),

						el( MobileOrder, {
							columns: row.columns,
							order: row.mobileOrder || [],
							onChange: function ( next ) {
								var rows2 = clone( mm.rows );
								rows2[ ri ].mobileOrder = next;
								setRows( rows2 );
							},
						} ),
						el(
							C.Button,
							{
								variant: 'secondary',
								onClick: function () {
									var rows = clone( mm.rows );
									rows[ ri ].columns.push( { id: uid( 'col' ), span: 3, blocks: [] } );
									setRows( rows );
								},
							},
							__( '+ Column', 'seomedseb-auto-mega-menu' )
						)
					)
				);
			} ),

			'manual' === mode &&
				el(
					C.Button,
					{
						variant: 'primary',
						onClick: function () {
							setRows(
								( mm.rows || [] ).concat( [
									{
										id: uid( 'row' ),
										columns: [ { id: uid( 'col' ), span: 3, blocks: [] } ],
									},
								] )
							);
						},
					},
					__( '+ Add a row below', 'seomedseb-auto-mega-menu' )
				),
				el( 'p', { className: 'mmf-hint' }, __( 'Rows stack from top to bottom. The groups above flow into columns on their own; a second row is a separate band beneath them — offers, a promotion, a line of links.', 'seomedseb-auto-mega-menu' ) )
		);
	}

	/* ---------------------------------------------------------- item editor */

	var ITEM_TYPES = [
		{ value: 'link', label: __( 'Link', 'seomedseb-auto-mega-menu' ) },
		{ value: 'section', label: __( 'Heading (not clickable)', 'seomedseb-auto-mega-menu' ) },
		{ value: 'button', label: __( 'Button', 'seomedseb-auto-mega-menu' ) },
		{ value: 'divider', label: __( 'Divider', 'seomedseb-auto-mega-menu' ) },
		{ value: 'spacer', label: __( 'Spacer', 'seomedseb-auto-mega-menu' ) },
		// Present in the data and in the renderer since the beginning, but
		// never offered here — so a block type the plugin fully supports could
		// not be added by anyone.
		{ value: 'html', label: __( 'Custom HTML', 'seomedseb-auto-mega-menu' ) },
	];

	var REL_OPTIONS = [
		{ value: 'nofollow', label: 'nofollow' },
		{ value: 'sponsored', label: 'sponsored' },
		{ value: 'ugc', label: 'ugc' },
		{ value: 'noreferrer', label: 'noreferrer' },
	];

	/**
	 * Per-breakpoint visibility. One content tree, shown or hidden per screen,
	 * rather than a separate tree per device.
	 */
	function VisibilityControl( props ) {
		var devices = window.SEOMAUMEAdmin.devices || {};
		var hidden = props.value || [];

		return el(
			C.BaseControl,
			{
				label: __( 'Show at these screen sizes', 'seomedseb-auto-mega-menu' ),
				help: __( 'The content is the same everywhere; here you only choose where it is shown.', 'seomedseb-auto-mega-menu' ),
				__nextHasNoMarginBottom: true,
			},
			el(
				'div',
				{ className: 'mmf-visibility' },
				Object.keys( devices ).map( function ( key ) {
					var isHidden = hidden.indexOf( key ) > -1;
					return el(
						'button',
						{
							key: key,
							type: 'button',
							className: 'mmf-visibility__btn' + ( isHidden ? ' is-off' : '' ),
							title: isHidden
								? __( 'Hidden here — click to show', 'seomedseb-auto-mega-menu' )
								: __( 'Shown here — click to hide', 'seomedseb-auto-mega-menu' ),
							onClick: function () {
								props.onChange(
									isHidden
										? hidden.filter( function ( d ) {
												return d !== key;
										  } )
										: hidden.concat( [ key ] )
								);
							},
						},
						devices[ key ].label
					);
				} )
			)
		);
	}

	/**
	 * Styling for one menu item only.
	 *
	 * The variables land on that item's <li>, so they cascade to its link, its
	 * caret and its whole panel — which is how a single item gets, say, a
	 * yellow highlight while the rest of the bar stays untouched.
	 */
	function ItemDesign( props ) {
		var item = props.item;
		var deviceState = useState( 'base' );
		var device = deviceState[ 0 ];
		var setDevice = deviceState[ 1 ];

		var tokens = window.SEOMAUMEAdmin.tokens || {};
		var devices = window.SEOMAUMEAdmin.devices || {};

		// A focused subset: the things you actually change per item.
		var picks = [
			[ 'top', 'background' ],
			[ 'top', 'backgroundHover' ],
			[ 'top', 'color' ],
			[ 'top', 'colorHover' ],
			[ 'top', 'colorActive' ],
			[ 'top', 'backgroundActive' ],
			[ 'top', 'fontWeight' ],
			[ 'top', 'fontSize' ],
			[ 'top', 'radius' ],
			[ 'top', 'border' ],
			[ 'top', 'paddingX' ],
			[ 'top', 'paddingY' ],
			[ 'panel', 'background' ],
			[ 'panel', 'padding' ],
			[ 'panel', 'columnGap' ],
		];

		var slice =
			'base' === device
				? item.style || {}
				: ( item.responsive && item.responsive[ device ] ) || {};

		var setToken = function ( group, key, value ) {
			var patch = {};

			if ( 'base' === device ) {
				var style = JSON.parse( JSON.stringify( item.style || {} ) );
				style[ group ] = style[ group ] || {};
				if ( '' === value ) {
					delete style[ group ][ key ];
				} else {
					style[ group ][ key ] = value;
				}
				patch.style = style;
			} else {
				var resp = JSON.parse( JSON.stringify( item.responsive || {} ) );
				resp[ device ] = resp[ device ] || {};
				resp[ device ][ group ] = resp[ device ][ group ] || {};
				if ( '' === value ) {
					delete resp[ device ][ group ][ key ];
				} else {
					resp[ device ][ group ][ key ] = value;
				}
				patch.responsive = resp;
			}

			props.onChange( patch );
		};

		var setPanel = function ( key, value ) {
			var panel = Object.assign( {}, item.panel || {} );
			panel[ key ] = value;
			props.onChange( { panel: panel } );
		};

		var count = Object.keys( item.style || {} ).reduce( function ( n, g ) {
			return n + Object.keys( item.style[ g ] || {} ).length;
		}, 0 );

		return el(
			C.PanelBody,
			{
				title: __( 'Design for this item', 'seomedseb-auto-mega-menu' ) + ( count ? ' (' + count + ')' : '' ),
				initialOpen: false,
			},

			el(
				'p',
				{ className: 'mmf-hint' },
				__( 'For example a yellow field behind \"SALE\". Empty fields follow the menu\\\'s general design.', 'seomedseb-auto-mega-menu' )
			),

			el(
				'div',
				{ className: 'mmf-devices mmf-devices--compact' },
				Object.keys( devices ).map( function ( key ) {
					return el(
						'button',
						{
							key: key,
							type: 'button',
							className: 'mmf-devices__btn' + ( device === key ? ' is-active' : '' ),
							onClick: function () {
								setDevice( key );
							},
						},
						devices[ key ].label
					);
				} )
			),

			picks.map( function ( pair ) {
				var group = pair[ 0 ];
				var key = pair[ 1 ];
				var token = tokens[ group ] && tokens[ group ].tokens[ key ];

				if ( ! token ) {
					return null;
				}

				return el( window.MMFStyle.TokenControl, {
					key: group + '.' + key,
					token: Object.assign( {}, token, {
						label: ( 'panel' === group ? '▾ ' : '' ) + token.label,
					} ),
					value: ( slice[ group ] || {} )[ key ],
					onChange: function ( v ) {
						setToken( group, key, v );
					},
				} );
			} ),

			'base' === device &&
				el(
					Fragment,
					null,
					el( 'hr' ),
					el(
						'p',
						{ className: 'mmf-field__label' },
						__( 'Panel geometry', 'seomedseb-auto-mega-menu' )
					),
					el( C.SelectControl, {
						label: __( 'Width', 'seomedseb-auto-mega-menu' ),
						value: ( item.panel && item.panel.width ) || '',
						options: [
							{ value: '', label: __( 'As the menu\'s default', 'seomedseb-auto-mega-menu' ) },
							{ value: 'auto', label: __( 'Automatic — follows the number of columns', 'seomedseb-auto-mega-menu' ) },
							{ value: 'full', label: __( 'Full screen width', 'seomedseb-auto-mega-menu' ) },
							{ value: 'container', label: __( 'Container width', 'seomedseb-auto-mega-menu' ) },
							{ value: 'fit', label: __( 'Follows the content', 'seomedseb-auto-mega-menu' ) },
							{ value: 'custom', label: __( 'Custom width', 'seomedseb-auto-mega-menu' ) },
						],
						onChange: function ( v ) {
							setPanel( 'width', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					'custom' === ( item.panel && item.panel.width ) &&
						el( C.TextControl, {
							label: __( 'Width', 'seomedseb-auto-mega-menu' ),
							placeholder: '900px',
							value: ( item.panel && item.panel.customWidth ) || '',
							onChange: function ( v ) {
								setPanel( 'customWidth', v );
							},
							__nextHasNoMarginBottom: true,
						} ),
					el( C.SelectControl, {
						label: __( 'Position', 'seomedseb-auto-mega-menu' ),
						value: ( item.panel && item.panel.align ) || '',
						options: [
							{ value: '', label: __( 'Automatic', 'seomedseb-auto-mega-menu' ) },
							{ value: 'left', label: __( 'Left-aligned', 'seomedseb-auto-mega-menu' ) },
							{ value: 'center', label: __( 'Centred under the item', 'seomedseb-auto-mega-menu' ) },
							{ value: 'right', label: __( 'Right aligned', 'seomedseb-auto-mega-menu' ) },
						],
						onChange: function ( v ) {
							setPanel( 'align', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( C.TextControl, {
						label: __( 'Max height', 'seomedseb-auto-mega-menu' ),
						help: __( 'For example 70vh. The panel scrolls if the content is taller.', 'seomedseb-auto-mega-menu' ),
						placeholder: __( 'no limit', 'seomedseb-auto-mega-menu' ),
						value: ( item.panel && item.panel.maxHeight ) || '',
						onChange: function ( v ) {
							setPanel( 'maxHeight', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( C.TextControl, {
						label: __( 'Min height', 'seomedseb-auto-mega-menu' ),
						placeholder: 'auto',
						value: ( item.panel && item.panel.minHeight ) || '',
						onChange: function ( v ) {
							setPanel( 'minHeight', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( C.TextControl, {
						label: __( 'Distance from the bar', 'seomedseb-auto-mega-menu' ),
						placeholder: '0px',
						value: ( item.panel && item.panel.offset ) || '',
						onChange: function ( v ) {
							setPanel( 'offset', v );
						},
						__nextHasNoMarginBottom: true,
					} )
				)
		);
	}

	/**
	 * A badge with its own text and colours, so one item can be a green
	 * "POPULAR" and another a red "SALE".
	 */
	/**
	 * The badges a shop uses more than once.
	 *
	 * A badge is three decisions — wording, background, text colour — and a
	 * shop uses the same three over and over: Beliebt in green, Neu in blue,
	 * Sale in red. Setting them again for every link is where mistakes come
	 * from: the fourth green is never quite the same green.
	 *
	 * Kept with the menu rather than globally, because the palette belongs to
	 * the design it was chosen for, and a menu exported to another site should
	 * bring its badges along.
	 */
	var BADGE_PRESETS = [
		{ text: 'Popular', bg: '#2F855A', color: '#FFFFFF' },
		{ text: 'New', bg: '#2B6CB0', color: '#FFFFFF' },
		{ text: 'Sale', bg: '#C53030', color: '#FFFFFF' },
		{ text: 'Top', bg: '#1A1D21', color: '#FFFFFF' },
	];

	function BadgePresets( props ) {
		var saved = ( props.presets && props.presets.length ) ? props.presets : BADGE_PRESETS;

		return el(
			'div',
			{ className: 'mmf-badge-presets' },
			el( 'span', { className: 'mmf-badge-presets__label' },
				__( 'Reuse:', 'seomedseb-auto-mega-menu' ) ),
			saved.map( function ( preset, i ) {
				return el(
					'button',
					{
						key: i,
						type: 'button',
						className: 'mmf-badge-presets__chip',
						style: {
							background: preset.bg || '#1A1D21',
							color: preset.color || '#FFFFFF',
						},
						onClick: function () {
							props.onPick( {
								text: preset.text,
								bg: preset.bg,
								color: preset.color,
							} );
						},
					},
					preset.text
				);
			} )
		);
	}

	function BadgeEditor( props ) {
		var badge = props.value || {};

		if ( 'string' === typeof badge ) {
			badge = { text: badge };
		}

		var set = function ( patch ) {
			props.onChange( Object.assign( {}, badge, patch ) );
		};

		return el(
			C.PanelBody,
			{
				title: __( 'Badge', 'seomedseb-auto-mega-menu' ) + ( badge.text ? ' — ' + badge.text : '' ),
				initialOpen: false,
			},
			el( BadgePresets, {
				presets: props.presets,
				onPick: function ( v ) {
					props.onChange( Object.assign( {}, badge, v ) );
				},
			} ),
			el( C.TextControl, {
				label: __( 'Text', 'seomedseb-auto-mega-menu' ),
				placeholder: 'POPULAR',
				value: badge.text || '',
				onChange: function ( v ) {
					set( { text: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el(
				C.BaseControl,
				{ label: __( 'Background colour', 'seomedseb-auto-mega-menu' ), __nextHasNoMarginBottom: true },
				el( C.ColorPalette, {
					value: badge.bg || '',
					clearable: true,
					onChange: function ( v ) {
						set( { bg: v || '' } );
					},
				} )
			),
			el(
				C.BaseControl,
				{ label: __( 'Text colour', 'seomedseb-auto-mega-menu' ), __nextHasNoMarginBottom: true },
				el( C.ColorPalette, {
					value: badge.color || '',
					clearable: true,
					onChange: function ( v ) {
						set( { color: v || '' } );
					},
				} )
			),
			badge.text &&
				el(
					'div',
					{ className: 'mmf-badge-preview' },
					el(
						'span',
						{
							style: {
								background: badge.bg || 'currentColor',
								color: badge.color || '#fff',
							},
						},
						badge.text
					)
				)
		);
	}

	function ItemEditor( props ) {
		var item = props.item;
		var type = item.type || 'link';

		var set = function ( patch ) {
			props.onChange( Object.assign( {}, item, patch ) );
		};

		var typeField = el( C.SelectControl, {
			label: __( 'Type', 'seomedseb-auto-mega-menu' ),
			value: type,
			options: ITEM_TYPES,
			onChange: function ( v ) {
				set( { type: v } );
			},
			__nextHasNoMarginBottom: true,
		} );

		var visibility = el( VisibilityControl, {
			value: item.hideOn,
			onChange: function ( v ) {
				set( { hideOn: v } );
			},
		} );

		// Structural items need almost nothing.
		if ( 'divider' === type || 'spacer' === type ) {
			return el( 'div', { className: 'mmf-item-editor' }, typeField, visibility );
		}

		if ( 'section' === type ) {
			return el(
				'div',
				{ className: 'mmf-item-editor' },
				typeField,
				el( C.TextControl, {
					label: __( 'Heading', 'seomedseb-auto-mega-menu' ),
					help: __( 'For example \"Outdoor men\". Rendered as text, not a link: no crawlable URL and no tab stop.', 'seomedseb-auto-mega-menu' ),
					value: item.label || '',
					onChange: function ( v ) {
						set( { label: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				visibility
			);
		}

		return el(
			'div',
			{ className: 'mmf-item-editor' },
			typeField,
			el( SourcePicker, {
				label: __( 'Points at', 'seomedseb-auto-mega-menu' ),
				help: __( 'The title and link are taken automatically. Rename the category in WooCommerce and the menu follows.', 'seomedseb-auto-mega-menu' ),
				value: item.source,
				customLabel: item.label,
				onChange: function ( source, resolved ) {
					var patch = { source: source };

					if ( 'custom' === source.kind && resolved ) {
						// A typed custom link has nowhere else to store its
						// label, so it goes straight into the override.
						patch.label = resolved.label;
						patch.url = resolved.url;
					} else {
						// A real source keeps following WordPress: clear the
						// overrides so the live title and URL come through.
						patch.label = '';
						patch.url = '';
						if ( resolved && resolved.image ) {
							patch.image = resolved.image;
						}
					}

					set( patch );
				},
			} ),

			el( OverrideFields, {
				item: item,
				onChange: set,
			} ),

			el( C.TextareaControl, {
				label: __( 'Description', 'seomedseb-auto-mega-menu' ),
				value: item.description || '',
				onChange: function ( v ) {
					set( { description: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.ToggleControl, {
				label: __( 'Show the image on this item', 'seomedseb-auto-mega-menu' ),
				help: __( 'Off hides it here without touching the category.', 'seomedseb-auto-mega-menu' ),
				checked: false !== item.showImage,
				onChange: function ( v ) {
					set( { showImage: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.SelectControl, {
				label: __( 'Image size for this item', 'seomedseb-auto-mega-menu' ),
				help: __( 'Empty follows the size set under Design.', 'seomedseb-auto-mega-menu' ),
				value: item.imageSize || '',
				options: [ { value: '', label: __( 'Follow the design', 'seomedseb-auto-mega-menu' ) } ]
					.concat( window.SEOMAUMEAdmin.imageSizes || [] ),
				onChange: function ( v ) {
					set( { imageSize: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.TextControl, {
				label: __( 'CSS class', 'seomedseb-auto-mega-menu' ),
				help: __( 'Added to this item, for styling of your own.', 'seomedseb-auto-mega-menu' ),
				value: item.cssClass || '',
				onChange: function ( v ) {
					set( { cssClass: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( IconPicker, {
				label: __( 'Icon', 'seomedseb-auto-mega-menu' ),
				value: item.icon,
				onChange: function ( v ) {
					set( { icon: v } );
				},
			} ),

			item.icon &&
				'none' !== item.icon.type &&
				el( C.SelectControl, {
					label: __( 'Icon position', 'seomedseb-auto-mega-menu' ),
					value: item.iconPos || 'before',
					options: [
						{ value: 'before', label: __( 'Before the text', 'seomedseb-auto-mega-menu' ) },
						{ value: 'after', label: __( 'After the text', 'seomedseb-auto-mega-menu' ) },
						{ value: 'above', label: __( 'Above the text', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( { iconPos: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),

			el( C.SelectControl, {
				label: __( 'Image', 'seomedseb-auto-mega-menu' ),
				help: __( 'Automatic uses the category\'s own image from WooCommerce; change it there and the menu follows.', 'seomedseb-auto-mega-menu' ),
				value: item.imageMode || 'auto',
				options: [
					{ value: 'auto', label: __( 'Automatically from the category', 'seomedseb-auto-mega-menu' ) },
					{ value: 'custom', label: __( 'Your own image', 'seomedseb-auto-mega-menu' ) },
					{ value: 'none', label: __( 'No image', 'seomedseb-auto-mega-menu' ) },
				],
				onChange: function ( v ) {
					set( { imageMode: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			'custom' === ( item.imageMode || 'auto' ) &&
				el( ImagePicker, {
					label: __( 'Choose an image', 'seomedseb-auto-mega-menu' ),
					value: item.image,
					onChange: function ( v ) {
						set( { image: v } );
					},
				} ),

			el( BadgeEditor, {
				value: item.badge,
				onChange: function ( v ) {
					set( { badge: v } );
				},
			} ),

			el( C.ToggleControl, {
				label: __( 'Open in a new window', 'seomedseb-auto-mega-menu' ),
				checked: '_blank' === item.target,
				onChange: function ( v ) {
					set( { target: v ? '_blank' : '' } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			el( C.SelectControl, {
				label: __( 'Arrow / indicator', 'seomedseb-auto-mega-menu' ),
				value: item.caret || '',
				options: [ { value: '', label: __( 'As the menu\'s default', 'seomedseb-auto-mega-menu' ) } ].concat(
					Object.keys( window.SEOMAUMEAdmin.carets || {} ).map( function ( k ) {
						return { value: k, label: window.SEOMAUMEAdmin.carets[ k ] };
					} )
				),
				onChange: function ( v ) {
					set( { caret: v } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			visibility,

			el( ItemDesign, {
				item: item,
				onChange: set,
			} ),

			el(
				C.PanelBody,
				{ title: __( 'SEO / rel attribute', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el(
					'p',
					{ className: 'mmf-hint mmf-hint--warn' },
					__( 'Leave these empty for ordinary internal links. nofollow on internal navigation does not preserve link value; it loses it. Use it only for things like login pages, filter URLs or external partner links.', 'seomedseb-auto-mega-menu' )
				),
				REL_OPTIONS.map( function ( r ) {
					var current = item.rel || [];
					return el( C.CheckboxControl, {
						key: r.value,
						label: r.label,
						checked: current.indexOf( r.value ) > -1,
						onChange: function ( on ) {
							set( {
								rel: on
									? current.concat( [ r.value ] )
									: current.filter( function ( x ) {
											return x !== r.value;
									  } ),
							} );
						},
						__nextHasNoMarginBottom: true,
					} );
				} )
			),

			el( C.ToggleControl, {
				label: __( 'Use a mega panel', 'seomedseb-auto-mega-menu' ),
				help: __( 'Turned off, a plain dropdown of the child items is used.', 'seomedseb-auto-mega-menu' ),
				checked: !! item.megamenu.enabled,
				onChange: function ( v ) {
					set( { megamenu: Object.assign( {}, item.megamenu, { enabled: v } ) } );
				},
				__nextHasNoMarginBottom: true,
			} ),

			item.megamenu.enabled &&
				el( PanelEditor, {
					value: item.megamenu,
					onChange: function ( mm ) {
						set( { megamenu: mm } );
					},
				} )
		);
	}

	/* ----------------------------------------------------------- tree list */

	/** Does this item, or anything under it, match the query? */
	function matches( item, needle ) {
		if ( ( item.label || '' ).toLowerCase().indexOf( needle ) > -1 ) {
			return true;
		}

		return ( item.children || [] ).some( function ( c ) {
			return matches( c, needle );
		} );
	}

	/** Keep only the branches that contain a match. */
	function filterTree( items, needle ) {
		return items
			.filter( function ( i ) {
				return matches( i, needle );
			} )
			.map( function ( i ) {
				return Object.assign( {}, i, {
					children: filterTree( i.children || [], needle ),
				} );
			} );
	}

	/** A copy with fresh ids all the way down. */
	function duplicateItem( item ) {
		return Object.assign( {}, clone( item ), {
			id: uid( 'item' ),
			children: ( item.children || [] ).map( duplicateItem ),
		} );
	}

	/** Insert a copy directly after the original. */
	function insertAfter( items, id, copy ) {
		var out = [];

		items.forEach( function ( i ) {
			var c = Object.assign( {}, i );

			if ( c.children && c.children.length ) {
				c.children = insertAfter( c.children, id, copy );
			}

			out.push( c );

			if ( i.id === id ) {
				out.push( copy );
			}
		} );

		return out;
	}

	function Tree( props ) {
		var queryState = useState( '' );
		var query = queryState[ 0 ];
		var setQuery = queryState[ 1 ];

		// Branches start collapsed so the list opens as the top bar you see
		// on the site, not as every category at once.
		var collapsedState = useState( function () {
			return branchIds( props.items );
		} );
		var collapsed = collapsedState[ 0 ];
		var setCollapsed = collapsedState[ 1 ];

		var needle = query.trim().toLowerCase();
		var visible = needle ? filterTree( props.items, needle ) : props.items;

		// While searching, everything is expanded so matches are reachable.
		var rows = flatten( visible, 1, null, [], needle ? {} : collapsed );
		var dragId = useRef( null );

		var allBranches = branchIds( props.items );
		var anyOpen = Object.keys( allBranches ).some( function ( id ) {
			return ! collapsed[ id ];
		} );

		return el(
			Fragment,
			null,

			el( 'input', {
				type: 'search',
				className: 'mmf-tree__search',
				placeholder: __( 'Search menu items…', 'seomedseb-auto-mega-menu' ),
				value: query,
				onChange: function ( e ) {
					setQuery( e.target.value );
				},
			} ),

			el(
				'div',
				{ className: 'mmf-tree__bar' },
				el(
					'span',
					{ className: 'mmf-tree__count' },
					needle
						? rows.length + ' ' + __( 'match', 'seomedseb-auto-mega-menu' )
						: rows.length + ' / ' + flatten( props.items, 1, null, [], {} ).length
				),
				el(
					'button',
					{
						type: 'button',
						className: 'mmf-tree__expand',
						onClick: function () {
							setCollapsed( anyOpen ? allBranches : {} );
						},
					},
					anyOpen
						? __( 'Collapse all', 'seomedseb-auto-mega-menu' )
						: __( 'Expand all', 'seomedseb-auto-mega-menu' )
				)
			),

			el(
			'ul',
			{ className: 'mmf-tree' },
			rows.map( function ( row ) {
				var item = row.item;
				return el(
					'li',
					{
						key: item.id,
						className:
							'mmf-tree__row' +
							( props.selected === item.id ? ' is-selected' : '' ),
						style: { marginLeft: ( row.depth - 1 ) * 24 + 'px' },
						draggable: true,
						onDragStart: function () {
							dragId.current = item.id;
						},
						onDragOver: function ( e ) {
							e.preventDefault();
						},
						onDrop: function ( e ) {
							e.preventDefault();
							if ( dragId.current && dragId.current !== item.id ) {
								props.onMove( dragId.current, item.id );
							}
							dragId.current = null;
						},
					},
					el( 'span', { className: 'mmf-tree__handle' }, '⋮⋮' ),
					row.childCount
						? el(
								'button',
								{
									type: 'button',
									className: 'mmf-tree__fold',
									title: collapsed[ item.id ]
										? __( 'Expand', 'seomedseb-auto-mega-menu' )
										: __( 'Collapse', 'seomedseb-auto-mega-menu' ),
									onClick: function ( e ) {
										e.stopPropagation();
										var next = Object.assign( {}, collapsed );
										if ( next[ item.id ] ) {
											delete next[ item.id ];
										} else {
											next[ item.id ] = true;
										}
										setCollapsed( next );
									},
								},
								collapsed[ item.id 
								] ? '▸' : '▾',
								el( 'em', null, row.childCount )
						  )
						: el( 'span', { className: 'mmf-tree__fold mmf-tree__fold--empty' } ),
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-tree__label',
							onClick: function () {
								props.onSelect( item.id );
							},
						},
						// A styled item says so in the list.
						//
						// "Design for this item" is a collapsed section at the
						// foot of the item editor. Nothing was wrong with it
						// except that you had to already know it was there —
						// and a shop owner who does not know it exists cannot
						// discover that an item can be made yellow.
						( function () {
							var top = ( item.style && item.style.top ) || {};
							var bg = top.background || '';
							var fg = top.color || '';

							if ( ! bg && ! fg ) {
								return null;
							}

							return el( 'span', {
								className: 'mmf-tree__swatch',
								style: {
									background: bg || 'transparent',
									color: fg || 'inherit',
									borderColor: bg ? 'transparent' : ( fg || '#ccc' ),
								},
								title: __( 'This item has a design of its own', 'seomedseb-auto-mega-menu' ),
							}, fg && ! bg ? 'A' : '' );
						} )(),

						el(
							'span',
							{ className: 'mmf-tree__name', title: item.label || '' },
							item.label || __( '(untitled)', 'seomedseb-auto-mega-menu' )
						),
						item.megamenu.enabled && el( 'span', { className: 'mmf-tag' }, 'MEGA' ),
						'custom' !== item.source.kind &&
							el( 'span', { className: 'mmf-tag mmf-tag--src' }, item.source.kind )
					),
					el(
						'span',
						{ className: 'mmf-tree__actions' },
						row.depth > 1 &&
							el(
								C.Button,
								{
									size: 'small',
									variant: 'tertiary',
									label: __( 'Outdent', 'seomedseb-auto-mega-menu' ),
									onClick: function () {
										props.onOutdent( item.id );
									},
								},
								'⇤'
							),
						row.depth < 3 &&
							el(
								C.Button,
								{
									size: 'small',
									variant: 'tertiary',
									label: __( 'Indent', 'seomedseb-auto-mega-menu' ),
									onClick: function () {
										props.onIndent( item.id );
									},
								},
								'⇥'
							),
						el(
							C.Button,
							{
								size: 'small',
								variant: 'tertiary',
								label: __( 'Duplicate', 'seomedseb-auto-mega-menu' ),
								onClick: function () {
									props.onDuplicate( item.id );
								},
							},
							'⧉'
						),
						el(
							C.Button,
							{
								size: 'small',
								variant: 'tertiary',
								isDestructive: true,
								onClick: function () {
									props.onRemove( item.id );
								},
							},
							'✕'
						)
					)
				);
			} )
			)
		);
	}

	/* ------------------------------------------------------- settings panel */

	/**
	 * A small block list, reused for the top and bottom of the mobile drawer.
	 */
	function DrawerBlocks( props ) {
		var blocks = props.blocks || [];

		return el(
			'div',
			{ className: 'mmf-drawer-blocks' },
			el( 'p', { className: 'mmf-field__label' }, props.label ),

			blocks.map( function ( block, i ) {
				return el( BlockEditor, {
					key: block.id,
					block: block,
					onChange: function ( nb ) {
						var next = clone( blocks );
						next[ i ] = nb;
						props.onChange( next );
					},
					onRemove: function () {
						props.onChange(
							blocks.filter( function ( b ) {
								return b.id !== block.id;
							} )
						);
					},
				} );
			} ),

			el( C.SelectControl, {
				value: '',
				options: [ { value: '', label: __( '+ Add block…', 'seomedseb-auto-mega-menu' ) } ].concat(
					BLOCK_TYPES
				),
				onChange: function ( type ) {
					if ( ! type ) {
						return;
					}
					var blk = { id: uid( 'blk' ), type: type };
					if ( 'links' === type ) {
						blk.items = [];
					}
					props.onChange( blocks.concat( [ blk ] ) );
				},
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	/**
	 * Settings whose effect only exists below the mobile breakpoint. Changing
	 * one while the preview shows a desktop width looks exactly like a broken
	 * control, because the element it styles is display:none up there.
	 */
	var MOBILE_ONLY = [
		'hamburger.style', 'hamburger.shape', 'hamburger.hover', 'hamburger.halo', 'hamburger.close', 'hamburger.closeAtBurger',
		'hamburger.toggle',
		'mobile.animation', 'mobile.nav', 'mobile.tap', 'mobile.duration',
		'mobile.easing', 'mobile.motion', 'mobile.position', 'mobile.mode',
	];

	function SettingsPanel( props ) {
		var s = props.settings;

		var set = function ( path, value ) {
			if ( MOBILE_ONLY.indexOf( path ) > -1 && props.onNeedsMobile ) {
				props.onNeedsMobile();
			}

			var next = clone( s );
			var parts = path.split( '.' );
			var cur = next;
			for ( var i = 0; i < parts.length - 1; i++ ) {
				if ( ! cur[ parts[ i ] ] || 'object' !== typeof cur[ parts[ i ] ] ) {
					cur[ parts[ i ] ] = {};
				}
				cur = cur[ parts[ i ] ];
			}
			cur[ parts[ parts.length - 1 ] ] = value;
			props.onChange( next );
		};

		return el(
			Fragment,
			null,
			el(
				C.PanelBody,
				{ title: __( 'Behaviour', 'seomedseb-auto-mega-menu' ), initialOpen: true },
				el( C.SelectControl, {
					label: __( 'Opens on', 'seomedseb-auto-mega-menu' ),
					value: s.trigger,
					options: [
						{ value: 'hover', label: __( 'Hover', 'seomedseb-auto-mega-menu' ) },
						{ value: 'click', label: __( 'Click', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'trigger', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.RangeControl, {
					label: __( 'Delay before opening on hover', 'seomedseb-auto-mega-menu' ),
					help: __( 'A short delay stops panels flashing open as the pointer crosses the bar.', 'seomedseb-auto-mega-menu' ),
					value: Number( s.hoverDelay ) || 0,
					min: 0, max: 600, step: 20,
					onChange: function ( v ) {
						set( 'hoverDelay', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.RangeControl, {
					label: __( 'Delay before closing', 'seomedseb-auto-mega-menu' ),
					help: __( 'Time to cross the gap between the bar and the panel without it shutting.', 'seomedseb-auto-mega-menu' ),
					value: Number( s.closeDelay ) || 0,
					min: 0, max: 800, step: 20,
					onChange: function ( v ) {
						set( 'closeDelay', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Underline on the top level', 'seomedseb-auto-mega-menu' ),
					value: s.underline || 'none',
					options: [
						{ value: 'none', label: __( 'None', 'seomedseb-auto-mega-menu' ) },
						{ value: 'hover', label: __( 'On hover', 'seomedseb-auto-mega-menu' ) },
						{ value: 'active', label: __( 'On the current page', 'seomedseb-auto-mega-menu' ) },
						{ value: 'always', label: __( 'Always', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'underline', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.TextControl, {
					label: __( 'Gap between the bar and the panel', 'seomedseb-auto-mega-menu' ),
					help: __( 'A number of pixels. Empty sits flush against the bar.', 'seomedseb-auto-mega-menu' ),
					value: undefined === s.distance || null === s.distance ? '' : String( s.distance ),
					onChange: function ( v ) {
						set( 'distance', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Animation', 'seomedseb-auto-mega-menu' ),
					value: s.animation,
					options: [
						{ value: 'none', label: __( 'None', 'seomedseb-auto-mega-menu' ) },
						{ value: 'fade', label: 'Fade' },
						{ value: 'fade-down', label: 'Fade down' },
						{ value: 'slide-down', label: 'Slide down' },
						{ value: 'slide-out', label: 'Slide out' },
						{ value: 'zoom', label: 'Zoom' },
					],
					onChange: function ( v ) {
						set( 'animation', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.RangeControl, {
					label: __( 'Duration (ms)', 'seomedseb-auto-mega-menu' ),
					help: __( '0 turns the animation off. Otherwise at least 120ms: below that the panel appears to jump rather than open.', 'seomedseb-auto-mega-menu' ),
					min: 0,
					max: 800,
					step: 20,
					value: s.duration,
					onChange: function ( v ) {
						var ms = Number( v );

						if ( ms > 0 && ms < 120 ) {
							ms = 120;
						}

						set( 'duration', ms );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'When the bar is too wide', 'seomedseb-auto-mega-menu' ),
					help: __( 'What happens when there is not room for every item on one line.', 'seomedseb-auto-mega-menu' ),
					value: s.barOverflow || 'wrap',
					options: [
						{ value: 'wrap', label: __( 'Wrap to the next line', 'seomedseb-auto-mega-menu' ) },
						{ value: 'scroll', label: __( 'Scroll horizontally', 'seomedseb-auto-mega-menu' ) },
						{ value: 'none', label: __( 'Nothing (clip)', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'barOverflow', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Load panels', 'seomedseb-auto-mega-menu' ),
					help: __( 'From a separate file, each page gets lighter, and a new category no longer makes a page cache rebuild the site. The page keeps the top items and a plain list of links, so the menu works and is crawled without the file.', 'seomedseb-auto-mega-menu' ),
					value: 'file' === s.panelLoad ? 'file' : 'page',
					options: [
						{ value: 'page', label: __( 'With every page', 'seomedseb-auto-mega-menu' ) },
						{ value: 'file', label: __( 'From a separate file (faster)', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'panelLoad', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.RangeControl, {
					label: __( 'Mobile breakpoint (px)', 'seomedseb-auto-mega-menu' ),
					min: 480,
					max: 1400,
					value: s.breakpoint,
					onChange: function ( v ) {
						set( 'breakpoint', v );
					},
					__nextHasNoMarginBottom: true,
				} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Hamburger & mobile', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el( C.SelectControl, {
					label: __( 'Hamburger shape', 'seomedseb-auto-mega-menu' ),
					help: __( 'What the button looks like before it is pressed. Every icon becomes bars as it opens, so any animation below works with it.', 'seomedseb-auto-mega-menu' ),
					value: ( s.hamburger && s.hamburger.shape ) || 'classic',
					options: [
						{ value: 'classic', label: __( 'Three bars', 'seomedseb-auto-mega-menu' ) },
						{ value: 'two', label: __( 'Two bars', 'seomedseb-auto-mega-menu' ) },
						{ value: 'steps', label: __( 'Staircase — bars step down in length', 'seomedseb-auto-mega-menu' ) },
						{ value: 'short-middle', label: __( 'Short middle bar', 'seomedseb-auto-mega-menu' ) },
						{ value: 'dots', label: __( 'Three dots, stacked', 'seomedseb-auto-mega-menu' ) },
						{ value: 'dots-row', label: __( 'Three dots in a row', 'seomedseb-auto-mega-menu' ) },
						{ value: 'label', label: __( 'Three bars and the word Menu', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'hamburger.shape', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Hamburger animation', 'seomedseb-auto-mega-menu' ),
					help: __( 'What the three bars turn into when the menu opens. Their look — thickness, width, gap, colours, a circle behind — is under Design → Hamburger icon, as is the press effect.', 'seomedseb-auto-mega-menu' ),
					value: s.hamburger.style,
					options: [
						{ value: 'squeeze', label: __( 'Squeeze — the middle turns, the top disappears', 'seomedseb-auto-mega-menu' ) },
						{ value: 'spin', label: __( 'Spin — the whole icon turns into an X', 'seomedseb-auto-mega-menu' ) },
						{ value: 'arrow', label: __( 'Arrow — turns into an arrow', 'seomedseb-auto-mega-menu' ) },
						{ value: 'cross', label: __( 'Cross — straight to an X', 'seomedseb-auto-mega-menu' ) },
						{ value: 'elastic', label: __( 'Elastic — the bars settle into place', 'seomedseb-auto-mega-menu' ) },
						{ value: 'elastic-soft', label: __( 'Elastic, soft — the same path without the bounce', 'seomedseb-auto-mega-menu' ) },
						{ value: 'plus', label: __( 'Plus — turns into a plus/X', 'seomedseb-auto-mega-menu' ) },
						{ value: 'minimal', label: __( 'Minimal — a shorter top bar that lines up as it opens', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'hamburger.style', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'Movement on hover', 'seomedseb-auto-mega-menu' ),
					help: __( 'Only while the menu is closed. Colour alone makes the icon read as a link rather than a button.', 'seomedseb-auto-mega-menu' ),
					value: ( s.hamburger && s.hamburger.hover ) || 'none',
					options: [
						{ value: 'none', label: __( 'None', 'seomedseb-auto-mega-menu' ) },
						{ value: 'nudge', label: __( 'Nudge — the bars shift', 'seomedseb-auto-mega-menu' ) },
						{ value: 'spread', label: __( 'Spread — the gap opens up', 'seomedseb-auto-mega-menu' ) },
						{ value: 'squeeze', label: __( 'Squeeze — the bars draw together', 'seomedseb-auto-mega-menu' ) },
						{ value: 'stagger', label: __( 'Stagger — uneven lengths', 'seomedseb-auto-mega-menu' ) },
						{ value: 'fold', label: __( 'Fold — the middle draws in', 'seomedseb-auto-mega-menu' ) },
						{ value: 'tilt', label: __( 'Tilt — the icon leans', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'hamburger.hover', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'Mobile view', 'seomedseb-auto-mega-menu' ),
					value: s.mobile.mode,
					options: [
						{ value: 'drawer', label: __( 'Drawer (slide-in)', 'seomedseb-auto-mega-menu' ) },
						{ value: 'fullscreen', label: __( 'Full screen', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.mode', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Circle behind the hamburger icon', 'seomedseb-auto-mega-menu' ),
					help: __( 'Folded away at rest; it opens out on hover and stays out while the menu is open. On a phone there is no hover, so the open menu is the only time it shows. Its colour is under Design → Hamburger icon.', 'seomedseb-auto-mega-menu' ),
					checked: !! ( s.hamburger && s.hamburger.halo ),
					onChange: function ( v ) {
						set( 'hamburger.halo', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.ToggleControl, {
					label: __( 'Close button where the hamburger was', 'seomedseb-auto-mega-menu' ),
					help: __( 'The drawer covers the hamburger as it opens, so its own animation is never seen. With this on, the drawer\'s close button lands on the spot the hamburger held, and the change reads as one. It stays put when the hamburger is outside the drawer\'s top row or the move would cover the logo.', 'seomedseb-auto-mega-menu' ),
					checked: false !== ( s.hamburger && s.hamburger.closeAtBurger ),
					onChange: function ( v ) {
						set( 'hamburger.closeAtBurger', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Close button', 'seomedseb-auto-mega-menu' ),
					value: ( s.hamburger && s.hamburger.close ) || 'circle',
					options: [
						{ value: 'circle', label: __( 'Round background', 'seomedseb-auto-mega-menu' ) },
						{ value: 'square', label: __( 'Rounded square', 'seomedseb-auto-mega-menu' ) },
						{ value: 'plain', label: __( 'No background', 'seomedseb-auto-mega-menu' ) },
						{ value: 'outline', label: __( 'With a border', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'hamburger.close', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Arrow on items with children', 'seomedseb-auto-mega-menu' ),
					help: __( 'The button that expands a category in the mobile menu.', 'seomedseb-auto-mega-menu' ),
					value: ( s.hamburger && s.hamburger.toggle ) || 'bare',
					options: [
						{ value: 'bare', label: __( 'Arrow only, no surface', 'seomedseb-auto-mega-menu' ) },
						{ value: 'chevron', label: __( 'Arrow on a surface', 'seomedseb-auto-mega-menu' ) },
						{ value: 'plus', label: __( 'Plus / minus', 'seomedseb-auto-mega-menu' ) },
						{ value: 'circle', label: __( 'Arrow in a circle', 'seomedseb-auto-mega-menu' ) },
						{ value: 'square', label: __( 'Arrow in a square', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'hamburger.toggle', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Opening effect', 'seomedseb-auto-mega-menu' ),
					help: __( 'How the mobile menu comes onto the screen.', 'seomedseb-auto-mega-menu' ),
					value: ( s.mobile && s.mobile.animation ) || 'slide',
					options: [
						{ value: 'slide', label: __( 'Slide — in from the chosen edge', 'seomedseb-auto-mega-menu' ) },
						{ value: 'sheet', label: __( 'Sheet — up from the bottom with rounded corners', 'seomedseb-auto-mega-menu' ) },
						{ value: 'fade', label: __( 'Fade — appears without moving', 'seomedseb-auto-mega-menu' ) },
						{ value: 'scale', label: __( 'Zoom — grows out of the corner', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.animation', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Tapping a category that has children', 'seomedseb-auto-mega-menu' ),
					help: __( 'On a phone the arrow is a small target, and a tap that leaves the page puts the subcategories out of reach.', 'seomedseb-auto-mega-menu' ),
					value: ( s.mobile && s.mobile.tap ) || 'expand',
					options: [
						{ value: 'expand', label: __( 'Expands the child items', 'seomedseb-auto-mega-menu' ) },
						{ value: 'link', label: __( 'Goes to the category (only the arrow expands)', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.tap', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Navigation by level', 'seomedseb-auto-mega-menu' ),
					help: __( 'Hybrid is the pattern large shops use: the first tap opens a screen for that department, and everything inside expands in place.', 'seomedseb-auto-mega-menu' ),
					value: ( s.mobile && s.mobile.nav ) || 'hybrid',
					options: [
						{ value: 'hybrid', label: __( 'Hybrid — level 1 slides in, the rest fold out (recommended)', 'seomedseb-auto-mega-menu' ) },
						{ value: 'accordion', label: __( 'Accordion — everything expands in place', 'seomedseb-auto-mega-menu' ) },
						{ value: 'drill', label: __( 'Drill-down — each level slides in', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.nav', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.RangeControl, {
					label: __( 'Speed (ms)', 'seomedseb-auto-mega-menu' ),
					help: __( 'Higher is calmer: around 260 is quick, 400–500 feels smooth. The hamburger follows unless it has its own speed under Design → Hamburger icon. For the mobile menu only; desktop has its own under Behaviour. 0 turns the animation off; otherwise at least 120, because below that the eye cannot register movement.', 'seomedseb-auto-mega-menu' ),
					min: 0,
					max: 800,
					step: 20,
					value: ( s.mobile && s.mobile.duration ) || 260,
					onChange: function ( v ) {
						var ms = Number( v );

						// The slider used to run from 0 in single steps, so a
						// stray drag could land on 28 ms. That is not a fast
						// animation, it is a snap with a number attached — and
						// nothing about the control said so. Zero still means
						// off, deliberately; anything above it gets enough
						// time to read as movement.
						if ( ms > 0 && ms < 120 ) {
							ms = 120;
						}

						set( 'mobile.duration', ms );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Motion curve', 'seomedseb-auto-mega-menu' ),
					help: __( 'How the movement speeds up and slows down — for the menu and the hamburger alike. Soft starts at full speed and settles, which can feel abrupt, closing in particular. Smooth eases in and out and is the calmest. Springy overshoots and comes back.', 'seomedseb-auto-mega-menu' ),
					value: ( s.mobile && s.mobile.easing ) || 'cubic-bezier(.32,.72,0,1)',
					options: [
						{ value: 'cubic-bezier(.32,.72,0,1)', label: __( 'Soft (recommended)', 'seomedseb-auto-mega-menu' ) },
						{ value: 'cubic-bezier(.65,0,.35,1)', label: __( 'Smooth — gentle at both ends', 'seomedseb-auto-mega-menu' ) },
						{ value: 'ease', label: __( 'Standard', 'seomedseb-auto-mega-menu' ) },
						{ value: 'linear', label: __( 'Even', 'seomedseb-auto-mega-menu' ) },
						{ value: 'cubic-bezier(.68,-.55,.265,1.55)', label: __( 'Springy', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.easing', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Drawer motion', 'seomedseb-auto-mega-menu' ),
					help: __( 'Pro arrives fast and lands softly, leaves in three quarters of the time, and brings the menu items in one after another. The hamburger keeps the motion curve above either way.', 'seomedseb-auto-mega-menu' ),
					value: ( s.mobile && s.mobile.motion ) || 'same',
					options: [
						{ value: 'same', label: __( 'Same curve both ways', 'seomedseb-auto-mega-menu' ) },
						{ value: 'pro', label: __( 'Pro — fast in, soft landing, quicker out', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.motion', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.SelectControl, {
					label: __( 'Comes in from', 'seomedseb-auto-mega-menu' ),
					help: __( 'Width and height are set under Design → Mobile menu.', 'seomedseb-auto-mega-menu' ),
					value: s.mobile.position,
					options: [
						{ value: 'right', label: __( 'Right', 'seomedseb-auto-mega-menu' ) },
						{ value: 'left', label: __( 'Left', 'seomedseb-auto-mega-menu' ) },
						{ value: 'top', label: __( 'Top', 'seomedseb-auto-mega-menu' ) },
						{ value: 'bottom', label: __( 'Bottom', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'mobile.position', v );
					},
					__nextHasNoMarginBottom: true,
				} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Arrow / indicator', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el( C.SelectControl, {
					label: __( 'Default arrow', 'seomedseb-auto-mega-menu' ),
					value: s.caret,
					options: Object.keys( window.SEOMAUMEAdmin.carets || {} ).map( function ( k ) {
						return { value: k, label: window.SEOMAUMEAdmin.carets[ k ] };
					} ),
					onChange: function ( v ) {
						set( 'caret', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				'custom' === s.caret &&
					el( C.TextareaControl, {
						label: __( 'Custom SVG icon', 'seomedseb-auto-mega-menu' ),
						help: __( 'Paste <svg>…</svg>. Use fill=\"currentColor\" so the colour can be controlled.', 'seomedseb-auto-mega-menu' ),
						rows: 4,
						value: s.caretSvg || '',
						onChange: function ( v ) {
							set( 'caretSvg', v );
						},
						__nextHasNoMarginBottom: true,
					} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Images', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el( C.ToggleControl, {
					label: __( 'Show images in the menu', 'seomedseb-auto-mega-menu' ),
					checked: !! ( s.images && s.images.enabled ),
					onChange: function ( v ) {
						set( 'images.enabled', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'Images in a panel', 'seomedseb-auto-mega-menu' ),
					help: __( 'The house style for every group, which any single group can override in its own heading. A heading takes its image from the category it links to, or from the first category in the group when it links nowhere.', 'seomedseb-auto-mega-menu' ),
					value: ( s.images && s.images.placement ) || 'links',
					options: [
						{ value: 'links', label: __( 'On each category', 'seomedseb-auto-mega-menu' ) },
						{ value: 'headings', label: __( 'On the group headings only', 'seomedseb-auto-mega-menu' ) },
						{ value: 'both', label: __( 'On both', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'images.placement', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'Default image size', 'seomedseb-auto-mega-menu' ),
					help: __( 'Every image is served with srcset, so high resolution screens get the sharp file.', 'seomedseb-auto-mega-menu' ),
					value: s.images ? s.images.defaultSize : 'medium',
					options: window.SEOMAUMEAdmin.imageSizes || [],
					onChange: function ( v ) {
						set( 'images.defaultSize', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.ToggleControl, {
					label: __( 'Load images only as they are needed', 'seomedseb-auto-mega-menu' ),
					help: __( 'A menu with many images costs less on arrival. Turn it off if images flash in late.', 'seomedseb-auto-mega-menu' ),
					checked: !! ( s.images && s.images.lazy ),
					onChange: function ( v ) {
						set( 'images.lazy', v );
					},
					__nextHasNoMarginBottom: true,
				} ),

				el( C.ToggleControl, {
					label: __( 'Inline SVG so logos can be coloured', 'seomedseb-auto-mega-menu' ),
					checked: !! ( s.images && s.images.inlineSvg ),
					onChange: function ( v ) {
						set( 'images.inlineSvg', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.SelectControl, {
					label: __( 'Hover effect on images', 'seomedseb-auto-mega-menu' ),
					value: s.imageHover,
					options: [
						{ value: 'none', label: __( 'None', 'seomedseb-auto-mega-menu' ) },
						{ value: 'zoom', label: __( 'Zoom', 'seomedseb-auto-mega-menu' ) },
						{ value: 'lift', label: __( 'Lift', 'seomedseb-auto-mega-menu' ) },
					],
					onChange: function ( v ) {
						set( 'imageHover', v );
					},
					__nextHasNoMarginBottom: true,
				} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Content in the mobile menu', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el(
					'p',
					{ className: 'mmf-hint' },
					__( 'Blocks shown at the top and bottom of the mobile drawer: banner, logo, buttons, search.', 'seomedseb-auto-mega-menu' )
				),
				el( DrawerBlocks, {
					label: __( 'Top', 'seomedseb-auto-mega-menu' ),
					blocks: ( s.mobile && s.mobile.header ) || [],
					onChange: function ( blocks ) {
						set( 'mobile.header', blocks );
					},
				} ),
				el( DrawerBlocks, {
					label: __( 'Bottom', 'seomedseb-auto-mega-menu' ),
					blocks: ( s.mobile && s.mobile.footer ) || [],
					onChange: function ( blocks ) {
						set( 'mobile.footer', blocks );
					},
				} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Breakpoints', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el(
					'p',
					{ className: 'mmf-hint' },
					__( 'The defaults match Elementor and Breakdance, so the menu changes at the same moment as the rest of the page.', 'seomedseb-auto-mega-menu' )
				),
				Object.keys( window.SEOMAUMEAdmin.breakpointDefaults || {} ).map( function ( key ) {
					return el( C.TextControl, {
						key: key,
						type: 'number',
						label: ( window.SEOMAUMEAdmin.devices[ key ] || {} ).label || key,
						value: ( s.breakpoints && s.breakpoints[ key ] ) || window.SEOMAUMEAdmin.breakpointDefaults[ key ],
						onChange: function ( v ) {
							set( 'breakpoints.' + key, parseInt( v, 10 ) || 0 );
						},
						__nextHasNoMarginBottom: true,
					} );
				} )
			),

			el(
				C.PanelBody,
				{ title: __( 'Uninstall', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el( UninstallOption, null )
			),

			el(
				C.PanelBody,
				{ title: __( 'SEO', 'seomedseb-auto-mega-menu' ), initialOpen: false },
				el(
					'p',
					{ className: 'mmf-hint mmf-hint--warn' },
					__( 'The menu is rendered as one DOM tree, not once for desktop and once for mobile, so each page carries half the links most other mega menu plugins add.', 'seomedseb-auto-mega-menu' )
				),
				el( C.ToggleControl, {
					label: __( 'nofollow on every menu link', 'seomedseb-auto-mega-menu' ),
					help: __( 'Not advised. nofollow on internal links does not preserve link value; it loses it altogether.', 'seomedseb-auto-mega-menu' ),
					checked: !! ( s.seo && s.seo.nofollowAll ),
					onChange: function ( v ) {
						set( 'seo.nofollowAll', v );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( C.TextControl, {
					label: __( 'aria-label for the menu', 'seomedseb-auto-mega-menu' ),
					value: ( s.seo && s.seo.ariaLabel ) || '',
					onChange: function ( v ) {
						set( 'seo.ariaLabel', v );
					},
					__nextHasNoMarginBottom: true,
				} )
			)
		);
	}

	/**
	 * Whether deleting the plugin should also delete its data.
	 *
	 * Off by default: removing a plugin to try something else should never
	 * silently destroy the menus.
	 */
	function UninstallOption() {
		var onState = useState( null );
		var on = onState[ 0 ];
		var setOn = onState[ 1 ];

		useEffect( function () {
			apiFetch( { path: '/seomaume/v1/options' } )
				.then( function ( r ) {
					setOn( !! r.deleteDataOnUninstall );
				} )
				.catch( function () {
					setOn( false );
				} );
		}, [] );

		if ( null === on ) {
			return el( C.Spinner, null );
		}

		return el(
			Fragment,
			null,
			el( C.ToggleControl, {
				label: __( 'Delete all data when the plugin is uninstalled', 'seomedseb-auto-mega-menu' ),
				help: __( 'Turned off, your menus stay, so you can reinstall without losing anything.', 'seomedseb-auto-mega-menu' ),
				checked: on,
				onChange: function ( v ) {
					setOn( v );
					apiFetch( {
						path: '/seomaume/v1/options',
						method: 'POST',
						data: { deleteDataOnUninstall: v },
					} );
				},
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	/* -------------------------------------------------------------- the app */

	function App() {
		var menusState = useState( [] );
		var menus = menusState[ 0 ];
		var setMenus = menusState[ 1 ];

		var currentState = useState( 0 );
		var current = currentState[ 0 ];
		var setCurrent = currentState[ 1 ];

		var dataState = useState( null );
		var data = dataState[ 0 ];
		var setData = dataState[ 1 ];

		var selState = useState( null );
		var selected = selState[ 0 ];
		var setSelected = selState[ 1 ];

		var savingState = useState( false );
		var saving = savingState[ 0 ];
		var setSaving = savingState[ 1 ];

		var previewState = useState( '' );
		var preview = previewState[ 0 ];
		var setPreview = previewState[ 1 ];

		// Unsaved-changes tracking. Losing an hour of work to a stray tab close
		// is not an acceptable way for this screen to behave.
		var dirtyState = useState( false );
		var dirty = dirtyState[ 0 ];
		var setDirty = dirtyState[ 1 ];

		// A deletion removes a whole branch instantly, so it needs a way back.
		var undoState = useState( null );
		var undo = undoState[ 0 ];
		var setUndo = undoState[ 1 ];

		// Which width the preview is showing. Held here so a mobile-only
		// setting can move it to where its effect is actually visible.
		var deviceState = useState( 'desktop' );
		var previewDevice = deviceState[ 0 ];
		var setPreviewDevice = deviceState[ 1 ];

		useEffect(
			function () {
				var warn = function ( e ) {
					if ( ! dirty ) {
						return undefined;
					}
					e.preventDefault();
					e.returnValue = '';
					return '';
				};

				window.addEventListener( 'beforeunload', warn );

				return function () {
					window.removeEventListener( 'beforeunload', warn );
				};
			},
			[ dirty ]
		);

		useEffect( function () {
			apiFetch( { path: '/seomaume/v1/menus' } ).then( function ( r ) {
				setMenus( r );
				if ( r.length ) {
					setCurrent( r[ 0 ].id );
				}
			} );
		}, [] );

		useEffect(
			function () {
				if ( ! current ) {
					return;
				}
				apiFetch( { path: '/seomaume/v1/menus/' + current } ).then( setData );
			},
			[ current ]
		);

		var refreshPreview = useCallback(
			function ( d ) {
				if ( ! d ) {
					return;
				}
				apiFetch( {
					path: '/seomaume/v1/preview/' + d.id,
					method: 'POST',
					data: { settings: d.settings, items: d.items },
				} ).then( function ( r ) {
					setPreview( Object.assign( {}, r, { stamp: Date.now() } ) );
				} );
			},
			[]
		);

		useEffect(
			function () {
				var t = setTimeout( function () {
					refreshPreview( data );
				}, 450 );
				return function () {
					clearTimeout( t );
				};
			},
			[ data ]
		);

		var update = function ( patch ) {
			setDirty( true );
			setData( Object.assign( {}, data, patch ) );
		};

		var save = function () {
			setSaving( true );
			apiFetch( {
				path: '/seomaume/v1/menus/' + data.id,
				method: 'POST',
				data: data,
			} )
				.then( function ( r ) {
					setData( r );
					setDirty( false );
					setSaving( false );
				} )
				.catch( function () {
					setSaving( false );
				} );
		};

		if ( ! menus.length ) {
			return el(
				C.Card,
				null,
				el(
					C.CardBody,
					null,
					el( 'h2', null, __( 'Create your first mega menu', 'seomedseb-auto-mega-menu' ) ),
					el( CreateForm, { onCreated: function ( m ) {
						setMenus( [ { id: m.id, title: m.title } ] );
						setCurrent( m.id );
					} } )
				)
			);
		}

		if ( ! data ) {
			return el( C.Spinner, null );
		}

		var selectedItem = selected ? findItem( data.items, selected ) : null;

		return el(
			'div',
			{ className: 'mmf-app' },

			el(
				'div',
				{ className: 'mmf-app__bar' },
				el( C.SelectControl, {
					value: current,
					options: menus.map( function ( m ) {
						return { value: m.id, label: m.title };
					} ),
					onChange: function ( v ) {
						setCurrent( parseInt( v, 10 ) );
						setSelected( null );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el(
					'button',
					{
						type: 'button',
						className: 'mmf-shortcode',
						title: __( 'Click to copy', 'seomedseb-auto-mega-menu' ),
						onClick: function ( e ) {
							var code = data.shortcode || '[auto_mega_menu id="' + data.id + '"]';
							navigator.clipboard && navigator.clipboard.writeText( code );
							e.currentTarget.classList.add( 'is-copied' );
						},
					},
					data.shortcode || '[auto_mega_menu id="' + data.id + '"]'
				),
				el( Portability, { menuId: data.id, title: data.title, onImported: function ( fresh ) {
					setMenus( menus.concat( [ { id: fresh.id, title: fresh.title } ] ) );
					setCurrent( fresh.id );
					setData( fresh );
				} } ),

				el( Locations, { menuId: data.id } ),

				dirty &&
					el(
						'span',
						{ className: 'mmf-dirty' },
						__( 'Unsaved changes', 'seomedseb-auto-mega-menu' )
					),

				el(
					C.Button,
					{
						variant: 'primary',
						isBusy: saving,
						onClick: save,
						disabled: ! dirty && ! saving,
					},
					saving
						? __( 'Saving…', 'seomedseb-auto-mega-menu' )
						: dirty
						? __( 'Save menu', 'seomedseb-auto-mega-menu' )
						: __( 'Saved', 'seomedseb-auto-mega-menu' )
				)
			),

			undo &&
				el(
					'div',
					{ className: 'mmf-undo' },
					el(
						'span',
						null,
						/* translators: 1: item label, 2: number of items removed */
						__( 'Deleted', 'seomedseb-auto-mega-menu' ) +
							' “' + undo.label + '”' +
							( undo.count > 1
								? ' ' + __( 'with', 'seomedseb-auto-mega-menu' ) + ' ' + ( undo.count - 1 ) + ' ' + __( 'child items', 'seomedseb-auto-mega-menu' )
								: '' )
					),
					el(
						C.Button,
						{
							variant: 'link',
							onClick: function () {
								update( { items: undo.items } );
								setUndo( null );
							},
						},
						__( 'Undo', 'seomedseb-auto-mega-menu' )
					),
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-undo__dismiss',
							onClick: function () {
								setUndo( null );
							},
							'aria-label': __( 'Close', 'seomedseb-auto-mega-menu' ),
						},
						'✕'
					)
				),

			el(
				'div',
				{ className: 'mmf-app__grid' },

				el(
					'div',
					{ className: 'mmf-app__tree' },
					el(
						'div',
						{ className: 'mmf-tree__actions-top' },
						el( 'h2', null, __( 'Menu items', 'seomedseb-auto-mega-menu' ) ),
						el( BulkImport, {
							onImport: function ( items ) {
								update( { items: data.items.concat( items ) } );
							},
						} ),
						el( ApplyAll, {
							menuId: data.id,
							onApplied: function ( fresh ) {
								setData( fresh );
							},
						} ),
						el(
							C.Button,
							{
								variant: 'tertiary',
								onClick: function () {
									var it = newItem();
									update( { items: data.items.concat( [ it ] ) } );
									setSelected( it.id );
								},
							},
							__( '+ Add item', 'seomedseb-auto-mega-menu' )
						)
					),
					el( Tree, {
						items: data.items,
						selected: selected,
						onSelect: setSelected,
						onRemove: function ( id ) {
							var doomed = findItem( data.items, id );
							var before = clone( data.items );

							setUndo( {
								label: doomed ? doomed.label : __( 'item', 'seomedseb-auto-mega-menu' ),
								count: doomed ? 1 + countDescendants( doomed ) : 1,
								items: before,
							} );

							update( { items: removeItem( data.items, id ) } );

							if ( selected === id ) {
								setSelected( null );
							}
						},
						onDuplicate: function ( id ) {
							var original = findItem( data.items, id );

							if ( ! original ) {
								return;
							}

							var copy = duplicateItem( original );
							copy.label = ( original.label || '' ) + ' (kopi)';

							update( { items: insertAfter( data.items, id, copy ) } );
							setSelected( copy.id );
						},
						onIndent: function ( id ) {
							update( { items: indent( data.items, id ) } );
						},
						onOutdent: function ( id ) {
							update( { items: outdent( data.items, id ) } );
						},
						onMove: function ( dragId, overId ) {
							update( { items: moveBefore( data.items, dragId, overId ) } );
						},
					} ),
				),

				el(
					'div',
					{ className: 'mmf-app__editor' },
					selectedItem
						? el( ItemEditor, {
								item: selectedItem,
								onChange: function ( next ) {
									update( {
										items: mutate( data.items, selectedItem.id, function () {
											return next;
										} ),
									} );
								},
						  } )
						: el(
								'p',
								{ className: 'mmf-hint' },
								__( 'Choose a menu item on the left to edit it.', 'seomedseb-auto-mega-menu' )
						  )
				),

				el(
					'div',
					{ className: 'mmf-app__settings' },
					el(
						C.TabPanel,
						{
							className: 'mmf-tabs',
							tabs: [
								{ name: 'design', title: __( 'Design', 'seomedseb-auto-mega-menu' ) },
								{ name: 'behaviour', title: __( 'Settings', 'seomedseb-auto-mega-menu' ) },
							],
						},
						function ( tab ) {
							if ( 'behaviour' === tab.name ) {
								return el( SettingsPanel, {
									settings: data.settings,
									onNeedsMobile: function () {
										if ( 'mobile' !== previewDevice ) {
											setPreviewDevice( 'mobile' );
										}
									},
									onChange: function ( s ) {
										update( { settings: s } );
									},
								} );
							}

							return el( window.MMFStyle.StylePanel, {
								settings: data.settings,
								onChange: function ( s ) {
									update( { settings: s } );
								},
							} );
						}
					)
				)
			),

			el( Preview, {
				preview: preview,
				stamp: preview && preview.stamp,
				menuId: data.id,
				device: previewDevice,
				onDevice: setPreviewDevice,
			} )
		);
	}

	/**
	 * Live preview.
	 *
	 * The markup is rendered by the same PHP that runs on the front end, then
	 * dropped into an iframe sized to the chosen breakpoint. An iframe rather
	 * than a div, because the menu's media queries have to react to the
	 * preview width, not the admin window's width.
	 */
	/**
	 * Live preview.
	 *
	 * The frame loads a genuine front-end request, so the theme's stylesheets,
	 * fonts and global styles apply exactly as they do for a visitor. Anything
	 * left on "inherit" therefore looks the same here as on the site.
	 *
	 * The frame is also given real device dimensions and then scaled down
	 * visually, rather than being squeezed. That keeps vh units, media queries
	 * and the panel's viewport height cap honest.
	 */
	function Preview( props ) {
		var deviceState = useState( 'desktop' );
		var device = props.device || deviceState[ 0 ];
		var setDevice = function ( next ) {
			deviceState[ 1 ]( next );

			if ( props.onDevice ) {
				props.onDevice( next );
			}
		};

		var heightState = useState( 320 );
		var contentHeight = heightState[ 0 ];
		var setContentHeight = heightState[ 1 ];

		var stageState = useState( 0 );
		var stageWidth = stageState[ 0 ];
		var setStageWidth = stageState[ 1 ];

		// Two frames, one in front and one behind. A change loads the new page
		// into the one behind and swaps them once it has finished, so the
		// preview never shows a page half-built.
		//
		// With one frame every change reloaded the shop's whole front page in
		// view: a white flash, images arriving again, the menu starting over.
		// In the mobile preview, where the menu moves itself into the right
		// header as it boots, that read as popping and flickering on every
		// keystroke.
		var frameA = useRef( null );
		var frameB = useRef( null );
		var frontState = useState( 0 );
		var front = frontState[ 0 ];
		var setFront = frontState[ 1 ];
		var stageRef = useRef( null );

		var bp = window.SEOMAUMEAdmin.breakpointDefaults || {};

		// Real viewport sizes, not container widths.
		var devices = [
			{ key: 'desktop', label: __( 'Desktop', 'seomedseb-auto-mega-menu' ), w: 1440, h: 900 },
			{ key: 'laptop', label: __( 'Laptop', 'seomedseb-auto-mega-menu' ), w: bp.laptop || 1366, h: 768 },
			{ key: 'tabletLandscape', label: __( 'Tablet landscape', 'seomedseb-auto-mega-menu' ), w: bp.tabletLandscape || 1200, h: 800 },
			{ key: 'tablet', label: __( 'Tablet', 'seomedseb-auto-mega-menu' ), w: bp.tablet || 1024, h: 1024 },
			{ key: 'mobileLandscape', label: __( 'Mobile landscape', 'seomedseb-auto-mega-menu' ), w: bp.mobileLandscape || 880, h: 500 },
			{ key: 'mobile', label: __( 'Mobile', 'seomedseb-auto-mega-menu' ), w: bp.mobile || 767, h: 844 },
		];

		var active = devices.filter( function ( d ) {
			return d.key === device;
		} )[ 0 ] || devices[ 0 ];

		// Measure the space available so the frame can be scaled to fit.
		useEffect( function () {
			var measure = function () {
				if ( stageRef.current ) {
					setStageWidth( stageRef.current.clientWidth );
				}
			};

			measure();
			window.addEventListener( 'resize', measure );

			return function () {
				window.removeEventListener( 'resize', measure );
			};
		}, [] );

		// A frame that was off screen while the device changed may still be
		// throttled; ask it to re-measure the moment it becomes visible.
		useEffect( function () {
			var frames = [ frameA.current, frameB.current ].filter( Boolean );

			if ( ! frames.length || ! ( 'IntersectionObserver' in window ) ) {
				return;
			}

			var io = new IntersectionObserver( function ( entries ) {
				if ( ! entries.some( function ( en ) {
					return en.isIntersecting;
				} ) ) {
					return;
				}

				frames.forEach( function ( frame ) {
					try {
						var win = frame.contentWindow;

						if ( win && win.mmfSync ) {
							win.mmfSync();
						}
					} catch ( e ) {}
				} );
			}, { threshold: 0.05 } );

			frames.forEach( function ( frame ) {
				io.observe( frame );
			} );

			return function () {
				io.disconnect();
			};
		}, [] );

		// The preview page reports how tall the menu actually is.
		useEffect( function () {
			var onMessage = function ( e ) {
				if ( e.data && e.data.ammPreviewHeight ) {
					setContentHeight( Math.max( 240, e.data.ammPreviewHeight + 40 ) );
				}
			};

			window.addEventListener( 'message', onMessage );

			return function () {
				window.removeEventListener( 'message', onMessage );
			};
		}, [] );

		// Reload the frame whenever the builder state has been pushed to the
		// draft, which is what props.preview.url changing signals.
		useEffect(
			function () {
				var visible = 0 === front ? frameA.current : frameB.current;
				var behind = 0 === front ? frameB.current : frameA.current;

				if ( ! visible || ! behind || ! props.preview || ! props.preview.url ) {
					return;
				}

				// The device is part of the URL so switching it reloads the
				// frame. Chrome throttles rendering in an iframe that is off
				// screen — ResizeObserver and resize events stop firing
				// entirely — so a frame that merely changes size can be left
				// showing the previous breakpoint. A reload always boots at
				// the right width.
				var url =
					props.preview.url +
					'&seomaume_device=' + encodeURIComponent( device ) +
					'&t=' + Date.now();

				// The first page goes straight into the frame in front; there
				// is nothing on screen yet to protect.
				if ( ! visible.getAttribute( 'src' ) ) {
					visible.src = url;
					return;
				}

				var done = false;
				var swap = function () {
					if ( done ) {
						return;
					}

					done = true;
					behind.removeEventListener( 'load', swap );
					setFront( 0 === front ? 1 : 0 );
				};

				behind.addEventListener( 'load', swap );
				behind.src = url;

				// A newer change supersedes this one: stop waiting for it.
				return function () {
					behind.removeEventListener( 'load', swap );
				};
			},
			[ props.preview && props.preview.url, props.stamp, device ]
		);

		var scale = stageWidth && stageWidth < active.w ? stageWidth / active.w : 1;

		// The frame keeps the full device height, because vh units and the
		// panel's viewport cap are measured against it. Shortening the frame
		// would quietly change what the preview shows. Instead the frame stays
		// 900px tall and the window onto it is cropped to the menu.
		var frameHeight = active.h;
		var visibleHeight = Math.min( active.h, Math.max( contentHeight, 240 ) );

		return el(
			'div',
			{ className: 'mmf-app__preview' },

			el(
				'div',
				{ className: 'mmf-preview__bar' },
				el(
					'div',
					null,
					el( 'strong', null, __( 'Live preview', 'seomedseb-auto-mega-menu' ) ),
					el(
						'span',
						{ className: 'mmf-preview__note' },
						__( 'Your real front page with your theme: what you see here is what a visitor sees.', 'seomedseb-auto-mega-menu' )
					)
				),
				el(
					'div',
					{ className: 'mmf-preview__sizes' },
					devices.map( function ( d ) {
						return el(
							'button',
							{
								key: d.key,
								type: 'button',
								className:
									'mmf-preview__size' + ( device === d.key ? ' is-active' : '' ),
								onClick: function () {
									setDevice( d.key );
								},
							},
							d.label,
							el( 'em', null, d.w + '×' + d.h )
						);
					} )
				)
			),

			el(
				'div',
				{ className: 'mmf-preview__stage', ref: stageRef },
				el(
					'div',
					{
						className: 'mmf-preview__crop',
						style: { height: Math.round( visibleHeight * scale ) + 'px' },
					},
					el(
						'div',
						{
							className: 'mmf-preview__scaler',
							style: {
								width: active.w + 'px',
								height: visibleHeight + 'px',
								transform: 'scale(' + scale + ')',
							},
						},
						[ frameA, frameB ].map( function ( ref, i ) {
							return el( 'iframe', {
								key: i,
								ref: ref,
								className: 'mmf-preview__frame' + ( i === front ? ' is-front' : '' ),
								title: __( 'Preview', 'seomedseb-auto-mega-menu' ),
								'aria-hidden': i === front ? undefined : 'true',
								tabIndex: i === front ? undefined : -1,
								scrolling: 'no',
								style: { width: active.w + 'px', height: frameHeight + 'px' },
							} );
						} )
					)
				)
			),

			el(
				'p',
				{ className: 'mmf-hint' },
				scale < 1
					? __( 'Shown in', 'seomedseb-auto-mega-menu' ) +
					  ' ' +
					  Math.round( scale * 100 ) +
					  '% ' +
					  __( 'of', 'seomedseb-auto-mega-menu' ) +
					  ' ' +
					  active.w +
					  '×' +
					  active.h +
					  'px. ' +
					  __( 'Hover or click to open the panels.', 'seomedseb-auto-mega-menu' )
					: __( 'Hover or click to open the panels.', 'seomedseb-auto-mega-menu' )
			)
		);
	}

	/**
	 * Export and import.
	 *
	 * Sources travel by slug as well as id, so a menu moved to another shop
	 * reattaches to the matching categories instead of to whatever happens to
	 * share the same database id.
	 */
	function Portability( props ) {
		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];

		var noteState = useState( '' );
		var note = noteState[ 0 ];
		var setNote = noteState[ 1 ];

		var fileRef = useRef( null );

		var doExport = function () {
			setBusy( true );
			apiFetch( { path: '/seomaume/v1/menus/' + props.menuId + '/export' } )
				.then( function ( json ) {
					var blob = new window.Blob( [ JSON.stringify( json, null, 2 ) ], {
						type: 'application/json',
					} );
					var url = window.URL.createObjectURL( blob );
					var a = document.createElement( 'a' );
					a.href = url;
					a.download =
						'seomedseb-auto-mega-menu-' +
						( props.title || 'menu' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ) +
						'.json';
					document.body.appendChild( a );
					a.click();
					document.body.removeChild( a );
					window.URL.revokeObjectURL( url );
					setBusy( false );
				} )
				.catch( function () {
					setBusy( false );
				} );
		};

		var doImport = function ( file ) {
			var reader = new window.FileReader();

			reader.onload = function () {
				var parsed;

				try {
					parsed = JSON.parse( reader.result );
				} catch ( e ) {
					setNote( __( 'That file could not be read as JSON.', 'seomedseb-auto-mega-menu' ) );
					return;
				}

				setBusy( true );
				apiFetch( { path: '/seomaume/v1/import', method: 'POST', data: parsed } )
					.then( function ( fresh ) {
						setBusy( false );
						setNote(
							fresh.missing
								? fresh.missing + ' ' + __( 'items found no matching category here.', 'seomedseb-auto-mega-menu' )
								: __( 'Imported.', 'seomedseb-auto-mega-menu' )
						);
						props.onImported( fresh );
					} )
					.catch( function ( err ) {
						setBusy( false );
						setNote( ( err && err.message ) || __( 'Import failed.', 'seomedseb-auto-mega-menu' ) );
					} );
			};

			reader.readAsText( file );
		};

		return el(
			C.Dropdown,
			{
				position: 'bottom left',
				renderToggle: function ( toggle ) {
					return el(
						C.Button,
						{ variant: 'tertiary', onClick: toggle.onToggle, isBusy: busy },
						__( 'Move menu', 'seomedseb-auto-mega-menu' )
					);
				},
				renderContent: function () {
					return el(
						'div',
						{ className: 'mmf-portability' },
						el(
							'p',
							{ className: 'mmf-hint' },
							__( 'Take the menu to another site. Categories are found again by their slug.', 'seomedseb-auto-mega-menu' )
						),
						el(
							C.Button,
							{ variant: 'secondary', onClick: doExport },
							__( 'Export as a file', 'seomedseb-auto-mega-menu' )
						),
						el(
							C.Button,
							{
								variant: 'secondary',
								onClick: function () {
									if ( fileRef.current ) {
										fileRef.current.click();
									}
								},
							},
							__( 'Import from a file', 'seomedseb-auto-mega-menu' )
						),
						el( 'input', {
							ref: fileRef,
							type: 'file',
							accept: 'application/json,.json',
							style: { display: 'none' },
							onChange: function ( e ) {
								if ( e.target.files && e.target.files[ 0 ] ) {
									doImport( e.target.files[ 0 ] );
								}
							},
						} ),
						note && el( 'p', { className: 'mmf-hint mmf-hint--warn' }, note )
					);
				},
			}
		);
	}

	/**
	 * Assign a menu to one of the theme's registered menu locations, so it can
	 * replace the theme's own navigation without a shortcode.
	 */
	function Locations( props ) {
		var dataState = useState( null );
		var info = dataState[ 0 ];
		var setInfo = dataState[ 1 ];

		var savedState = useState( false );
		var saved = savedState[ 0 ];
		var setSaved = savedState[ 1 ];

		useEffect( function () {
			apiFetch( { path: '/seomaume/v1/locations' } )
				.then( setInfo )
				.catch( function () {} );
		}, [] );

		if ( ! info ) {
			return null;
		}

		var assign = function ( slug, menuId ) {
			var next = Object.assign( {}, info.assigned );

			if ( menuId ) {
				next[ slug ] = parseInt( menuId, 10 );
			} else {
				delete next[ slug ];
			}

			setInfo( Object.assign( {}, info, { assigned: next } ) );

			apiFetch( {
				path: '/seomaume/v1/locations',
				method: 'POST',
				data: { assigned: next },
			} ).then( function () {
				setSaved( true );
				setTimeout( function () {
					setSaved( false );
				}, 1500 );
			} );
		};

		return el(
			C.Dropdown,
			{
				position: 'bottom left',
				renderToggle: function ( toggle ) {
					return el(
						C.Button,
						{ variant: 'tertiary', onClick: toggle.onToggle },
						__( 'Position', 'seomedseb-auto-mega-menu' )
					);
				},
				renderContent: function () {
					return el(
						'div',
						{ className: 'mmf-portability' },
						el(
							'p',
							{ className: 'mmf-hint' },
							__( 'Let this menu take over one of the theme\'s menu locations, so you do not need the shortcode.', 'seomedseb-auto-mega-menu' )
						),

						! info.locations.length &&
							el(
								'p',
								{ className: 'mmf-hint mmf-hint--warn' },
								__( 'The theme has no registered menu locations. Use the shortcode instead.', 'seomedseb-auto-mega-menu' )
							),

						info.locations.map( function ( loc ) {
							return el(
								'label',
								{ key: loc.slug, className: 'mmf-loc' },
								el( 'span', null, loc.label ),
								el(
									'select',
									{
										value: info.assigned[ loc.slug ] || '',
										onChange: function ( e ) {
											assign( loc.slug, e.target.value );
										},
									},
									el( 'option', { value: '' }, __( 'The theme\'s own menu', 'seomedseb-auto-mega-menu' ) ),
									el(
										'option',
										{ value: props.menuId },
										__( 'This mega menu', 'seomedseb-auto-mega-menu' )
									)
								)
							);
						} ),

						saved && el( 'p', { className: 'mmf-hint mmf-hint--auto' }, __( 'Saved.', 'seomedseb-auto-mega-menu' ) )
					);
				},
			}
		);
	}

	/* ------------------------------------------------------ tree operations */

	function detach( items, id ) {
		var found = null;

		function walk( list ) {
			var out = [];
			list.forEach( function ( i ) {
				if ( i.id === id ) {
					found = clone( i );
					return;
				}
				var copy = Object.assign( {}, i );
				if ( copy.children && copy.children.length ) {
					copy.children = walk( copy.children );
				}
				out.push( copy );
			} );
			return out;
		}

		var rest = walk( items );
		return { rest: rest, item: found };
	}

	function insertAt( items, targetId, item, asChild ) {
		var out = [];
		items.forEach( function ( i ) {
			if ( i.id === targetId ) {
				if ( asChild ) {
					var copy = Object.assign( {}, i );
					copy.children = ( copy.children || [] ).concat( [ item ] );
					out.push( copy );
					return;
				}
				out.push( item );
				out.push( i );
				return;
			}
			var c = Object.assign( {}, i );
			if ( c.children && c.children.length ) {
				c.children = insertAt( c.children, targetId, item, asChild );
			}
			out.push( c );
		} );
		return out;
	}

	function moveBefore( items, dragId, overId ) {
		var d = detach( items, dragId );
		if ( ! d.item ) {
			return items;
		}
		return insertAt( d.rest, overId, d.item, false );
	}

	function indent( items, id ) {
		// Make the item a child of its previous sibling.
		function walk( list ) {
			var out = [];
			for ( var i = 0; i < list.length; i++ ) {
				var cur = Object.assign( {}, list[ i ] );
				if ( cur.id === id && i > 0 ) {
					var prev = out[ out.length - 1 ];
					prev.children = ( prev.children || [] ).concat( [ cur ] );
					continue;
				}
				if ( cur.children && cur.children.length ) {
					cur.children = walk( cur.children );
				}
				out.push( cur );
			}
			return out;
		}
		return walk( items );
	}

	function outdent( items, id ) {
		// Move the item out of its parent and place it right after the parent.
		function walk( list ) {
			var out = [];

			for ( var i = 0; i < list.length; i++ ) {
				var cur = Object.assign( {}, list[ i ] );
				var kids = cur.children || [];
				var idx = -1;

				for ( var j = 0; j < kids.length; j++ ) {
					if ( kids[ j ].id === id ) {
						idx = j;
						break;
					}
				}

				if ( idx > -1 ) {
					var moved = clone( kids[ idx ] );
					cur.children = kids.filter( function ( c ) {
						return c.id !== id;
					} );
					out.push( cur );
					out.push( moved );
					continue;
				}

				if ( kids.length ) {
					cur.children = walk( kids );
				}

				out.push( cur );
			}

			return out;
		}

		return walk( items );
	}

	/* ----------------------------------------------------- bulk import tool */

	/**
	 * Apply the same panel settings to every top-level item.
	 *
	 * Mega panels belong on all of them; clicking through one at a time was
	 * busywork the plugin should never have asked for.
	 */
	function ApplyAll( props ) {
		var openState = useState( false );
		var open = openState[ 0 ];
		var setOpen = openState[ 1 ];

		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];

		var cfgState = useState( {
			enabled: true,
			width: 'full',
			layout: 'grid',
			columns: 4,
			childLimit: 8,
			linkImages: true,
			showImages: false,
			showCount: false,
			headingLinks: true,
			viewAll: true,
		} );
		var cfg = cfgState[ 0 ];
		var setCfg = cfgState[ 1 ];

		var patch = function ( p ) {
			setCfg( Object.assign( {}, cfg, p ) );
		};

		return el(
			Fragment,
			null,
			el(
				C.Button,
				{
					variant: 'secondary',
					className: 'mmf-build-btn',
					onClick: function () {
						setOpen( true );
					},
				},
				__( '☰ Apply a mega panel to every item', 'seomedseb-auto-mega-menu' )
			),

			open &&
				el(
					C.Modal,
					{
						title: __( 'Apply to every top-level item', 'seomedseb-auto-mega-menu' ),
						onRequestClose: function () {
							setOpen( false );
						},
						className: 'mmf-build-modal',
					},

					el(
						'p',
						{ className: 'mmf-hint mmf-hint--auto' },
						__( 'Puts the same panel setup on every item in the top bar at once. Child items have no panel of their own: they are the contents of the panel.', 'seomedseb-auto-mega-menu' )
					),

					el( C.ToggleControl, {
						label: __( 'Mega panel on', 'seomedseb-auto-mega-menu' ),
						checked: cfg.enabled,
						onChange: function ( v ) {
							patch( { enabled: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el( C.SelectControl, {
						label: __( 'Panel width', 'seomedseb-auto-mega-menu' ),
						value: cfg.width,
						options: [
							{ value: 'full', label: __( 'Full screen width', 'seomedseb-auto-mega-menu' ) },
							{ value: 'container', label: __( 'Container width', 'seomedseb-auto-mega-menu' ) },
							{ value: 'fit', label: __( 'Follows the content', 'seomedseb-auto-mega-menu' ) },
						],
						onChange: function ( v ) {
							patch( { width: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el( C.RangeControl, {
						label: __( 'Columns', 'seomedseb-auto-mega-menu' ),
						min: 1,
						max: 6,
						value: cfg.columns,
						onChange: function ( v ) {
							patch( { columns: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el( C.RangeControl, {
						label: __( 'Links per column', 'seomedseb-auto-mega-menu' ),
						min: 1,
						max: 30,
						value: cfg.childLimit,
						onChange: function ( v ) {
							patch( { childLimit: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el( C.ToggleControl, {
						label: __( 'Thumbnail beside each link', 'seomedseb-auto-mega-menu' ),
						checked: cfg.linkImages,
						onChange: function ( v ) {
							patch( { linkImages: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el( C.ToggleControl, {
						label: __( 'Icon or image by the column heading', 'seomedseb-auto-mega-menu' ),
						checked: cfg.showImages,
						onChange: function ( v ) {
							patch( { showImages: v } );
						},
						__nextHasNoMarginBottom: true,
					} ),

					el(
						'div',
						{ className: 'mmf-build-actions' },
						el(
							C.Button,
							{
								variant: 'primary',
								isBusy: busy,
								onClick: function () {
									setBusy( true );
									apiFetch( {
										path: '/seomaume/v1/menus/' + props.menuId + '/apply-all',
										method: 'POST',
										data: cfg,
									} )
										.then( function ( data ) {
											props.onApplied( data );
											setBusy( false );
											setOpen( false );
										} )
										.catch( function () {
											setBusy( false );
										} );
								},
							},
							__( 'Apply to all', 'seomedseb-auto-mega-menu' )
						)
					)
				)
		);
	}

	/**
	 * One-click menu construction. Picks up every top-level category and gives
	 * each one an auto panel, so a whole shop menu exists before you have
	 * typed a single link.
	 */
	function BulkImport( props ) {
		var openState = useState( false );
		var open = openState[ 0 ];
		var setOpen = openState[ 1 ];

		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];

		var kindState = useState( window.SEOMAUMEAdmin.hasWoo ? 'product_cat' : 'category' );
		var kind = kindState[ 0 ];
		var setKind = kindState[ 1 ];

		var colsState = useState( 4 );
		var cols = colsState[ 0 ];
		var setCols = colsState[ 1 ];

		var imgState = useState( false );
		var images = imgState[ 0 ];
		var setImages = imgState[ 1 ];

		var emptyState = useState( true );
		var hideEmpty = emptyState[ 0 ];
		var setHideEmpty = emptyState[ 1 ];

		var limitState = useState( 8 );
		var limit = limitState[ 0 ];
		var setLimit = limitState[ 1 ];

		var taxonomies = ( window.SEOMAUMEAdmin.sources || [] ).reduce( function ( acc, g ) {
			g.items.forEach( function ( i ) {
				if ( 'taxonomy' === i.type ) {
					acc.push( { value: i.kind, label: i.label } );
				}
			} );
			return acc;
		}, [] );

		return el(
			Fragment,
			null,
			el(
				C.Button,
				{
					variant: 'primary',
					className: 'mmf-build-btn',
					onClick: function () {
						setOpen( true );
					},
				},
				__( '⚡ Build the menu automatically', 'seomedseb-auto-mega-menu' )
			),

			open &&
				el(
					C.Modal,
					{
						title: __( 'Build the menu from WooCommerce', 'seomedseb-auto-mega-menu' ),
						onRequestClose: function () {
							setOpen( false );
						},
						className: 'mmf-build-modal',
					},

					el(
						'p',
						{ className: 'mmf-hint mmf-hint--auto' },
						__( 'Every top category becomes a menu item with a finished mega panel. Titles, links and images come from WooCommerce as it changes, so a category added tomorrow appears on its own.', 'seomedseb-auto-mega-menu' )
					),

					el( C.SelectControl, {
						label: __( 'Build from', 'seomedseb-auto-mega-menu' ),
						value: kind,
						options: taxonomies,
						onChange: setKind,
						__nextHasNoMarginBottom: true,
					} ),

					el( C.RangeControl, {
						label: __( 'Maximum main categories', 'seomedseb-auto-mega-menu' ),
						min: 1,
						max: 20,
						value: limit,
						onChange: setLimit,
						__nextHasNoMarginBottom: true,
					} ),

					el( C.RangeControl, {
						label: __( 'Columns in each panel', 'seomedseb-auto-mega-menu' ),
						min: 1,
						max: 6,
						value: cols,
						onChange: setCols,
						__nextHasNoMarginBottom: true,
					} ),

					el( C.ToggleControl, {
						label: __( 'Show category images', 'seomedseb-auto-mega-menu' ),
						checked: images,
						onChange: setImages,
						__nextHasNoMarginBottom: true,
					} ),

					el( C.ToggleControl, {
						label: __( 'Skip empty categories', 'seomedseb-auto-mega-menu' ),
						checked: hideEmpty,
						onChange: setHideEmpty,
						__nextHasNoMarginBottom: true,
					} ),

					el(
						'div',
						{ className: 'mmf-build-actions' },
						el(
							C.Button,
							{
								variant: 'primary',
								isBusy: busy,
								onClick: function () {
									setBusy( true );
									apiFetch( {
										path: '/seomaume/v1/autobuild',
										method: 'POST',
										data: {
											kind: kind,
											columns: cols,
											showImages: images,
											hideEmpty: hideEmpty,
											limit: limit,
										},
									} )
										.then( function ( items ) {
											props.onImport( items );
											setBusy( false );
											setOpen( false );
										} )
										.catch( function () {
											setBusy( false );
										} );
								},
							},
							__( 'Build the menu', 'seomedseb-auto-mega-menu' )
						)
					),

					el( 'hr' ),

					el(
						'p',
						{ className: 'mmf-hint' },
						__( 'Or take over a menu you have already built under Appearance → Menus. Items pointing at categories keep following them.', 'seomedseb-auto-mega-menu' )
					),

					el( SourcePicker, {
						label: __( 'WordPress menu', 'seomedseb-auto-mega-menu' ),
						scope: 'nav_menu',
						value: { kind: 'nav_menu', id: 0 },
						customLabel: __( 'Choose a menu', 'seomedseb-auto-mega-menu' ),
						onChange: function ( source ) {
							if ( ! source.id ) {
								return;
							}
							setBusy( true );
							apiFetch( { path: '/seomaume/v1/nav-menu/' + source.id } )
								.then( function ( r ) {
									props.onImport( r );
									setBusy( false );
									setOpen( false );
								} )
								.catch( function () {
									setBusy( false );
								} );
						},
					} )
				)
		);
	}

	/* ------------------------------------------------------------ create UI */

	function CreateForm( props ) {
		var titleState = useState( 'Hovedmenu' );
		var title = titleState[ 0 ];
		var setTitle = titleState[ 1 ];

		return el(
			Fragment,
			null,
			el( C.TextControl, {
				label: __( 'Name', 'seomedseb-auto-mega-menu' ),
				value: title,
				onChange: setTitle,
				__nextHasNoMarginBottom: true,
			} ),
			el(
				C.Button,
				{
					variant: 'primary',
					onClick: function () {
						apiFetch( {
							path: '/seomaume/v1/menus',
							method: 'POST',
							data: { title: title },
						} ).then( props.onCreated );
					},
				},
				__( 'Create menu', 'seomedseb-auto-mega-menu' )
			)
		);
	}

	// Exposed so the build's render test can exercise each component in
	// isolation. Nothing in the UI reads this.
	window.__SEOMAUME_TEST = {
		App: App,
		ItemEditor: ItemEditor,
		ItemDesign: ItemDesign,
		PanelEditor: PanelEditor,
		AutoPanelEditor: AutoPanelEditor,
		AutoOverrides: AutoOverrides,
		BlockEditor: BlockEditor,
		SettingsPanel: SettingsPanel,
		DrawerBlocks: DrawerBlocks,
		Tree: Tree,
		BulkImport: BulkImport,
		ApplyAll: ApplyAll,
		BadgeEditor: BadgeEditor,
		RowsEditor: RowsEditor,
		SectionsEditor: SectionsEditor,
		Portability: Portability,
		Locations: Locations,
		UninstallOption: UninstallOption,
		Preview: Preview,
		VisibilityControl: VisibilityControl,
		ImagePicker: ImagePicker,
		CreateForm: CreateForm,
	};

	/* ---------------------------------------------------------------- mount */

	/**
	 * Show the failure instead of an empty screen.
	 *
	 * A blank admin page gives no clue what went wrong, which cost a whole
	 * debugging round. Any mount failure now prints its message on the page.
	 */
	function fail( error ) {
		var node = document.getElementById( 'mmf-app' );

		if ( ! node ) {
			return;
		}

		node.innerHTML =
			'<div class="notice notice-error" style="padding:16px"><p><strong>' +
			__( 'The builder could not start.', 'seomedseb-auto-mega-menu' ) +
			'</strong></p><p><code style="white-space:pre-wrap">' +
			String( ( error && error.message ) || error ) +
			'</code></p><p>' +
			__( 'Pass this message on so the fault can be fixed.', 'seomedseb-auto-mega-menu' ) +
			'</p></div>';
	}

	/**
	 * React swallows render errors and unmounts the tree, which is another way
	 * to end up staring at an empty page. This catches them and shows what
	 * broke.
	 */
	/**
	 * Built lazily rather than at module scope: anything that throws while the
	 * file is being parsed takes the whole builder down, which is how a blank
	 * page happens in the first place.
	 *
	 * @return {Function|null} Boundary component, or null if unavailable.
	 */
	function makeBoundary() {
		if ( ! wp.element || ! wp.element.Component ) {
			return null;
		}

		function B( props ) {
			wp.element.Component.call( this, props );
			this.state = { error: null };
		}

		B.prototype = Object.create( wp.element.Component.prototype );
		B.prototype.constructor = B;

		B.getDerivedStateFromError = function ( error ) {
			return { error: error };
		};

		B.prototype.componentDidCatch = function ( error, info ) {
			// eslint-disable-next-line no-console
			console.error( 'Auto Mega Menu:', error, info );
		};

		B.prototype.render = function () {
			if ( ! this.state.error ) {
				return this.props.children;
			}

			var message = this.state.error && this.state.error.message
				? this.state.error.message
				: String( this.state.error );

			return el(
				'div',
				{ className: 'notice notice-error', style: { padding: '16px' } },
				el( 'p', null, el( 'strong', null, __( 'The builder hit an error.', 'seomedseb-auto-mega-menu' ) ) ),
				el( 'p', null, el( 'code', { style: { whiteSpace: 'pre-wrap' } }, message ) ),
				el(
					C.Button,
					{
						variant: 'secondary',
						onClick: function () {
							window.location.reload();
						},
					},
					__( 'Try again', 'seomedseb-auto-mega-menu' )
				)
			);
		};

		return B;
	}

	function mount() {
		try {
			var node = document.getElementById( 'mmf-app' );

			if ( ! node ) {
				return;
			}

			// Clear the server-rendered loading state.
			node.innerHTML = '';

			var Boundary = makeBoundary();
			var tree = Boundary ? el( Boundary, null, el( App ) ) : el( App );

			if ( wp.element.createRoot ) {
				wp.element.createRoot( node ).render( tree );
			} else {
				render( tree, node );
			}
		} catch ( e ) {
			fail( e );
		}
	}

	// The script sits in the footer, so the document is usually ready already.
	// Waiting unconditionally for DOMContentLoaded meant the app never mounted
	// when that event had already fired.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', mount );
	} else {
		mount();
	}

	window.addEventListener( 'error', function ( e ) {
		if ( e && e.filename && e.filename.indexOf( 'seomedseb-auto-mega-menu' ) > -1 ) {
			fail( e.error || e.message );
		}
	} );
} )( window.wp );
