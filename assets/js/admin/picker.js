/**
 * MegaMenu Forge — the content picker.
 *
 * One field. Click it, a dropdown opens with a search box, and you type. It
 * searches every source at once — WooCommerce categories, products, brands,
 * pages, posts, WordPress menus — so you never have to know which type to pick
 * before you start looking. Anything you type that matches nothing is still
 * offered as a custom link, so the field never becomes a dead end.
 *
 * Selecting a source stores only a reference. Titles and URLs stay live from
 * WordPress until you deliberately override them.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var C = wp.components;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;

	function isUrlish( text ) {
		return /^(https?:\/\/|\/|#|mailto:|tel:)/i.test( text.trim() );
	}

	/**
	 * The dropdown body: search input, grouped results, keyboard navigation.
	 */
	function PickerPanel( props ) {
		var termState = useState( '' );
		var term = termState[ 0 ];
		var setTerm = termState[ 1 ];

		var resultsState = useState( [] );
		var results = resultsState[ 0 ];
		var setResults = resultsState[ 1 ];

		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];

		var activeState = useState( 0 );
		var active = activeState[ 0 ];
		var setActive = activeState[ 1 ];

		var scopeState = useState( props.scope || 'all' );
		var scope = scopeState[ 0 ];
		var setScope = scopeState[ 1 ];

		var timer = useRef( null );
		var inputRef = useRef( null );
		var listRef = useRef( null );

		// Focus the search box as soon as the dropdown opens.
		useEffect( function () {
			var t = setTimeout( function () {
				inputRef.current && inputRef.current.focus();
			}, 30 );
			return function () {
				clearTimeout( t );
			};
		}, [] );

		useEffect(
			function () {
				clearTimeout( timer.current );
				setBusy( true );

				timer.current = setTimeout(
					function () {
						apiFetch( {
							path:
								'/seomaume/v1/search?kind=' +
								encodeURIComponent( scope ) +
								'&search=' +
								encodeURIComponent( term ) +
								'&limit=' +
								( 'all' === scope ? 6 : 30 ),
						} )
							.then( function ( r ) {
								setResults( r );
								setActive( 0 );
								setBusy( false );
							} )
							.catch( function () {
								setResults( [] );
								setBusy( false );
							} );
					},
					term ? 220 : 0
				);

				return function () {
					clearTimeout( timer.current );
				};
			},
			[ term, scope ]
		);

		// Build a flat option list: results first, custom link last.
		var options = results.slice();
		var customOption = null;

		if ( term.trim() ) {
			customOption = {
				custom: true,
				label: term.trim(),
				url: isUrlish( term ) ? term.trim() : '',
			};
			options = options.concat( [ customOption ] );
		}

		var choose = function ( option ) {
			if ( ! option ) {
				return;
			}

			if ( option.custom ) {
				props.onSelect( { kind: 'custom', id: 0 }, {
					label: option.label,
					url: option.url,
					image: 0,
				} );
				return;
			}

			props.onSelect( { kind: option.kind, id: option.id }, option );
		};

		var onKeyDown = function ( e ) {
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				setActive( Math.min( active + 1, options.length - 1 ) );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				setActive( Math.max( active - 1, 0 ) );
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				choose( options[ active ] );
			} else if ( 'Escape' === e.key ) {
				props.onClose();
			}
		};

		// Group headings appear when searching across everything.
		var lastGroup = null;

		return el(
			'div',
			{ className: 'mmf-picker' },

			el(
				'div',
				{ className: 'mmf-picker__search' },
				el( 'input', {
					ref: inputRef,
					type: 'search',
					className: 'mmf-picker__input',
					placeholder: __( 'Search categories, products, pages, menus…', 'seomedseb-auto-mega-menu' ),
					value: term,
					onChange: function ( e ) {
						setTerm( e.target.value );
					},
					onKeyDown: onKeyDown,
					'aria-label': __( 'Search for content', 'seomedseb-auto-mega-menu' ),
					'aria-autocomplete': 'list',
				} ),
				busy && el( C.Spinner, null )
			),

			el(
				'div',
				{ className: 'mmf-picker__scopes' },
				[ { kind: 'all', label: __( 'Alt', 'seomedseb-auto-mega-menu' ) } ]
					.concat(
						( window.SEOMAUMEAdmin.sources || [] ).reduce( function ( acc, g ) {
							g.items.forEach( function ( i ) {
								if ( 'custom' !== i.kind ) {
									acc.push( i );
								}
							} );
							return acc;
						}, [] )
					)
					.map( function ( s ) {
						return el(
							'button',
							{
								key: s.kind,
								type: 'button',
								className:
									'mmf-picker__scope' + ( scope === s.kind ? ' is-active' : '' ),
								onClick: function () {
									setScope( s.kind );
								},
							},
							s.label
						);
					} )
			),

			el(
				'ul',
				{ className: 'mmf-picker__results', ref: listRef, role: 'listbox' },

				! busy &&
					! options.length &&
					el(
						'li',
						{ className: 'mmf-picker__empty' },
						__( 'Ingen resultater. Skriv en URL for at lave et custom link.', 'seomedseb-auto-mega-menu' )
					),

				options.map( function ( option, index ) {
					var rows = [];

					if ( ! option.custom && 'all' === scope && option.group !== lastGroup ) {
						lastGroup = option.group;
						rows.push(
							el(
								'li',
								{ key: 'g-' + option.group, className: 'mmf-picker__group' },
								option.group
							)
						);
					}

					rows.push(
						el(
							'li',
							{ key: option.custom ? 'custom' : option.kind + '-' + option.id },
							el(
								'button',
								{
									type: 'button',
									role: 'option',
									'aria-selected': index === active,
									className:
										'mmf-picker__result' +
										( index === active ? ' is-active' : '' ) +
										( option.custom ? ' is-custom' : '' ),
									onMouseEnter: function () {
										setActive( index );
									},
									onClick: function () {
										choose( option );
									},
								},

								option.custom
									? el( 'span', { className: 'mmf-picker__icon' }, '🔗' )
									: option.imageUrl
									? el( 'img', {
											className: 'mmf-picker__thumb',
											src: option.imageUrl,
											alt: '',
											width: 32,
											height: 32,
									  } )
									: el( 'span', { className: 'mmf-picker__icon' }, '▢' ),

								el(
									'span',
									{ className: 'mmf-picker__text' },
									el(
										'span',
										{ className: 'mmf-picker__label' },
										option.custom
											? __( 'Custom link: ', 'seomedseb-auto-mega-menu' ) + option.label
											: option.label
									),
									! option.custom &&
										option.context &&
										el( 'span', { className: 'mmf-picker__context' }, option.context )
								),

								! option.custom && option.count
									? el( 'span', { className: 'mmf-picker__count' }, option.count )
									: null
							)
						)
					);

					return rows;
				} )
			),

			el(
				'p',
				{ className: 'mmf-picker__hint' },
				__( '↑↓ to move · Enter to choose · Esc to close', 'seomedseb-auto-mega-menu' )
			)
		);
	}

	/**
	 * The field itself. Shows what is currently selected; clicking opens the
	 * dropdown above.
	 */
	function SourcePicker( props ) {
		var value = props.value || { kind: 'custom', id: 0 };
		var openState = useState( false );
		var open = openState[ 0 ];
		var setOpen = openState[ 1 ];

		var resolvedState = useState( props.resolved || null );
		var resolved = resolvedState[ 0 ];
		var setResolved = resolvedState[ 1 ];

		// Look up what the stored reference currently points at, so the field
		// shows the live WordPress title rather than a bare id.
		useEffect(
			function () {
				if ( 'custom' === value.kind || ! value.id ) {
					setResolved( null );
					return;
				}

				apiFetch( {
					path:
						'/seomaume/v1/resolve?kind=' +
						encodeURIComponent( value.kind ) +
						'&id=' +
						encodeURIComponent( value.id ),
				} )
					.then( function ( row ) {
						setResolved( row || null );
					} )
					.catch( function () {
						setResolved( null );
					} );
			},
			[ value.kind, value.id ]
		);

		var summary;

		if ( 'custom' === value.kind ) {
			summary = props.customLabel || __( 'Custom link', 'seomedseb-auto-mega-menu' );
		} else if ( resolved ) {
			summary = resolved.label;
		} else {
			summary = __( 'Loading…', 'seomedseb-auto-mega-menu' );
		}

		return el(
			C.BaseControl,
			{
				label: props.label || __( 'Content', 'seomedseb-auto-mega-menu' ),
				help: props.help,
				__nextHasNoMarginBottom: true,
			},
			el(
				C.Dropdown,
				{
					className: 'mmf-picker-dropdown',
					contentClassName: 'mmf-picker-popover',
					position: 'bottom left',
					focusOnMount: false,
					renderToggle: function ( toggle ) {
						return el(
							'button',
							{
								type: 'button',
								className: 'mmf-picker-field',
								onClick: toggle.onToggle,
								'aria-expanded': toggle.isOpen,
							},
							resolved && resolved.imageUrl
								? el( 'img', {
										className: 'mmf-picker__thumb',
										src: resolved.imageUrl,
										alt: '',
										width: 24,
										height: 24,
								  } )
								: null,
							el(
								'span',
								{ className: 'mmf-picker-field__text' },
								el( 'span', { className: 'mmf-picker-field__label' }, summary ),
								resolved &&
									resolved.context &&
									el(
										'span',
										{ className: 'mmf-picker-field__context' },
										resolved.context
									)
							),
							'custom' !== value.kind &&
								el(
									'span',
									{ className: 'mmf-picker-field__kind' },
									value.kind
								),
							el( 'span', { className: 'mmf-picker-field__caret' }, '▾' )
						);
					},
					renderContent: function ( toggle ) {
						return el( PickerPanel, {
							scope: props.scope,
							onClose: toggle.onClose,
							onSelect: function ( source, row ) {
								props.onChange( source, row );
								setResolved( row && row.id ? row : null );
								toggle.onClose();
							},
						} );
					},
				}
			)
		);
	}

	/**
	 * Title/URL fields that show the live WordPress values as placeholders.
	 * Leaving them empty means the menu keeps following WordPress; typing in
	 * them overrides just that one item.
	 */
	function OverrideFields( props ) {
		var item = props.item;
		var live = props.resolved || {};

		return el(
			Fragment,
			null,
			el(
				'div',
				{ className: 'mmf-override' },
				el( C.TextControl, {
					label: __( 'Title', 'seomedseb-auto-mega-menu' ),
					placeholder: live.label || __( 'Following WordPress', 'seomedseb-auto-mega-menu' ),
					value: item.label || '',
					onChange: function ( v ) {
						props.onChange( { label: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				item.label &&
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-override__reset',
							title: __( 'Follow WordPress again', 'seomedseb-auto-mega-menu' ),
							onClick: function () {
								props.onChange( { label: '' } );
							},
						},
						'↺'
					)
			),
			el(
				'div',
				{ className: 'mmf-override' },
				el( C.TextControl, {
					label: __( 'URL', 'seomedseb-auto-mega-menu' ),
					placeholder: live.url || __( 'Following WordPress', 'seomedseb-auto-mega-menu' ),
					value: item.url || '',
					onChange: function ( v ) {
						props.onChange( { url: v } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				item.url &&
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-override__reset',
							title: __( 'Follow WordPress again', 'seomedseb-auto-mega-menu' ),
							onClick: function () {
								props.onChange( { url: '' } );
							},
						},
						'↺'
					)
			)
		);
	}

	window.MMFPicker = {
		SourcePicker: SourcePicker,
		PickerPanel: PickerPanel,
		OverrideFields: OverrideFields,
	};
} )( window.wp );

/**
 * MegaMenu Forge — icon picker.
 *
 * A searchable grid of the built-in set, plus two escape hatches: paste your
 * own SVG, or pull an SVG straight out of the media library. Inline SVG using
 * currentColor throughout, so an icon inherits whatever colour surrounds it.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var C = wp.components;
	var __ = wp.i18n.__;

	function IconGrid( props ) {
		var termState = useState( '' );
		var term = termState[ 0 ];
		var setTerm = termState[ 1 ];

		var groups = window.SEOMAUMEAdmin.icons || [];
		var needle = term.trim().toLowerCase();

		return el(
			'div',
			{ className: 'mmf-icons' },

			el( 'input', {
				type: 'search',
				className: 'mmf-picker__input',
				placeholder: __( 'Search icons…', 'seomedseb-auto-mega-menu' ),
				value: term,
				onChange: function ( e ) {
					setTerm( e.target.value );
				},
			} ),

			el(
				'div',
				{ className: 'mmf-icons__scroll' },

				el(
					'button',
					{
						type: 'button',
						className: 'mmf-icons__none',
						onClick: function () {
							props.onSelect( { type: 'none', value: '' } );
						},
					},
					__( 'No icon', 'seomedseb-auto-mega-menu' )
				),

				groups.map( function ( group ) {
					var matches = group.icons.filter( function ( icon ) {
						return (
							! needle ||
							icon.label.toLowerCase().indexOf( needle ) > -1 ||
							icon.slug.indexOf( needle ) > -1
						);
					} );

					if ( ! matches.length ) {
						return null;
					}

					return el(
						'div',
						{ key: group.key, className: 'mmf-icons__group' },
						el( 'span', { className: 'mmf-icons__group-label' }, group.label ),
						el(
							'div',
							{ className: 'mmf-icons__grid' },
							matches.map( function ( icon ) {
								return el( 'button', {
									key: icon.slug,
									type: 'button',
									className:
										'mmf-icons__btn' +
										( props.value &&
										'library' === props.value.type &&
										props.value.value === icon.slug
											? ' is-selected'
											: '' ),
									title: icon.label,
									'aria-label': icon.label,
									dangerouslySetInnerHTML: { __html: icon.svg },
									onClick: function () {
										props.onSelect( { type: 'library', value: icon.slug } );
									},
								} );
							} )
						)
					);
				} )
			)
		);
	}

	function IconPicker( props ) {
		var value = props.value || { type: 'none', value: '' };
		var tabState = useState( 'library' );
		var tab = tabState[ 0 ];
		var setTab = tabState[ 1 ];

		var preview = '';

		if ( 'library' === value.type && value.value ) {
			( window.SEOMAUMEAdmin.icons || [] ).forEach( function ( g ) {
				g.icons.forEach( function ( i ) {
					if ( i.slug === value.value ) {
						preview = i.svg;
					}
				} );
			} );
		} else if ( 'svg' === value.type ) {
			preview = value.value;
		}

		return el(
			C.BaseControl,
			{
				label: props.label || __( 'Icon', 'seomedseb-auto-mega-menu' ),
				help: props.help,
				__nextHasNoMarginBottom: true,
			},
			el(
				C.Dropdown,
				{
					contentClassName: 'mmf-picker-popover mmf-icons-popover',
					position: 'bottom left',
					renderToggle: function ( toggle ) {
						return el(
							'button',
							{
								type: 'button',
								className: 'mmf-picker-field mmf-icon-field',
								onClick: toggle.onToggle,
								'aria-expanded': toggle.isOpen,
							},
							preview
								? el( 'span', {
										className: 'mmf-icon-field__preview',
										dangerouslySetInnerHTML: { __html: preview },
								  } )
								: el( 'span', { className: 'mmf-icon-field__preview is-empty' }, '＋' ),
							el(
								'span',
								{ className: 'mmf-picker-field__text' },
								'none' === value.type || ! value.value
									? __( 'Choose an icon', 'seomedseb-auto-mega-menu' )
									: 'media' === value.type
									? __( 'Your own SVG from the media library', 'seomedseb-auto-mega-menu' )
									: 'svg' === value.type
									? __( 'Pasted SVG', 'seomedseb-auto-mega-menu' )
									: value.value
							),
							el( 'span', { className: 'mmf-picker-field__caret' }, '▾' )
						);
					},
					renderContent: function ( toggle ) {
						return el(
							Fragment,
							null,
							el(
								'div',
								{ className: 'mmf-picker__scopes' },
								[
									{ key: 'library', label: __( 'Library', 'seomedseb-auto-mega-menu' ) },
									{ key: 'svg', label: __( 'Custom SVG', 'seomedseb-auto-mega-menu' ) },
									{ key: 'media', label: __( 'Media library', 'seomedseb-auto-mega-menu' ) },
								].map( function ( t ) {
									return el(
										'button',
										{
											key: t.key,
											type: 'button',
											className:
												'mmf-picker__scope' + ( tab === t.key ? ' is-active' : '' ),
											onClick: function () {
												setTab( t.key );
											},
										},
										t.label
									);
								} )
							),

							'library' === tab &&
								el( IconGrid, {
									value: value,
									onSelect: function ( icon ) {
										props.onChange( icon );
										toggle.onClose();
									},
								} ),

							'svg' === tab &&
								el(
									'div',
									{ className: 'mmf-icons__custom' },
									el( C.TextareaControl, {
										label: __( 'Paste SVG', 'seomedseb-auto-mega-menu' ),
										help: __( 'Use stroke=\"currentColor\" or fill=\"currentColor\" so the icon follows the text colour.', 'seomedseb-auto-mega-menu' ),
										rows: 6,
										value: 'svg' === value.type ? value.value : '',
										onChange: function ( v ) {
											props.onChange( { type: 'svg', value: v } );
										},
										__nextHasNoMarginBottom: true,
									} )
								),

							'media' === tab &&
								el(
									'div',
									{ className: 'mmf-icons__custom' },
									el(
										C.Button,
										{
											variant: 'secondary',
											onClick: function () {
												var frame = wp.media( {
													title: __( 'Choose an icon', 'seomedseb-auto-mega-menu' ),
													multiple: false,
													library: { type: [ 'image' ] },
												} );
												frame.on( 'select', function () {
													var att = frame
														.state()
														.get( 'selection' )
														.first()
														.toJSON();
													props.onChange( { type: 'media', value: att.id } );
													toggle.onClose();
												} );
												frame.open();
											},
										},
										__( 'Choose from the media library', 'seomedseb-auto-mega-menu' )
									),
									el(
										'p',
										{ className: 'mmf-hint' },
										__( 'SVG files are inlined so they can be coloured. PNG and JPG are shown as pictures.', 'seomedseb-auto-mega-menu' )
									)
								)
						);
					},
				}
			)
		);
	}

	window.MMFPicker.IconPicker = IconPicker;
} )( window.wp );
