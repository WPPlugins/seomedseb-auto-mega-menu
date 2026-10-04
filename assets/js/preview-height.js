/**
 * Tells the builder how tall the preview grew, so its frame can follow.
 *
 * Loaded only on the preview request, which the builder opens in a frame.
 */
( function () {
			var send = function () {
				var nav = document.querySelector( '.mmf' );
				if ( ! nav ) { return; }
				var bottom = nav.offsetHeight;
				var open = document.querySelectorAll( '.mmf__item.is-open > .mmf__panel, .mmf__item.is-open > .mmf__sub' );
				Array.prototype.forEach.call( open, function ( p ) {
					var r = p.getBoundingClientRect();
					bottom = Math.max( bottom, r.bottom + window.scrollY );
				} );
				try {
					window.parent.postMessage( { ammPreviewHeight: Math.ceil( bottom ) }, '*' );
				} catch ( e ) {}
			};
			// Throttled, and only when the height actually changed: an
			// unthrottled reporter re-rendered the builder on every mouse
			// move, which restarted the frame's own layout each time.
			var last = 0;
			var timer = null;
			var guarded = function () {
				clearTimeout( timer );
				timer = setTimeout( function () {
					var before = last;
					send();
					void before;
				}, 120 );
			};

			var original = send;
			send = function () {
				var nav = document.querySelector( '.mmf' );
				if ( ! nav ) { return; }

				// An open drawer is fixed and fills the screen, so the frame
				// has to show the whole device height or you only ever see the
				// top of it — which looked exactly like a drawer that would
				// not scroll.
				if ( nav.classList.contains( 'is-drawer-open' ) ) {
					var full = Math.ceil( window.innerHeight );

					if ( Math.abs( full - last ) >= 4 ) {
						last = full;
						try {
							window.parent.postMessage( { ammPreviewHeight: full }, '*' );
						} catch ( e ) {}
					}

					return;
				}

				var bottom = nav.offsetHeight;
				var open = document.querySelectorAll( '.mmf__item.is-open > .mmf__panel, .mmf__item.is-open > .mmf__sub' );
				Array.prototype.forEach.call( open, function ( p ) {
					var r = p.getBoundingClientRect();
					bottom = Math.max( bottom, r.bottom + window.scrollY );
				} );
				bottom = Math.ceil( bottom );
				if ( Math.abs( bottom - last ) < 4 ) { return; }
				last = bottom;
				try {
					window.parent.postMessage( { ammPreviewHeight: bottom }, '*' );
				} catch ( e ) {}
			};
			void original;

			[ 'mouseover', 'mouseout', 'click', 'focusin', 'resize' ].forEach( function ( e ) {
				window.addEventListener( e, guarded, true );
			} );
			window.addEventListener( 'load', guarded );
			setTimeout( send, 120 );
			setTimeout( send, 800 );
		} )();
