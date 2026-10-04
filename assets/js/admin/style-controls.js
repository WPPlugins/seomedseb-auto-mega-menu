/**
 * MegaMenu Forge — style controls.
 *
 * Every control on this screen is generated from the PHP token registry, so
 * "everything is customisable" scales by adding rows to MMF_Tokens rather than
 * by hand-writing UI. An empty field means inherit; that is why each control
 * ships with a reset that clears the value instead of writing a default back.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var C = wp.components;
	var __ = wp.i18n.__;

	/* ------------------------------------------------------- unit handling */

	/**
	 * Units that are whole CSS values rather than suffixes. `auto` means the
	 * value is the word itself — "100auto" is not a thing.
	 */
	var KEYWORD_UNITS = [ 'none', 'auto', 'inherit', 'initial', 'unset', 'clamp' ];

	function isKeyword( unit ) {
		return KEYWORD_UNITS.indexOf( unit ) > -1;
	}

	/**
	 * Split "260ms" into number and unit.
	 *
	 * The accepted units come from the token that owns the field, never from a
	 * list kept here. A hardcoded list was the bug: it knew px/rem/em/%/vw/vh,
	 * so a token declaring `ms` wrote "260ms", failed to read it back, handed
	 * a number input a non-numeric value, and the field went blank on every
	 * keystroke — indistinguishable from a dead control.
	 *
	 * @param {string} value Stored value.
	 * @param {Array}  units Units this token allows.
	 * @return {Object} num, unit.
	 */
	function splitUnit( value, units ) {
		var list = units && units.length ? units : [ 'px', 'rem', 'em', '%' ];

		if ( '' === value || null === value || undefined === value ) {
			return { num: '', unit: '' };
		}

		var str = String( value ).trim();

		if ( isKeyword( str ) ) {
			return { num: '', unit: str };
		}

		// Longest first, so "rem" is not eaten by "em".
		var sorted = list.slice().sort( function ( a, b ) {
			return b.length - a.length;
		} );

		for ( var i = 0; i < sorted.length; i++ ) {
			var u = sorted[ i ];
			if ( isKeyword( u ) ) {
				continue;
			}
			if ( str.length > u.length && str.slice( -u.length ) === u ) {
				var num = str.slice( 0, -u.length );
				if ( /^-?\d*\.?\d+$/.test( num ) ) {
					return { num: num, unit: u };
				}
			}
		}

		// A bare number takes the token's first unit.
		if ( /^-?\d*\.?\d+$/.test( str ) ) {
			return { num: str, unit: list[ 0 ] };
		}

		// Anything else (a calc(), a clamp()) is edited as raw text.
		return { num: '', unit: '', raw: str };
	}

	/* ---------------------------------------------------- reset affordance */

	/**
	 * Which controls quietly take precedence over a global choice.
	 *
	 * The stylesheet is built so a local colour falls back to the global one —
	 * but only while the local is empty. Set it, and the global setting stops
	 * reaching this part of the menu with nothing on screen to say so. A shop
	 * that picks a black text colour globally and sees nothing change is
	 * looking at this, and has no way to know.
	 *
	 * Keyed by the token's own variable, valued with the global control it
	 * overrides, so the field can say which one and offer to step aside.
	 */
	var OVERRIDES_GLOBAL = {
		'--mmf-bar-c': 'Text colour (whole menu)',
		'--mmf-top-c': 'Text colour (whole menu)',
		'--mmf-top-ch': 'Tekstfarve ved hover',
		'--mmf-panel-c': 'Text colour (whole menu)',
		'--mmf-panel-bg': 'Fladefarve',
		'--mmf-h-c': 'Text colour (whole menu)',
		'--mmf-h-ch': 'Tekstfarve ved hover',
		'--mmf-l-c': 'Text colour (whole menu)',
		'--mmf-l-ch': 'Tekstfarve ved hover',
		'--mmf-drawer-c': 'Text colour (whole menu)',
		'--mmf-drawer-bg': 'Fladefarve',
		'--mmf-sec-c': 'Text colour (whole menu)',
		'--mmf-btn-bg': 'Accentfarve',
		'--mmf-badge-bg': 'Accentfarve',
		'--mmf-top-ul-c': 'Accentfarve',
		'--mmf-top-ca': 'Accentfarve',
		'--mmf-btn-bgh': 'Accentfarve',
		'--mmf-drill-title-c': 'Text colour (whole menu)',
		'--mmf-drill-back-c': 'Accentfarve',
		'--mmf-toggle-bg-open': 'Accentfarve',
		'--mmf-sub-bg': 'Fladefarve',
		'--mmf-font': null,
	};

	function Labelled( props ) {
		var shadows = props.token && OVERRIDES_GLOBAL[ props.token.var ];
		var overriding = props.isSet && shadows;

		return el(
			'div',
			{
				className: 'mmf-field' + ( props.isSet ? ' is-set' : '' ) +
					( overriding ? ' is-overriding' : '' ),
			},
			el(
				'div',
				{ className: 'mmf-field__head' },
				el( 'span', { className: 'mmf-field__label' }, props.label ),
				props.isSet &&
					el(
						'button',
						{
							type: 'button',
							className: 'mmf-field__reset',
							title: overriding
								? __( 'Reset — use the global setting', 'seomedseb-auto-mega-menu' )
								: __( 'Reset — inherit from the theme', 'seomedseb-auto-mega-menu' ),
							onClick: props.onReset,
						},
						'↺'
					)
			),
			props.children,
			overriding &&
				el(
					'p',
					{ className: 'mmf-field__override' },
					__( 'Overrides ', 'seomedseb-auto-mega-menu' ) + 'Global \u203a ' + shadows +
						__( '. Reset to follow the global setting again.', 'seomedseb-auto-mega-menu' )
				),
			props.help && el( 'p', { className: 'mmf-field__help' }, props.help )
		);
	}

	/* ------------------------------------------------------ control types */

	function SizeControl( props ) {
		var units = props.token.units || [ 'px', 'rem', 'em', '%' ];
		var parsed = splitUnit( props.value, units );

		// A value we cannot take apart — calc(), clamp() — is edited as text
		// rather than silently thrown away by a number input.
		if ( parsed.raw ) {
			return el( 'input', {
				type: 'text',
				className: 'components-text-control__input',
				value: parsed.raw,
				onChange: function ( e ) {
					props.onChange( e.target.value );
				},
			} );
		}

		var unit = parsed.unit || units[ 0 ];
		var keyword = isKeyword( unit );

		return el(
			'div',
			{ className: 'mmf-size' },
			el( 'input', {
				type: 'number',
				className: 'components-text-control__input',
				value: parsed.num,
				step: props.token.step || 1,
				disabled: keyword,
				placeholder: keyword ? unit : __( 'auto', 'seomedseb-auto-mega-menu' ),
				onChange: function ( e ) {
					var v = e.target.value;
					props.onChange( '' === v ? '' : v + unit );
				},
			} ),
			el(
				'select',
				{
					className: 'mmf-size__unit',
					value: unit,
					onChange: function ( e ) {
						var next = e.target.value;

						// A keyword is the whole value.
						if ( isKeyword( next ) ) {
							props.onChange( next );
							return;
						}

						// With no number yet there is nothing to re-unit; the
						// field stays empty and inherits.
						props.onChange( '' === parsed.num ? '' : parsed.num + next );
					},
				},
				units.map( function ( u ) {
					return el( 'option', { key: u, value: u }, u );
				} )
			)
		);
	}

	function BorderControl( props ) {
		var v = props.value || {};

		var set = function ( patch ) {
			var next = Object.assign( {}, v, patch );
			if ( ! next.width && ! next.color ) {
				props.onChange( '' );
				return;
			}
			props.onChange( next );
		};

		return el(
			'div',
			{ className: 'mmf-border' },
			el( 'input', {
				type: 'number',
				className: 'components-text-control__input',
				placeholder: __( 'width', 'seomedseb-auto-mega-menu' ),
				value: v.width || '',
				onChange: function ( e ) {
					set( { width: e.target.value } );
				},
			} ),
			el(
				'select',
				{
					value: v.style || 'solid',
					onChange: function ( e ) {
						set( { style: e.target.value } );
					},
				},
				[ 'solid', 'dashed', 'dotted', 'double', 'none' ].map( function ( s ) {
					return el( 'option', { key: s, value: s }, s );
				} )
			),
			el( C.ColorPalette, {
				value: v.color || '',
				clearable: true,
				onChange: function ( c ) {
					set( { color: c || '' } );
				},
			} )
		);
	}

	function ShadowControl( props ) {
		var v = props.value || {};

		var set = function ( patch ) {
			var next = Object.assign( { x: 0, y: 0, blur: 0, spread: 0 }, v, patch );
			if ( ! next.color ) {
				props.onChange( '' );
				return;
			}
			props.onChange( next );
		};

		return el(
			'div',
			{ className: 'mmf-shadow' },
			[ 'x', 'y', 'blur', 'spread' ].map( function ( k ) {
				return el(
					'label',
					{ key: k, className: 'mmf-shadow__field' },
					el( 'span', null, k ),
					el( 'input', {
						type: 'number',
						className: 'components-text-control__input',
						value: undefined === v[ k ] ? '' : v[ k ],
						onChange: function ( e ) {
							var patch = {};
							patch[ k ] = e.target.value;
							set( patch );
						},
					} )
				);
			} ),
			el( C.ColorPalette, {
				value: v.color || '',
				clearable: true,
				onChange: function ( c ) {
					set( { color: c || '' } );
				},
			} )
		);
	}

	function ImageTokenControl( props ) {
		return el(
			'div',
			{ className: 'mmf-image-picker' },
			el(
				C.Button,
				{
					variant: 'secondary',
					onClick: function () {
						var frame = wp.media( { multiple: false, library: { type: 'image' } } );
						frame.on( 'select', function () {
							props.onChange( frame.state().get( 'selection' ).first().toJSON().id );
						} );
						frame.open();
					},
				},
				props.value ? __( 'Change', 'seomedseb-auto-mega-menu' ) : __( 'Choose an image', 'seomedseb-auto-mega-menu' )
			),

			// "Off" is a different thing from empty. Empty inherits from the
			// width above, which is right for most settings and useless for a
			// watermark you want on desktop and not on a phone.
			el(
				C.Button,
				{
					variant: 'tertiary',
					isPressed: 'none' === props.value,
					onClick: function () {
						props.onChange( 'none' === props.value ? '' : 'none' );
					},
				},
				'none' === props.value
					? __( 'Off at this width', 'seomedseb-auto-mega-menu' )
					: __( 'Turn off here', 'seomedseb-auto-mega-menu' )
			),

			'none' === props.value &&
				el( 'p', { className: 'mmf-hint' },
					__( 'Hidden at this width. Empty would inherit the one above instead.', 'seomedseb-auto-mega-menu' ) )
		);
	}

	/**
	 * Render one token as the right kind of control.
	 */
	function TokenControl( props ) {
		var token = props.token;
		var value = props.value;
		var isSet = '' !== value && null !== value && undefined !== value;

		var inner;

		switch ( token.type ) {
			case 'color':
				inner = el( C.ColorPalette, {
					value: value || '',
					clearable: true,
					onChange: function ( v ) {
						props.onChange( v || '' );
					},
				} );
				break;

			case 'font':
				inner = el(
					'select',
					{
						className: 'mmf-select',
						value: value || '',
						onChange: function ( e ) {
							props.onChange( e.target.value );
						},
					},
					( window.SEOMAUMEAdmin.themeFonts || [] ).map( function ( f ) {
						return el( 'option', { key: f.value, value: f.value }, f.label );
					} )
				);
				break;

			case 'select':
				inner = el(
					'select',
					{
						className: 'mmf-select',
						value: value || '',
						onChange: function ( e ) {
							props.onChange( e.target.value );
						},
					},
					[ el( 'option', { key: '__', value: '' }, __( 'Inherit from theme', 'seomedseb-auto-mega-menu' ) ) ].concat(
						Object.keys( token.options || {} ).map( function ( k ) {
							return el( 'option', { key: k, value: k }, token.options[ k ] );
						} )
					)
				);
				break;

			case 'size':
				inner = el( SizeControl, { token: token, value: value, onChange: props.onChange } );
				break;

			case 'number':
				inner = el( 'input', {
					type: 'number',
					className: 'components-text-control__input',
					step: token.step || 1,
					max: token.max,
					value: undefined === value ? '' : value,
					placeholder: __( 'inherit', 'seomedseb-auto-mega-menu' ),
					onChange: function ( e ) {
						props.onChange( e.target.value );
					},
				} );
				break;

			case 'border':
				inner = el( BorderControl, { value: value, onChange: props.onChange } );
				break;

			case 'shadow':
				inner = el( ShadowControl, { value: value, onChange: props.onChange } );
				break;

			case 'image':
				inner = el( ImageTokenControl, { value: value, onChange: props.onChange } );
				break;

			default:
				inner = el( 'input', {
					type: 'text',
					className: 'components-text-control__input',
					value: value || '',
					onChange: function ( e ) {
						props.onChange( e.target.value );
					},
				} );
		}

		return el(
			Labelled,
			{
				label: token.label,
				help: token.help,
				isSet: isSet,
				token: token,
				onReset: function () {
					props.onChange( '' );
				},
			},
			inner
		);
	}

	/* --------------------------------------------------------- style panel */

	/**
	 * The full style editor: device switcher on top, one collapsible section
	 * per token group underneath.
	 */
	/**
	 * The handful of decisions almost every shop makes.
	 *
	 * There are 273 controls. A shop owner opening this for the first time
	 * wants a typeface, two or three colours, and the size of things — and has
	 * to find them among twenty collapsed sections named after parts of a menu
	 * they have never had to think about.
	 *
	 * These twelve are not a different feature. They are the same controls,
	 * lifted to the front. Everything else stays exactly where it was, one
	 * click away, for the day someone needs it.
	 */
	var ESSENTIALS = [
		[ 'global', 'fontFamily' ],
		[ 'global', 'fontSize' ],
		[ 'global', 'color' ],
		[ 'global', 'colorHover' ],
		[ 'global', 'accent' ],
		[ 'global', 'surface' ],
		[ 'bar', 'height' ],
		[ 'bar', 'background' ],
		[ 'panel', 'background' ],
		[ 'panel', 'colMin' ],
		[ 'images', 'linkImageWidth' ],
		[ 'images', 'ratio' ],
	];

	function Essentials( props ) {
		var groups = window.SEOMAUMEAdmin.tokens || {};
		var out = [];

		ESSENTIALS.forEach( function ( pair ) {
			var group = groups[ pair[ 0 ] ];
			var token = group && group.tokens && group.tokens[ pair[ 1 ] ];

			if ( ! token ) {
				return;
			}

			var values = props.target[ pair[ 0 ] ] || {};

			out.push(
				el( TokenControl, {
					key: pair[ 0 ] + '.' + pair[ 1 ],
					token: token,
					value: values[ pair[ 1 ] ] || '',
					onChange: function ( v ) {
						props.setToken( pair[ 0 ], pair[ 1 ], v );
					},
				} )
			);
		} );

		return el(
			C.PanelBody,
			{ title: __( 'The essentials', 'seomedseb-auto-mega-menu' ), initialOpen: true,
				className: 'mmf-essentials' },
			el( 'p', { className: 'mmf-hint' },
				__( 'The settings most shops change. Everything else is below, unchanged.', 'seomedseb-auto-mega-menu' ) ),
			out
		);
	}

	function StylePanel( props ) {
		var deviceState = useState( 'base' );
		var device = deviceState[ 0 ];
		var setDevice = deviceState[ 1 ];

		var groups = window.SEOMAUMEAdmin.tokens || {};
		var devices = window.SEOMAUMEAdmin.devices || {};
		var settings = props.settings;

		// Which slice of settings are we editing?
		var target =
			'base' === device
				? settings.style || {}
				: ( settings.responsive && settings.responsive[ device ] ) || {};

		var setToken = function ( group, key, value ) {
			var next = JSON.parse( JSON.stringify( settings ) );

			var bucket;
			if ( 'base' === device ) {
				next.style = next.style || {};
				next.style[ group ] = next.style[ group ] || {};
				bucket = next.style[ group ];
			} else {
				next.responsive = next.responsive || {};
				next.responsive[ device ] = next.responsive[ device ] || {};
				next.responsive[ device ][ group ] = next.responsive[ device ][ group ] || {};
				bucket = next.responsive[ device ][ group ];
			}

			if ( '' === value ) {
				delete bucket[ key ];
			} else {
				bucket[ key ] = value;
			}

			props.onChange( next );
		};

		var countOverrides = function ( dev ) {
			var slice =
				'base' === dev
					? settings.style
					: settings.responsive && settings.responsive[ dev ];
			if ( ! slice ) {
				return 0;
			}
			return Object.keys( slice ).reduce( function ( n, g ) {
				return n + Object.keys( slice[ g ] || {} ).length;
			}, 0 );
		};

		return el(
			'div',
			{ className: 'mmf-style' },

			el(
				'div',
				{ className: 'mmf-devices' },
				Object.keys( devices ).map( function ( key ) {
					var n = countOverrides( key );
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
						devices[ key ].label,
						n ? el( 'span', { className: 'mmf-devices__count' }, n ) : null
					);
				} )
			),

			el(
				'p',
				{ className: 'mmf-hint mmf-hint--auto' },
				__( 'Set the typeface and colours under \"Global type and colours\" and they apply to the whole menu. The sections below inherit from there; touch them only where something should differ.', 'seomedseb-auto-mega-menu' )
			),

			'base' !== device &&
				el(
					'p',
					{ className: 'mmf-hint mmf-hint--device' },
					__( 'You are editing overrides for this screen size only. Empty fields inherit from desktop.', 'seomedseb-auto-mega-menu' )
				),

			'base' === device &&
				el( Essentials, { target: target, setToken: setToken } ),

			Object.keys( groups ).map( function ( groupKey ) {
				var group = groups[ groupKey ];
				var values = target[ groupKey ] || {};
				var setCount = Object.keys( values ).length;

				return el(
					C.PanelBody,
					{
						key: groupKey,
						title: group.label + ( setCount ? ' (' + setCount + ')' : '' ),
						initialOpen: 'global' === groupKey,
					},
					group.help && el( 'p', { className: 'mmf-hint' }, group.help ),
					Object.keys( group.tokens ).map( function ( tokenKey ) {
						return el( TokenControl, {
							key: tokenKey,
							token: group.tokens[ tokenKey ],
							value: values[ tokenKey ],
							onChange: function ( v ) {
								setToken( groupKey, tokenKey, v );
							},
						} );
					} )
				);
			} )

		);
	}

	window.MMFStyle = {
		StylePanel: StylePanel,
		TokenControl: TokenControl,
		Labelled: Labelled,
	};
} )( window.wp );
