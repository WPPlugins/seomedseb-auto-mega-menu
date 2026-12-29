/**
 * Auto Mega Menu — frontend behaviour.
 *
 * Dependency-free on purpose: this ships on every page of a live shop, so no
 * framework and no bundle. Animation is CSS-driven; JS only manages state,
 * focus and pointer semantics.
 */
( function () {
	'use strict';

	var instances = [];

	/* ------------------------------------------------------------- helpers */

	/**
	 * Focusable elements, in document order.
	 *
	 * Deliberately does not use offsetParent: it returns null for anything
	 * inside a fixed-position container, which is exactly what the mobile
	 * drawer is, and it needs a layout pass that is not always available.
	 * Skipping subtrees marked [hidden] is both sufficient and reliable.
	 */
	function focusables( root ) {
		return Array.prototype.filter.call(
			root.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])' ),
			function ( el ) {
				if ( el.closest( '[hidden]' ) ) {
					return false;
				}
				return ! el.hasAttribute( 'hidden' );
			}
		);
	}

	/**
	 * Hold the page still while a drawer is open, and put it back afterwards.
	 *
	 * Shared by every menu on the page and counted, because two menus closing
	 * one after the other must not unlock the page twice — the second unlock
	 * would restore a scroll position captured while the page was already
	 * pinned, which is zero.
	 */
	var scrollLocks = 0;
	var lockedAt = 0;

	function self_lockScroll() {
		scrollLocks++;

		if ( scrollLocks > 1 ) {
			return;
		}

		lockedAt = window.pageYOffset || document.documentElement.scrollTop || 0;

		var body = document.body;
		body.style.position = 'fixed';
		body.style.top = -lockedAt + 'px';
		body.style.left = '0';
		body.style.right = '0';
		body.style.width = '100%';
		document.documentElement.style.overflow = 'hidden';
	}

	function self_unlockScroll() {
		scrollLocks = Math.max( 0, scrollLocks - 1 );

		if ( scrollLocks > 0 ) {
			return;
		}

		var body = document.body;
		body.style.removeProperty( 'position' );
		body.style.removeProperty( 'top' );
		body.style.removeProperty( 'left' );
		body.style.removeProperty( 'right' );
		body.style.removeProperty( 'width' );
		document.documentElement.style.removeProperty( 'overflow' );

		window.scrollTo( 0, lockedAt );
	}

	/**
	 * Forget where a panel stood, which also takes a hidden one off the page.
	 *
	 * @param {Element} panel Panel.
	 */
	function clearAway( panel ) {
		panel.classList.remove( 'is-closing' );
		panel.style.removeProperty( 'left' );
		panel.style.removeProperty( 'right' );
		panel.style.removeProperty( 'width' );
	}

	/**
	 * How long an element's slowest transition takes, in milliseconds.
	 *
	 * @param {Element} el Element.
	 * @return {number}
	 */
	function slowest( el ) {
		var style = window.getComputedStyle( el );
		var ms = function ( value ) {
			return String( value || '' ).split( ',' ).map( function ( part ) {
				var n = parseFloat( part ) || 0;
				return /ms\s*$/.test( part ) ? n : n * 1000;
			} );
		};
		var lasts = ms( style.transitionDuration );
		var waits = ms( style.transitionDelay );

		return Math.max.apply( null, lasts.map( function ( n, i ) {
			return n + ( waits[ i % waits.length ] || 0 );
		} ) );
	}

	function Menu( root ) {
		this.root = root;
		this.trigger = root.dataset.trigger || 'hover';
		this.hoverDelay = parseInt( root.dataset.hoverDelay, 10 ) || 0;
		this.closeDelay = parseInt( root.dataset.closeDelay, 10 ) || 0;
		this.breakpoint = parseInt( root.dataset.breakpoint, 10 ) || 1024;
		this.mq = window.matchMedia( '(max-width:' + this.breakpoint + 'px)' );
		this.openTimer = null;
		this.closeTimer = null;
		this.isMobile = false;

		// Set by a pointerdown of type touch/pen, cleared by a real mouse move.
		// Tracked per interaction rather than once at load, because hybrid
		// laptops are both at different moments.
		this.touchMode = false;

		this.burger = root.querySelector( '.mmf__burger' );
		this.viewport = root.querySelector( '.mmf__viewport' );
		this.overlay = root.querySelector( '.mmf__overlay' );
		this.closeBtn = root.querySelector( '.mmf__close' );
		this.lastFocus = null;

		// Tells the stylesheet to stop collapsing the bar on viewport width.
		// From here the breakpoint is decided by measuring the menu's own
		// container, which is the only reliable figure inside an embedded page.
		root.classList.add( 'mmf--js' );

		this.bind();
		this.bindDrill();
		this.markCurrent();
		this.bindSticky();
		this.syncViewport();
		this.watchColumns();

		// Images outside any panel — a logo, a picture on a top-level link —
		// are on screen from the start. In the builder's preview the panels
		// are shown without being opened, so there every image is wanted.
		this.loadImages( root, ! root.closest( '#amm-preview-stage' ) );

		this.bindPanels();
	}

	/* ---------------------------------------------- panels in their own file */

	/**
	 * Decide when to fetch the panels, if they are kept in a file.
	 *
	 * The page has the bar, and a plain list of links in each closed panel.
	 * The panels as they should look come from one static file. It is fetched
	 * when the page is done and the browser has nothing better to do, so it
	 * competes with nothing — and at once when a pointer, a finger or the
	 * keyboard reaches the menu before that.
	 */
	Menu.prototype.bindPanels = function () {
		if ( ! this.root.getAttribute( 'data-mmf-src' ) || ! this.viewport || ! window.fetch || ! window.DOMParser ) {
			return;
		}

		var self = this;
		var go = function () {
			self.loadPanels();
		};

		[ 'pointerenter', 'pointerdown', 'touchstart', 'focusin' ].forEach( function ( type ) {
			self.root.addEventListener( type, go, { passive: true } );
		} );

		// Someone saving data gets the file when they ask for the menu, not
		// before.
		var link = window.navigator.connection;

		if ( link && link.saveData ) {
			return;
		}

		var whenIdle = function () {
			if ( window.requestIdleCallback ) {
				window.requestIdleCallback( go, { timeout: 3000 } );
			} else {
				setTimeout( go, 800 );
			}
		};

		if ( 'complete' === document.readyState ) {
			whenIdle();
		} else {
			window.addEventListener( 'load', whenIdle, { once: true } );
		}
	};

	/**
	 * Fetch the panels and put them in place. Safe to call at any time.
	 *
	 * Anything that goes wrong leaves the plain links standing, and the next
	 * time someone reaches for the menu it is tried again.
	 */
	Menu.prototype.loadPanels = function () {
		if ( this.panelsBusy || this.panelsDone ) {
			return;
		}

		// A server that is down is not asked again at every movement.
		if ( this.panelsFailedAt && Date.now() - this.panelsFailedAt < 5000 ) {
			return;
		}

		this.panelsBusy = true;

		var self = this;

		// "no-cache" does not mean "do not cache": the browser keeps its copy
		// and asks whether it is still current, which is one short answer. The
		// address never changes, so without this a server that lets browsers
		// keep HTML for a week would show last week's categories.
		window.fetch( this.root.getAttribute( 'data-mmf-src' ), { cache: 'no-cache', credentials: 'same-origin' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}

				return response.text();
			} )
			.then( function ( text ) {
				var body = new window.DOMParser().parseFromString( text, 'text/html' ).body;

				// A login page, an error page, or a file of another shape.
				if ( ! body || body.getAttribute( 'data-mmf-format' ) !== self.root.getAttribute( 'data-mmf-format' ) ) {
					throw new Error( 'format' );
				}

				self.panelsDone = true;
				self.fillPanels( body );
			} )
			.catch( function () {
				self.panelsFailedAt = Date.now();
			} )
			.then( function () {
				self.panelsBusy = false;
			} );
	};

	/**
	 * Swap the plain links for the real panels.
	 *
	 * @param {Element} body Parsed file.
	 */
	Menu.prototype.fillPanels = function ( body ) {
		var self = this;
		var ready = {};

		Array.prototype.forEach.call( body.children, function ( part ) {
			ready[ part.getAttribute( 'data-mmf-panel' ) ] = part;
		} );

		// Asked of the drawer, not of the root: it may be standing in <body>.
		Array.prototype.forEach.call( this.viewport.querySelectorAll( '.mmf__panel[data-mmf-panel]' ), function ( panel ) {
			var part = ready[ panel.getAttribute( 'data-mmf-panel' ) ];
			var inner = panel.querySelector( ':scope > .mmf__panel-inner' );

			if ( ! part || ! inner ) {
				return;
			}

			// A keyboard user may already be standing on one of the plain links.
			var held = inner.contains( document.activeElement ) ? document.activeElement : null;
			var href = held ? held.getAttribute( 'href' ) : '';
			var fresh = document.createDocumentFragment();

			while ( part.firstChild ) {
				fresh.appendChild( document.importNode( part.firstChild, true ) );
				part.removeChild( part.firstChild );
			}

			// Added before the old goes, so focus has somewhere to move to: let
			// it fall to <body> and the panel closes under the reader's hands.
			var old = Array.prototype.slice.call( inner.childNodes );
			inner.insertBefore( fresh, inner.firstChild );

			if ( held ) {
				var same = Array.prototype.filter.call( inner.querySelectorAll( 'a[href]' ), function ( a ) {
					return -1 === old.indexOf( a ) && ! a.closest( '.mmf__plain' ) && a.getAttribute( 'href' ) === href;
				} )[ 0 ] || inner.querySelector( 'a[href]' );

				if ( same ) {
					same.focus( { preventScroll: true } );
				}
			}

			old.forEach( function ( node ) {
				inner.removeChild( node );
			} );

			panel.removeAttribute( 'data-mmf-panel' );

			Array.prototype.forEach.call( inner.querySelectorAll( '.mmf__item--panel, .mmf__item--sub' ), function ( item ) {
				self.bindItem( item );
			} );

			if ( panel.classList.contains( 'mmf__panel--layout-flyout' ) ) {
				Array.prototype.forEach.call( panel.querySelectorAll( '.mmf__col' ), function ( col ) {
					self.bindFlyout( col );
				} );
			}

			self.watchColumns( panel );

			// Already open: finish what open() would have done.
			if ( ! panel.hidden ) {
				self.loadImages( panel, false );

				if ( ! self.isMobile ) {
					self.reposition( panel.parentElement, panel );
				}

				self.updateScrollHint( panel );
			}
		} );

		this.bindDrill();
		this.applyMobileOrder();
		this.markCurrent();
	};

	/* ---------------------------------------------------------- pointer type */

	/**
	 * Tell the stylesheet how wide the page is, without the scrollbar.
	 *
	 * 100vw includes it. Only a menu whose bar runs edge to edge needs this.
	 */
	Menu.prototype.syncPageWidth = function () {
		var width = document.documentElement.clientWidth;

		if ( width && width !== this.pageWidth ) {
			this.pageWidth = width;
			this.root.style.setProperty( '--mmf-vw', width + 'px' );
		}
	};

	Menu.prototype.bindPointerType = function () {
		var self = this;

		this.root.addEventListener(
			'pointerdown',
			function ( e ) {
				self.touchMode = 'touch' === e.pointerType || 'pen' === e.pointerType;
			},
			true
		);

		// A genuine mouse movement means we are back on a pointing device.
		this.root.addEventListener(
			'pointermove',
			function ( e ) {
				if ( 'mouse' === e.pointerType ) {
					self.touchMode = false;
				}
			},
			true
		);
	};

	/* ------------------------------------------------------------- binding */

	Menu.prototype.bind = function () {
		var self = this;

		this.bindPointerType();

		var onChange = function () {
			self.syncViewport();
		};

		if ( this.mq.addEventListener ) {
			this.mq.addEventListener( 'change', onChange );
		} else {
			this.mq.addListener( onChange );
		}

		// matchMedia and window.resize only describe the top-level viewport.
		// When the menu's own container changes size — inside an iframe, a
		// builder canvas, a split view, or any embedded context — neither
		// event fires, and the menu stays in whichever mode it booted in.
		// Watching the element itself is the only reliable signal.
		if ( 'ResizeObserver' in window ) {
			var lastWidth = this.root.offsetWidth;

			this.observer = new ResizeObserver( function () {
				var width = self.root.offsetWidth;

				if ( Math.abs( width - lastWidth ) < 2 ) {
					return;
				}

				lastWidth = width;
				self.syncViewport();
			} );

			this.observer.observe( this.root );
		}

		window.addEventListener( 'resize', onChange );

		// A page that grows long enough to need a scrollbar gets narrower
		// without any resize event.
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( function () {
				self.syncPageWidth();
			} ).observe( document.documentElement );
		}

		// And on scroll, because that is when a sticky header earns its
		// transform.
		//
		// A transform on any ancestor makes it the containing block for the
		// fixed drawer, and the drawer — parked one screen to the right while
		// closed — stops costing nothing and becomes a screen's width of page
		// that can be scrolled into. Checking only at load and on resize
		// missed exactly the case that matters: a header that is ordinary at
		// the top of the page and transformed the moment anyone scrolls.
		//
		// Nothing is moved unless the answer has changed, and the check is a
		// walk up a handful of ancestors, so this is cheap enough to run on a
		// frame.
		var captureFrame = 0;
		var wasCaptured = null;

		var watchCapture = function () {
			if ( captureFrame ) {
				return;
			}

			captureFrame = window.requestAnimationFrame( function () {
				captureFrame = 0;

				var now = self.isCaptured();

				if ( now === wasCaptured ) {
					return;
				}

				wasCaptured = now;

				if ( now ) {
					self.enterPortal();
				} else {
					self.leavePortal();
				}
			} );
		};

		window.addEventListener( 'scroll', watchCapture, { passive: true } );
		window.addEventListener( 'orientationchange', onChange );

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '.mmf__item--panel, .mmf__item--sub' ),
			function ( item ) {
				self.bindItem( item );
			}
		);

		// Flyout columns behave like nested menus, so they need the same
		// treatment rather than relying on :hover in CSS.
		Array.prototype.forEach.call(
			this.root.querySelectorAll( '.mmf__panel--layout-flyout .mmf__col' ),
			function ( col ) {
				self.bindFlyout( col );
			}
		);

		if ( this.burger ) {
			this.burger.addEventListener( 'click', function () {
				self.toggleDrawer();
			} );
		}
		if ( this.closeBtn ) {
			this.closeBtn.addEventListener( 'click', function () {
				if ( self.settling() ) {
					return;
				}

				self.closeDrawer();
			} );
		}
		if ( this.overlay ) {
			this.overlay.addEventListener( 'click', function () {
				if ( self.settling() ) {
					return;
				}

				self.closeDrawer();
			} );
		}

		this.root.addEventListener( 'keydown', function ( e ) {
			self.onKeyDown( e );
		} );

		// A tap or click anywhere else closes what is open.
		// Captured before any handler runs, so a close always knows which touch
		// it belongs to.
		document.addEventListener(
			'pointerdown',
			function () {
				self.pointerDownAt = Date.now();
			},
			true
		);

		document.addEventListener( 'pointerdown', function ( e ) {
			if ( self.settling() ) {
				return;
			}

			if ( ! self.root.contains( e.target ) ) {
				self.closeAll();
			}
		} );

		// Closing on scroll stops a panel hanging over unrelated content.
		var resizeTimer = null;
		var refit = function () {
			// A drawer's levels are placed by the stylesheet alone.
			if ( self.isMobile ) {
				return;
			}

			Array.prototype.forEach.call(
				self.root.querySelectorAll( '.mmf__item.is-open' ),
				function ( item ) {
					var panel = self.panelOf( item );
					if ( panel ) {
						self.reposition( item, panel );
					}
				}
			);
		};

		window.addEventListener( 'resize', function () {
			// At once, so that nothing hangs over the edge while the window is
			// dragged, and again when it has settled.
			self.dropFading();
			refit();
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( function () {
				if ( self.root.classList.contains( 'is-drawer-open' ) ) {
					self.placeCloseAtBurger();
				}

				refit();
			}, 120 );
		} );

		window.addEventListener(
			'scroll',
			function () {
				if ( ! self.isMobile && self.root.querySelector( '.is-open' ) ) {
					self.closeAll();
				}
			},
			{ passive: true }
		);
	};

	Menu.prototype.bindItem = function ( item ) {
		var self = this;
		var link = item.querySelector( ':scope > .mmf__link' );
		var toggle = item.querySelector( ':scope > .mmf__toggle' );

		item.addEventListener( 'mouseenter', function () {
			if ( self.isMobile || self.touchMode || 'hover' !== self.trigger ) {
				return;
			}
			clearTimeout( self.closeTimer );
			self.openTimer = setTimeout( function () {
				self.closeSiblings( item );
				self.open( item );
			}, self.hoverDelay );
		} );

		item.addEventListener( 'mouseleave', function () {
			if ( self.isMobile || self.touchMode || 'hover' !== self.trigger ) {
				return;
			}
			clearTimeout( self.openTimer );
			self.closeTimer = setTimeout( function () {
				self.close( item );
			}, self.closeDelay );
		} );

		if ( link ) {
			link.addEventListener( 'click', function ( e ) {
				if ( self.isMobile ) {
					// The whole row opens the level below. Hitting a 24px arrow
					// on a phone is a poor target, and a first tap that leaves
					// the page makes the sub-categories unreachable.
					if ( 'link' !== self.root.dataset.mobileTap && self.panelOf( item ) ) {
						e.preventDefault();

						if ( item.classList.contains( 'is-open' ) ) {
							self.close( item );
						} else {
							self.closeSiblings( item );
							self.open( item );
						}
					}

					return;
				}

				var wantsOpen = 'click' === self.trigger || self.touchMode;

				if ( ! wantsOpen ) {
					return;
				}

				// First tap opens, second follows the link. Without this a
				// hover menu is simply unopenable on a touch screen.
				if ( ! item.classList.contains( 'is-open' ) ) {
					e.preventDefault();
					self.closeSiblings( item );
					self.open( item );
				}
			} );
		}

		if ( toggle ) {
			toggle.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();

				if ( item.classList.contains( 'is-open' ) ) {
					self.close( item );
					return;
				}

				self.closeSiblings( item );
				self.open( item );

				// A newly revealed level should start at the top and take
				// focus, or a drill-down leaves you halfway down a list.
				if ( self.isMobile ) {
					var panel = self.panelOf( item );

					if ( panel ) {
						panel.scrollTop = 0;

						var back = panel.querySelector( ':scope > .mmf__drill-back' );

						if ( back ) {
							back.focus( { preventScroll: true } );
						}
					}
				}
			} );
		}

		item.addEventListener( 'focusin', function () {
			// Escape puts focus back on the item it just closed. That is not
			// someone arriving at it, and opening it again is why Escape used
			// to look as if it did nothing.
			if ( self.returningTo === item ) {
				return;
			}

			if ( ! self.isMobile && ! self.touchMode ) {
				clearTimeout( self.closeTimer );
				self.open( item );
			}
		} );

		item.addEventListener( 'focusout', function ( e ) {
			if ( self.isMobile ) {
				return;
			}
			if ( ! item.contains( e.relatedTarget ) ) {
				self.close( item );
			}
		} );
	};

	/**
	 * Flyout columns: open on hover for a mouse, on tap for touch, and on
	 * ArrowRight or Enter for a keyboard.
	 */
	/**
	 * Drill-down navigation on mobile.
	 *
	 * Each level slides in over the last with a back button, instead of an
	 * accordion. On a shop with 150 categories an accordion becomes a very
	 * long scroll very quickly; this keeps one screen of choices at a time.
	 */
	Menu.prototype.bindDrill = function () {
		var hybrid = this.root.classList.contains( 'mmf--mobilenav-hybrid' );
		var full   = this.root.classList.contains( 'mmf--mobilenav-drill' );

		if ( ! hybrid && ! full ) {
			return;
		}

		var self = this;

		// Hybrid is the pattern large shops settle on: the first tap moves you
		// to a screen for that department, and everything inside it opens in
		// place. One screen of choices at a time, without a back button for
		// every small group.
		var scope = hybrid
			? this.root.querySelectorAll( '.mmf__bar > .mmf__item--panel, .mmf__bar > .mmf__item--sub' )
			: this.root.querySelectorAll( '.mmf__item--panel, .mmf__item--sub' );

		Array.prototype.forEach.call(
			scope,
			function ( item ) {
				var panel = self.panelOf( item );

				if ( ! panel || panel.querySelector( ':scope > .mmf__drill-back' ) ) {
					return;
				}

				var link = item.querySelector( ':scope > .mmf__link' );
				var label = link ? link.textContent.trim() : '';

				item.classList.add( 'mmf__item--drill' );

				var back = document.createElement( 'button' );
				back.type = 'button';
				back.className = 'mmf__drill-back';
				back.textContent = ( window.SEOMAUMEi18n && window.SEOMAUMEi18n.back ) || 'Back';

				// The department name is repeated as a heading, so you always
				// know which screen you are on.
				var heading = document.createElement( 'span' );
				heading.className = 'mmf__drill-title';
				heading.textContent = label;

				back.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					self.close( item );

					if ( link ) {
						link.focus();
					}
				} );

				panel.insertBefore( heading, panel.firstChild );
				panel.insertBefore( back, panel.firstChild );
			}
		);
	};

	Menu.prototype.bindFlyout = function ( col ) {
		var self = this;
		var heading = col.querySelector( '.mmf__heading' );
		var list = col.querySelector( ':scope > .mmf__list' );

		if ( ! heading || ! list ) {
			return;
		}

		heading.setAttribute( 'aria-expanded', 'false' );
		heading.setAttribute( 'aria-haspopup', 'true' );

		var open = function () {
			Array.prototype.forEach.call( col.parentElement.children, function ( sib ) {
				sib.classList.remove( 'is-open' );
				var h = sib.querySelector( '.mmf__heading' );
				if ( h ) {
					h.setAttribute( 'aria-expanded', 'false' );
				}
			} );
			col.classList.add( 'is-open' );
			heading.setAttribute( 'aria-expanded', 'true' );
		};

		var close = function () {
			col.classList.remove( 'is-open' );
			heading.setAttribute( 'aria-expanded', 'false' );
		};

		col.addEventListener( 'mouseenter', function () {
			if ( ! self.touchMode && ! self.isMobile ) {
				open();
			}
		} );

		col.addEventListener( 'mouseleave', function () {
			if ( ! self.touchMode && ! self.isMobile ) {
				close();
			}
		} );

		heading.addEventListener( 'click', function ( e ) {
			if ( self.isMobile ) {
				return;
			}
			if ( ( self.touchMode || 'click' === self.trigger ) && ! col.classList.contains( 'is-open' ) ) {
				e.preventDefault();
				open();
			}
		} );

		heading.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowRight' === e.key ) {
				e.preventDefault();
				open();
				var first = list.querySelector( 'a' );
				if ( first ) {
					first.focus();
				}
			} else if ( 'ArrowLeft' === e.key ) {
				close();
			}
		} );

		list.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowLeft' === e.key || 'Escape' === e.key ) {
				e.preventDefault();
				close();
				self.returningTo = col;
				heading.focus();
				self.returningTo = null;
			}
		} );

		col.addEventListener( 'focusin', function () {
			if ( ! self.isMobile && self.returningTo !== col ) {
				open();
			}
		} );
	};

	/* ------------------------------------------------------------ keyboard */

	Menu.prototype.topLinks = function () {
		if ( ! this.viewport ) {
			return [];
		}

		// Asked of the drawer itself, not of the menu root: once the drawer is
		// portalled to <body> it is no longer a descendant of the root, and a
		// path-based query would quietly return nothing — leaving the menu
		// with no keyboard navigation and no error to explain it.
		return Array.prototype.slice.call(
			this.viewport.querySelectorAll( ':scope > .mmf__bar > .mmf__item > .mmf__link' )
		);
	};

	Menu.prototype.onKeyDown = function ( e ) {
		var self = this;
		var target = e.target;
		var item = target.closest ? target.closest( '.mmf__item' ) : null;
		var topLink = target.closest ? target.closest( '.mmf__bar > .mmf__item > .mmf__link' ) : null;

		if ( 'Escape' === e.key ) {
			if ( this.root.classList.contains( 'is-drawer-open' ) ) {
				this.closeDrawer();
				return;
			}

			// Close the open panel and put focus back where it came from, so a
			// keyboard user is never left stranded inside a closed panel.
			var openItem = target.closest ? target.closest( '.mmf__item.is-open' ) : null;

			if ( openItem ) {
				var owner = openItem.querySelector( ':scope > .mmf__link' );
				this.close( openItem );
				if ( owner ) {
					this.returningTo = openItem;
					owner.focus();
					this.returningTo = null;
				}
				return;
			}

			this.closeAll();
			return;
		}

		// Tab must be trapped inside an open mobile drawer.
		if ( 'Tab' === e.key && this.root.classList.contains( 'is-drawer-open' ) ) {
			this.trapTab( e );
			return;
		}

		// Moving along the top bar.
		if ( topLink && ( 'ArrowRight' === e.key || 'ArrowLeft' === e.key ) ) {
			e.preventDefault();
			var links = this.topLinks();
			var i = links.indexOf( topLink );
			var next = 'ArrowRight' === e.key ? i + 1 : i - 1;

			if ( next < 0 ) {
				next = links.length - 1;
			}
			if ( next >= links.length ) {
				next = 0;
			}

			this.closeAll();
			links[ next ].focus();
			return;
		}

		if ( topLink && ( 'Home' === e.key || 'End' === e.key ) ) {
			e.preventDefault();
			var all = this.topLinks();
			all[ 'Home' === e.key ? 0 : all.length - 1 ].focus();
			return;
		}

		// Opening a panel and stepping into it.
		if ( 'ArrowDown' === e.key && topLink && item ) {
			var panel = this.panelOf( item );

			if ( panel ) {
				e.preventDefault();
				this.closeSiblings( item );
				this.open( item );

				var first = panel.querySelector( 'a, button' );
				if ( first ) {
					first.focus();
				}
				return;
			}
		}

		// Stepping through the links inside an open panel.
		if ( ! topLink && ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) ) {
			var container = target.closest ? target.closest( '.mmf__panel, .mmf__sub' ) : null;

			if ( container ) {
				var list = focusables( container );
				var at = list.indexOf( target );

				if ( at > -1 ) {
					e.preventDefault();
					var to = 'ArrowDown' === e.key ? at + 1 : at - 1;

					if ( to < 0 ) {
						// Stepping up past the first link returns to the item.
						var parentItem = container.closest( '.mmf__item' );
						var owner2 = parentItem && parentItem.querySelector( ':scope > .mmf__link' );
						if ( owner2 ) {
							owner2.focus();
						}
						return;
					}

					if ( to < list.length ) {
						list[ to ].focus();
					}
				}
			}
		}

		unused( self );
	};

	/** Keeps linters quiet about the captured reference above. */
	function unused() {}

	/**
	 * Keep Tab inside the drawer while it is open.
	 */
	Menu.prototype.trapTab = function ( e ) {
		var viewport = this.viewport;
		var list = focusables( viewport );

		if ( ! list.length ) {
			return;
		}

		var first = list[ 0 ];
		var last = list[ list.length - 1 ];

		if ( e.shiftKey && document.activeElement === first ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	};

	/* --------------------------------------------------------- open / close */

	Menu.prototype.panelOf = function ( item ) {
		return item.querySelector( ':scope > .mmf__panel, :scope > .mmf__sub' );
	};

	Menu.prototype.open = function ( item ) {
		var panel = this.panelOf( item );

		if ( ! panel || item.classList.contains( 'is-open' ) ) {
			return;
		}

		// The bar moves: sticky headers, scrolled pages, announcement rows
		// that close. The room below it is only knowable now.
		this.syncPanelRoom();

		item.classList.add( 'is-open' );

		// At rest a closed panel is not laid out at all, and something that
		// is not laid out has nothing to animate from. So it is put in place
		// first, still invisible, and shown after that.
		clearTimeout( panel.__mmfAway );

		if ( ! this.isMobile && ! panel.classList.contains( 'is-closing' ) ) {
			panel.classList.add( 'is-closing' );
			void panel.offsetWidth;
		}

		panel.hidden = false;
		panel.classList.remove( 'is-closing' );

		var link = item.querySelector( ':scope > .mmf__link' );
		var toggle = item.querySelector( ':scope > .mmf__toggle' );

		if ( link ) {
			link.setAttribute( 'aria-expanded', 'true' );
		}
		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', 'true' );
		}

		if ( ! this.isMobile ) {
			this.reposition( item, panel );
		}

		this.loadImages( panel, false );
		this.updateScrollHint( panel );
	};

	/**
	 * Show that a panel has more content below the fold.
	 *
	 * A capped panel scrolls correctly, but with nothing marking the cut it
	 * simply looks as though categories are missing. This adds a soft fade and
	 * an arrow at the bottom edge, which disappear once the end is reached.
	 */
	/**
	 * Put back the addresses of the images held back in a part of the menu.
	 *
	 * The server sends menu images with their src, srcset and sizes moved
	 * into data- attributes: native lazy loading cannot tell a closed panel
	 * from an open one, because a closed panel is hidden but still laid out
	 * below the bar, and so every image in every panel was fetched on page
	 * load. Here they are fetched when the panel they are in opens, and no
	 * sooner.
	 *
	 * @param {Element} scope       Where to look.
	 * @param {boolean} outsidePanels Only images that are not inside a panel.
	 */
	Menu.prototype.loadImages = function ( scope, outsidePanels ) {
		var imgs = scope.querySelectorAll( 'img[data-mmf-defer]' );
		var pending = false;

		// fitColumns() removes empty columns, but only looks again when a row's
		// width changes. Pictures arriving change the height of the groups
		// instead: measured on a live shop, seven groups were laid out in five
		// columns while their thumbnails were still missing, then fitted in
		// four once they came — and the fifth stood empty, because the width
		// had not moved. So each arrival asks the rows to fit again, once per
		// frame however many pictures land together.
		var refit = function () {
			if ( pending ) {
				return;
			}
			pending = true;

			var run = function () {
				pending = false;
				var host = scope.closest( '.mmf__panel' ) || scope;

				Array.prototype.forEach.call( host.querySelectorAll( '.mmf__row' ), function ( row ) {
					row.__mmfFitWidth = 0;
					fitColumns( row );
				} );
			};

			if ( window.requestAnimationFrame ) {
				window.requestAnimationFrame( run );
			} else {
				setTimeout( run, 16 );
			}
		};

		Array.prototype.forEach.call( imgs, function ( img ) {
			if ( outsidePanels && img.closest( '.mmf__panel, .mmf__sub' ) ) {
				return;
			}

			img.addEventListener( 'load', refit, { once: true } );

			var sizes = img.getAttribute( 'data-sizes' );
			var srcset = img.getAttribute( 'data-srcset' );
			var src = img.getAttribute( 'data-src' );

			// All three are set in one go; the browser chooses a file only
			// after this task, so it sees the width and the candidates together.
			if ( sizes ) {
				// "auto" makes the browser size a 44px thumbnail as though it
				// filled the screen, and fetch the largest file in the srcset.
				img.setAttribute( 'sizes', sizes.replace( /^\s*auto\s*,\s*/i, '' ) );
			}
			if ( srcset ) {
				img.setAttribute( 'srcset', srcset );
			}
			if ( src ) {
				img.setAttribute( 'src', src );
			}

			img.removeAttribute( 'data-sizes' );
			img.removeAttribute( 'data-srcset' );
			img.removeAttribute( 'data-src' );
			img.removeAttribute( 'data-mmf-defer' );
		} );
	};

	Menu.prototype.updateScrollHint = function ( panel ) {
		if ( ! panel ) {
			return;
		}

		var self = this;

		var refresh = function () {
			var overflowing = panel.scrollHeight > panel.clientHeight + 2;

			panel.classList.toggle( 'mmf__panel--more', overflowing );

			if ( ! overflowing ) {
				panel.classList.remove( 'is-at-end' );
				return;
			}

			var atEnd = panel.scrollTop + panel.clientHeight >= panel.scrollHeight - 4;
			panel.classList.toggle( 'is-at-end', atEnd );
		};

		if ( ! panel.querySelector( ':scope > .mmf__scroll-hint' ) ) {
			var hint = document.createElement( 'div' );
			hint.className = 'mmf__scroll-hint';
			hint.setAttribute( 'aria-hidden', 'true' );
			panel.appendChild( hint );
		}

		if ( ! panel.dataset.mmfScrollBound ) {
			panel.dataset.mmfScrollBound = '1';
			panel.addEventListener( 'scroll', refresh, { passive: true } );

			// The panel animates in, so its height is wrong until the
			// transition finishes. Listening for that is exact; the timers
			// below are only a fallback for when no transition runs.
			panel.addEventListener( 'transitionend', refresh );

			if ( 'ResizeObserver' in window ) {
				// Watch the CONTENT, not the panel. The panel's height is
				// pinned by max-height, so it never changes as thumbnails
				// load — which is exactly when a panel starts overflowing.
				var content = panel.querySelector( '.mmf__panel-inner' ) || panel;
				new ResizeObserver( refresh ).observe( content );
			}

			// The panel's images have just been given their addresses by
			// loadImages(); as each one arrives the content grows, so the
			// overflow hint is measured again.
			Array.prototype.forEach.call( panel.querySelectorAll( 'img' ), function ( img ) {
				if ( ! img.complete ) {
					img.addEventListener( 'load', refresh, { once: true } );
				}
			} );
		}

		if ( window.requestAnimationFrame ) {
			window.requestAnimationFrame( refresh );
		}

		setTimeout( refresh, 30 );
		setTimeout( refresh, 260 );
		setTimeout( refresh, 600 );

		void self;
	};

	/**
	 * Take panels that are still fading off the page at once.
	 *
	 * For when the window changes under them: where they stood no longer fits.
	 */
	Menu.prototype.dropFading = function () {
		Array.prototype.forEach.call( ( this.viewport || this.root ).querySelectorAll( '.is-closing' ), function ( panel ) {
			clearTimeout( panel.__mmfAway );
			clearAway( panel );
		} );
	};

	/**
	 * Hide a panel, and take it off the page once it has faded.
	 *
	 * A panel that is merely invisible still counts towards the width of the
	 * page. Closed panels hung over the right edge and gave shops a sideways
	 * scrollbar: a few pixels for a full-width one, because 100vw includes the
	 * scrollbar, and hundreds for a fixed-width one under the last item.
	 *
	 * Where it stood is kept until then, so that it fades where it was.
	 *
	 * @param {Element} panel Panel.
	 */
	Menu.prototype.putAway = function ( panel ) {
		var wait = this.isMobile ? 0 : slowest( panel );

		clearTimeout( panel.__mmfAway );

		if ( ! wait ) {
			panel.hidden = true;
			clearAway( panel );
			return;
		}

		panel.classList.add( 'is-closing' );
		panel.hidden = true;
		panel.__mmfAway = setTimeout( function () {
			clearAway( panel );
		}, wait + 40 );
	};

	Menu.prototype.close = function ( item ) {
		var panel = this.panelOf( item );

		if ( ! panel ) {
			return;
		}

		item.classList.remove( 'is-open', 'mmf__item--flip' );

		if ( ! panel.hidden ) {
			this.putAway( panel );
		}

		var link = item.querySelector( ':scope > .mmf__link' );
		var toggle = item.querySelector( ':scope > .mmf__toggle' );

		if ( link ) {
			link.setAttribute( 'aria-expanded', 'false' );
		}
		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', 'false' );
		}

		var self = this;
		Array.prototype.forEach.call( item.querySelectorAll( '.is-open' ), function ( child ) {
			if ( child.classList.contains( 'mmf__item' ) ) {
				self.close( child );
			} else {
				child.classList.remove( 'is-open' );
			}
		} );
	};

	Menu.prototype.closeSiblings = function ( item ) {
		var self = this;
		var parent = item.parentElement;

		if ( ! parent ) {
			return;
		}

		Array.prototype.forEach.call( parent.children, function ( sib ) {
			if ( sib !== item && sib.classList.contains( 'is-open' ) ) {
				self.close( sib );
			}
		} );
	};

	Menu.prototype.closeAll = function () {
		var self = this;
		Array.prototype.forEach.call( this.root.querySelectorAll( '.is-open' ), function ( item ) {
			if ( item.classList.contains( 'mmf__item' ) ) {
				self.close( item );
			} else {
				item.classList.remove( 'is-open' );
			}
		} );
	};

	/**
	 * Keep panels inside the viewport.
	 */
	/**
	 * A flowing panel never shows an empty column.
	 *
	 * A panel that is not pinned flows its groups through CSS columns: a
	 * minimum width and a maximum count, and the browser decides how many fit.
	 * It does not decide how many it can fill. Groups are kept whole, and when
	 * seven whole groups do not divide into five columns the browser lays out
	 * five and leaves the last one empty. On a live shop, from about 1,300
	 * pixels wide, the panel stood a fifth empty on the right while its
	 * content ran off the bottom.
	 *
	 * Pinned panels had the same fault as a grid and were fixed there. This is
	 * the flowing case: once the browser has laid a row out, the count is set
	 * to the columns it actually used, so they widen to fill the panel. Order
	 * is untouched, and it is measured again whenever the row's width changes.
	 */
	function fitColumns( row ) {
		var cs = window.getComputedStyle( row );

		if ( 'block' !== cs.display || 'auto' === cs.columnWidth ) {
			return;
		}

		var width = Math.round( row.clientWidth );

		// Hidden, or already fitted at this width.
		if ( ! width || row.__mmfFitWidth === width ) {
			return;
		}

		row.style.removeProperty( 'column-count' );

		var gap = parseFloat( cs.columnGap ) || 0;

		// Fewer columns means wider ones, and wider ones can settle into fewer
		// still; three rounds is more than a real panel has needed.
		for ( var pass = 0; pass < 3; pass++ ) {
			var lefts = {};
			var first = null;

			Array.prototype.forEach.call( row.children, function ( col ) {
				if ( ! col.classList || ! col.classList.contains( 'mmf__col' ) ) {
					return;
				}

				var r = col.getBoundingClientRect();

				if ( r.width ) {
					lefts[ Math.round( r.left ) ] = true;
					first = first || r;
				}
			} );

			if ( ! first ) {
				break;
			}

			var used = Object.keys( lefts ).length;
			var laid = Math.round( ( width + gap ) / ( first.width + gap ) );

			if ( used >= laid ) {
				break;
			}

			row.style.columnCount = String( used );
		}

		row.__mmfFitWidth = width;
	}

	Menu.prototype.watchColumns = function ( panel ) {
		var rows = panel
			? panel.querySelectorAll( '.mmf__row' )
			: this.root.querySelectorAll( '.mmf__panel .mmf__row' );

		if ( ! rows.length || ! ( 'ResizeObserver' in window ) ) {
			return;
		}

		// A row's width changes when its panel opens, when the window changes,
		// and when the menu becomes a drawer; a fit changes only its height,
		// so this does not feed itself.
		var watcher = new window.ResizeObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				fitColumns( entry.target );
			} );
		} );

		Array.prototype.forEach.call( rows, function ( row ) {
			watcher.observe( row );
		} );
	};

	Menu.prototype.reposition = function ( item, panel ) {
		// A full-width panel must line up with the window, not with whatever
		// happens to be its containing block. CSS gets close; this makes it
		// exact, including inside an iframe or a transformed ancestor.
		if ( panel.classList.contains( 'mmf__panel--full' ) ) {
			panel.style.removeProperty( 'left' );
			panel.style.removeProperty( 'width' );

			var host = panel.offsetParent || this.root;

			// left is measured from the containing block's *padding* edge, not
			// its outer edge, so a one-pixel border on the menu moved the whole
			// panel one pixel right: a hairline gap down the left of the screen
			// and the same amount hanging off the right. clientLeft is exactly
			// that border.
			var hostLeft = host.getBoundingClientRect().left + host.clientLeft;

			// clientWidth, not 100vw: the viewport unit counts the scrollbar,
			// so on any page long enough to scroll the panel was wider than the
			// space and added a horizontal scrollbar of its own.
			var vw = document.documentElement.clientWidth;

			// Not rounded: half a pixel the wrong way is a scrollbar.
			panel.style.left = -hostLeft + 'px';
			panel.style.width = vw + 'px';
			return;
		}

		panel.style.removeProperty( 'left' );
		panel.style.removeProperty( 'right' );
		item.classList.remove( 'mmf__item--flip' );

		var rect = panel.getBoundingClientRect();
		var vw = document.documentElement.clientWidth;

		if ( panel.classList.contains( 'mmf__sub' ) && rect.right > vw - 8 ) {
			item.classList.add( 'mmf__item--flip' );
			return;
		}

		if ( rect.right > vw - 8 ) {
			panel.style.left = 'auto';
			panel.style.right = '0';
		}
	};

	/* -------------------------------------------------------- current page */

	Menu.prototype.markCurrent = function () {
		var here = window.location.pathname.replace( /\/+$/, '' );

		if ( ! here ) {
			here = '/';
		}

		// The drawer may be standing in <body>, so it is asked, not the root.
		var scope = this.viewport || this.root;
		var links = scope.querySelectorAll( '.mmf__link[href], .mmf__list-link[href]' );
		var best = null;
		var bestLength = -1;

		Array.prototype.forEach.call( links, function ( link ) {
			var raw = ( link.getAttribute( 'href' ) || '' ).trim();

			// A placeholder is not an address. "#" and "" both resolve to
			// whatever page you happen to be on, so a menu item with no link
			// of its own was marked as the current page everywhere — the top
			// item sat highlighted on the front page, on every category, and
			// on checkout.
			if ( ! raw || '#' === raw || 0 === raw.indexOf( '#' ) ||
				0 === raw.toLowerCase().indexOf( 'javascript:' ) ) {
				return;
			}

			var path;

			try {
				path = new URL( link.href, window.location.origin ).pathname.replace( /\/+$/, '' );
			} catch ( e ) {
				return;
			}

			if ( ! path ) {
				path = '/';
			}

			if ( path === here ) {
				best = link;
				bestLength = Infinity;
				return;
			}

			if ( '/' !== path && 0 === here.indexOf( path + '/' ) && path.length > bestLength ) {
				best = link;
				bestLength = path.length;
			}
		} );

		// This runs again when panels arrive, and the answer may be a closer one.
		Array.prototype.forEach.call( scope.querySelectorAll( '[aria-current]' ), function ( link ) {
			link.removeAttribute( 'aria-current' );
		} );
		Array.prototype.forEach.call( scope.querySelectorAll( '.mmf__item--current' ), function ( old ) {
			old.classList.remove( 'mmf__item--current' );
		} );

		if ( ! best ) {
			return;
		}

		best.setAttribute( 'aria-current', bestLength === Infinity ? 'page' : 'true' );

		var item = best.closest( '.mmf__item' );

		while ( item && scope.contains( item ) ) {
			item.classList.add( 'mmf__item--current' );
			item = item.parentElement ? item.parentElement.closest( '.mmf__item' ) : null;
		}
	};

	/* ---------------------------------------------------------- sticky bar */

	Menu.prototype.bindSticky = function () {
		if ( ! this.root.classList.contains( 'mmf--sticky' ) ) {
			return;
		}

		var self = this;
		var sentinel = document.createElement( 'div' );
		sentinel.className = 'mmf__sentinel';
		sentinel.setAttribute( 'aria-hidden', 'true' );
		this.root.parentNode.insertBefore( sentinel, this.root );

		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver(
				function ( entries ) {
					self.root.classList.toggle( 'is-stuck', ! entries[ 0 ].isIntersecting );
				},
				{ threshold: 0 }
			).observe( sentinel );
		}
	};

	/* -------------------------------------------------------------- mobile */

	/**
	 * Publish how much screen is left below the bar.
	 *
	 * The CSS fallback works this out as 100vh minus the bar's own height,
	 * which is only right when the bar is the first thing on the page. Put a
	 * stack of header rows above it and the panel is handed more room than
	 * exists: it runs off the bottom edge and shows no scrollbar, because as
	 * far as it knows the content fits.
	 */
	Menu.prototype.syncPanelRoom = function () {
		// Only meaningful while the menu is a bar. Collapsed, the bar lives
		// inside the drawer and sits off-screen, so measuring from it gave a
		// negative number that was then clamped to a made-up 160px — a panel
		// height derived from nothing.
		if ( this.isMobile ) {
			this.root.style.removeProperty( '--mmf-panel-avail' );
			return;
		}

		var bar = this.root.querySelector( '.mmf__bar' );

		if ( ! bar ) {
			return;
		}

		var bottom = bar.getBoundingClientRect().bottom;

		// A toolbar pinned to the screen covers the foot of the panel without
		// taking part in layout, so the room below the menu is smaller than
		// the viewport suggests. WordPress's own admin bar is the common case.
		var pinned = 0;

		Array.prototype.forEach.call(
			document.querySelectorAll( '#wpadminbar, [data-mmf-pinned-bottom]' ),
			function ( el ) {
				var cs = window.getComputedStyle( el );

				if ( 'fixed' !== cs.position ) {
					return;
				}

				var r = el.getBoundingClientRect();

				// Only what overlaps the foot of the screen matters here.
				if ( r.bottom >= window.innerHeight - 1 ) {
					pinned = Math.max( pinned, r.height );
				}
			}
		);

		var gap = parseInt(
			window.getComputedStyle( this.root ).getPropertyValue( '--mmf-panel-gap-bottom' ),
			10
		);

		if ( isNaN( gap ) ) {
			gap = 24;
		}

		var room = Math.round( window.innerHeight - bottom - pinned - gap );

		// A bar scrolled almost out of sight would otherwise leave no panel at
		// all; below this there is nothing worth opening.
		if ( room < 200 ) {
			room = 200;
		}

		this.root.style.setProperty( '--mmf-panel-avail', room + 'px' );
	};

	/**
	 * Does anything above this menu capture a fixed drawer?
	 *
	 * A transform, a filter, a perspective, paint containment or a promise of
	 * any of them turns an ancestor into the containing block for position:
	 * fixed. The drawer then measures itself against that ancestor instead of
	 * the screen — against a sticky header, that is about fifty pixels tall,
	 * and the menu is unusable.
	 *
	 * Sticky headers do this constantly, so the menu has to notice.
	 */
	Menu.prototype.isCaptured = function () {
		var node = this.root.parentElement;

		while ( node && node !== document.body && node !== document.documentElement ) {
			var cs = window.getComputedStyle( node );

			if ( ( cs.transform && 'none' !== cs.transform ) ||
				( cs.filter && 'none' !== cs.filter ) ||
				( cs.perspective && 'none' !== cs.perspective ) ||
				( cs.backdropFilter && 'none' !== cs.backdropFilter ) ||
				( cs.contain && /paint|layout|strict|content/.test( cs.contain ) ) ||
				( cs.willChange && /transform|filter|perspective/.test( cs.willChange ) ) ) {
				return true;
			}

			node = node.parentElement;
		}

		return false;
	};

	/**
	 * Move the drawer to the body, carrying its styling with it.
	 *
	 * This was tried once before and reverted, because moving the drawer alone
	 * left it unstyled: every rule that shapes it is written as a descendant of
	 * the menu — .mmf.is-mobile .mmf__viewport — so out of the menu it matched
	 * nothing and arrived as a bare white div.
	 *
	 * So the host it moves into wears the menu's own class list. The selectors
	 * still match, the per-menu variables still apply, and the drawer is a
	 * child of <body> where no ancestor can capture it.
	 */
	Menu.prototype.enterPortal = function () {
		if ( this.portal || ! this.viewport ) {
			return;
		}

		var host = document.createElement( 'div' );
		host.className = this.root.className + ' mmf--portal';
		host.setAttribute( 'data-mmf-portal', '1' );

		// Inline variables live on the root; the copy needs them too.
		var inline = this.root.getAttribute( 'style' );

		if ( inline ) {
			host.setAttribute( 'style', inline );
		}

		document.body.appendChild( host );

		this.portalAnchor = document.createComment( 'mmf-drawer' );
		this.viewport.parentNode.insertBefore( this.portalAnchor, this.viewport );
		host.appendChild( this.viewport );

		if ( this.overlay ) {
			this.overlayAnchor = document.createComment( 'mmf-overlay' );
			this.overlay.parentNode.insertBefore( this.overlayAnchor, this.overlay );
			host.appendChild( this.overlay );
		}

		this.portal = host;
	};

	/**
	 * Put the drawer back where the markup says it lives.
	 */
	Menu.prototype.leavePortal = function () {
		if ( ! this.portal ) {
			return;
		}

		if ( this.portalAnchor && this.portalAnchor.parentNode ) {
			this.portalAnchor.parentNode.insertBefore( this.viewport, this.portalAnchor );
			this.portalAnchor.parentNode.removeChild( this.portalAnchor );
		}

		if ( this.overlay && this.overlayAnchor && this.overlayAnchor.parentNode ) {
			this.overlayAnchor.parentNode.insertBefore( this.overlay, this.overlayAnchor );
			this.overlayAnchor.parentNode.removeChild( this.overlayAnchor );
		}

		if ( this.portal.parentNode ) {
			this.portal.parentNode.removeChild( this.portal );
		}

		this.portal = null;
		this.portalAnchor = null;
		this.overlayAnchor = null;
	};

	/**
	 * Keep the copy's state classes in step with the menu's own.
	 */
	Menu.prototype.syncPortalState = function () {
		if ( ! this.portal ) {
			return;
		}

		this.portal.className = this.root.className + ' mmf--portal';
	};

	/**
	 * How much room the menu has, measured from something that is not the menu.
	 *
	 * The root used to be full width so that it could measure itself, and that
	 * one decision caused everything else: full width means 100% of the
	 * container, not of the room left beside a logo and a search box, so in a
	 * crowded header the menu began 259px in and still claimed 614 — a 614px
	 * screen reported an 873px page. Clamping it fixed the width and moved the
	 * hamburger, because an element that takes less space moves what sits next
	 * to it.
	 *
	 * The honest fix is to stop asking the menu how much room the menu has.
	 *
	 * So: walk up until something is wide enough not to be hugging the menu,
	 * and ask that. A shortcode wrapper that shrink-wraps its contents is
	 * skipped, which is what defeated the earlier attempt to measure the
	 * parent. Nothing in the chain depends on the menu's own width, so the
	 * answer cannot become its own input.
	 */
	Menu.prototype.availableWidth = function () {
		// Always measure the layout the menu has as a bar.
		//
		// Collapsed, the root shrinks to its hamburger, so the walk below
		// skipped it and asked an ancestor instead — a different question
		// from the one that collapsed it. Wherever the two answers disagreed
		// (a bar capped at 645px by a block theme's content column whose
		// parent spans the page) they took turns: 645 collapsed the menu,
		// the parent's 1286 expanded it again, every frame, for as long as
		// the page was open.
		//
		// So the collapsed state is lifted for the measurement and put back
		// before anything is painted. Transitions are held off meanwhile, or
		// the round trip would start them.
		var collapsed = this.root.classList.contains( 'is-mobile' );

		if ( collapsed ) {
			this.root.classList.add( 'mmf--measuring' );
			this.root.classList.remove( 'is-mobile' );
		}

		var width = this.measureRoom();

		if ( collapsed ) {
			this.root.classList.add( 'is-mobile' );

			// Settle the collapsed style while transitions are still off.
			void this.root.offsetWidth;
			this.root.classList.remove( 'mmf--measuring' );
		}

		return width;
	};

	Menu.prototype.measureRoom = function () {
		var node = this.root;
		var guard = 0;

		while ( node && node !== document.documentElement && guard++ < 12 ) {
			var w = node.getBoundingClientRect().width;

			// Wide enough that it is laying out a row, not hugging a button.
			if ( w >= 200 ) {
				return w;
			}

			node = node.parentElement;
		}

		return document.documentElement.clientWidth;
	};

	/**
	 * Apply the drawer's own order to a row's groups.
	 *
	 * The source order does two jobs: it is what the browser flows into
	 * columns on a wide screen, and it is the order of the list on a phone.
	 * They are not the same job. A shop wants its heaviest categories near the
	 * top of a panel, where the eye starts, and its most-used ones near the
	 * top of a drawer, where the thumb starts — and those are different
	 * groups.
	 *
	 * Multi-column layout flows in source order and CSS cannot reorder it, so
	 * the drawer's order is applied by moving the nodes, and put back when the
	 * menu is wide again. The row remembers how it arrived.
	 */
	Menu.prototype.applyMobileOrder = function () {
		var self = this;

		( this.viewport || this.root ).querySelectorAll( '.mmf__row[data-mobile-order]' ).forEach( function ( row ) {
			if ( ! row.__mmfSourceOrder ) {
				row.__mmfSourceOrder = Array.prototype.slice.call(
					row.querySelectorAll( ':scope > .mmf__col' ) );
			}

			var wanted = self.isMobile
				? row.getAttribute( 'data-mobile-order' ).split( ',' )
				: null;

			var order;

			if ( wanted ) {
				var byId = {};

				row.__mmfSourceOrder.forEach( function ( col ) {
					byId[ col.getAttribute( 'data-col' ) ] = col;
				} );

				order = [];

				wanted.forEach( function ( id ) {
					if ( byId[ id ] ) {
						order.push( byId[ id ] );
						delete byId[ id ];
					}
				} );

				// Anything the stored order does not mention keeps its place
				// at the end rather than disappearing.
				row.__mmfSourceOrder.forEach( function ( col ) {
					if ( byId[ col.getAttribute( 'data-col' ) ] ) {
						order.push( col );
					}
				} );
			} else {
				order = row.__mmfSourceOrder;
			}

			var current = Array.prototype.slice.call( row.querySelectorAll( ':scope > .mmf__col' ) );
			var same = current.length === order.length &&
				current.every( function ( el, i ) {
					return el === order[ i ];
				} );

			if ( same ) {
				return;
			}

			order.forEach( function ( col ) {
				row.appendChild( col );
			} );
		} );
	};

	Menu.prototype.syncViewport = function () {
		this.syncPageWidth();
		this.syncPanelRoom();

		// The room the menu has. The root keeps its full width in both modes —
		// collapsing changes what it paints, not how wide it is — so this
		// stays truthful in both directions. It did not always: when the
		// collapsed menu shrank to its hamburger, the measurement dropped to
		// 42px and the answer became self-fulfilling. Measuring the parent
		// instead only moved it, because a shortcode wrapper hugs its contents
		// just the same.
		this.applyMobileOrder();

		// A shut drawer is parked out of the layout. See the CSS note: parked
		// but laid out, it added a quarter of a screen of page that a visitor
		// could drag into.
		if ( this.isMobile && ! this.root.classList.contains( 'is-drawer-open' ) ) {
			this.root.classList.add( 'is-drawer-parked' );
		} else {
			this.root.classList.remove( 'is-drawer-parked' );
		}

		// A captured drawer has to leave before it is ever opened.
		//
		// While it sits closed it is parked one screen to the right. Fixed, it
		// costs nothing — a fixed element outside the viewport does not extend
		// the page. But under a transformed ancestor it is no longer fixed to
		// the screen, it is placed inside that ancestor, and the parked drawer
		// becomes 420 pixels of page that can be scrolled to. Measured: a
		// 420px viewport reported a 840px document.
		//
		// So this runs on every layout pass, not on open.
		if ( this.isCaptured() ) {
			this.enterPortal();
		} else {
			this.leavePortal();
		}

		var width = this.availableWidth();

		var next = width ? width <= this.breakpoint : this.mq.matches;

		if ( next === this.isMobile && this.root.classList.contains( 'is-mobile' ) === next ) {
			return;
		}

		this.isMobile = next;

		this.dropFading();
		this.root.classList.toggle( 'is-mobile', this.isMobile );

		this.closeAll();

		if ( ! this.isMobile ) {
			this.closeDrawer();
		}
	};

	/**
	 * Whether a closing tap belongs to the tap that opened the drawer.
	 *
	 * Escape and anything the code does itself are not affected; only taps on
	 * the controls that sit where the opening tap landed.
	 *
	 * @return bool
	 */
	Menu.prototype.settling = function () {
		if ( ! this.root.classList.contains( 'is-drawer-open' ) ) {
			return false;
		}

		// While it is still on its way in, nothing closes it. A drawer that
		// vanishes mid-arrival is the thing a shop reported, and no tap made
		// during those four hundred milliseconds was meant for the controls
		// that only appear when it lands.
		if ( ! this.arrivedAt ) {
			return true;
		}

		// And once it has landed: the finger that closes it must have come
		// down after it landed. A thumb still resting from the tap that opened
		// it — or lifting a moment later onto the hamburger, which is now the
		// cross — is the same touch, however long it took.
		return !! this.pointerDownAt && this.pointerDownAt < this.arrivedAt;
	};

	Menu.prototype.toggleDrawer = function () {
		if ( this.root.classList.contains( 'is-drawer-open' ) ) {
			if ( this.settling() ) {
				return;
			}

			this.closeDrawer();
		} else {
			this.openDrawer();
		}
	};

	/**
	 * Put the drawer's close button where the hamburger was.
	 *
	 * The hamburger turns into a cross as the drawer opens, and the drawer —
	 * full width on a phone — slides in over it, so the animation plays where
	 * nobody can see it. The drawer has a close button of its own. Landing that
	 * button on the hamburger's spot makes the two read as one: the hamburger
	 * seems to become the cross you then press.
	 *
	 * Both positions are taken in the same instant, before the drawer starts
	 * to move, with its slide switched off for that one measurement so the
	 * button's final place is known. It is left alone when the hamburger is
	 * not in the drawer's top row — a cross over the menu items would be worse
	 * than a cross in the corner — or when it would land on the logo.
	 */
	Menu.prototype.placeCloseAtBurger = function () {
		var close = this.closeBtn;
		var burger = this.burger;
		var vp = this.viewport;

		if ( ! close || ! burger || ! vp ) {
			return;
		}

		var headEl = close.parentElement;

		close.style.removeProperty( 'translate' );

		if ( headEl ) {
			headEl.style.removeProperty( 'padding-top' );
		}

		if ( ! this.root.classList.contains( 'mmf--close-at-burger' ) ) {
			return;
		}

		var b = burger.getBoundingClientRect();

		if ( ! b.width || ! b.height ) {
			return;
		}

		var transition = vp.style.transition;
		var transform = vp.style.transform;

		vp.style.transition = 'none';
		vp.style.transform = 'none';

		var c = close.getBoundingClientRect();
		var head = close.parentElement ? close.parentElement.getBoundingClientRect() : c;
		var drawer = vp.getBoundingClientRect();
		var logo = null;

		Array.prototype.forEach.call(
			vp.querySelectorAll( '.mmf__drawer-brand img, .mmf__drawer-brand svg, .mmf__drawer-brand a, .mmf__drawer-brand span' ),
			function ( el ) {
				var r = el.getBoundingClientRect();

				if ( ! r.width || ! r.height ) {
					return;
				}

				logo = logo
					? { left: Math.min( logo.left, r.left ), right: Math.max( logo.right, r.right ), top: Math.min( logo.top, r.top ), bottom: Math.max( logo.bottom, r.bottom ) }
					: { left: r.left, right: r.right, top: r.top, bottom: r.bottom };
			}
		);

		// Put the closed position back while transitions are still off, and
		// commit it, and only then turn them back on. The other way round the
		// restore itself was a change the drawer animated — from open to
		// closed — and the opening that followed reversed it in a few pixels.
		vp.style.transform = transform;
		void vp.offsetWidth;
		vp.style.transition = transition;

		var dx = ( b.left + b.width / 2 ) - ( c.left + c.width / 2 );
		var dy = ( b.top + b.height / 2 ) - ( c.top + c.height / 2 );
		var t = { left: c.left + dx, right: c.right + dx, top: c.top + dy, bottom: c.bottom + dy };

		var inHead = t.top >= head.top - 1 && t.bottom <= head.bottom + 1;
		var inDrawer = t.left >= drawer.left && t.right <= drawer.right;

		// The hamburger sits lower than the drawer's top row when the theme
		// has something above its header — on a live shop a strip of selling
		// points put it 34 pixels below. Moving the cross down that far would
		// lay it over the first menu item, so the row is made taller instead:
		// logo and cross come down together and line up with the page's own.
		// That costs the menu the same height, so it is not done on a short
		// screen, where that height is most of what there is.
		var grow = 0;

		if ( ! inHead && dy > 0 && dy <= 96 && headEl && window.innerHeight >= 560 ) {
			grow = Math.round( dy );
		}

		var ty = grow ? 0 : dy;
		var fit = grow || inHead;

		// With the row grown, logo and cross move down by the same amount, so
		// only a sideways collision with the logo is left to check.
		var tt = { left: c.left + dx, right: c.right + dx, top: c.top + dy, bottom: c.bottom + dy };
		var onLogo = logo && tt.left < logo.right && tt.right > logo.left &&
			( grow ? true : ( tt.top < logo.bottom && tt.bottom > logo.top ) );

		if ( ! fit || ! inDrawer || onLogo || ( Math.abs( dx ) < 1 && Math.abs( dy ) < 1 ) ) {
			return;
		}

		if ( grow ) {
			var pad = parseFloat( window.getComputedStyle( headEl ).paddingTop ) || 0;

			headEl.style.paddingTop = ( pad + grow ) + 'px';
		}

		// translate, not transform: the button's own press effect uses
		// transform, and the two compose instead of one replacing the other.
		close.style.translate = Math.round( dx ) + 'px ' + Math.round( ty ) + 'px';
	};

	/**
	 * Lift the hamburger above the veil when the drawer leaves it uncovered.
	 *
	 * A drawer narrower than the screen, coming from the far side, leaves the
	 * hamburger in view — which is what its turn into a cross was made for.
	 * But the veil over the page lay on top of it, and with the veil's blur
	 * switched on, as it was on a live shop, the cross came out smeared and
	 * barely readable. Lifted, it is the sharp cross you close with.
	 *
	 * A test page without the blur showed no difference, and this nearly did
	 * not ship on the strength of it. The difference is the blur.
	 *
	 * Only when the drawer's final box does not cover it; and the lift is
	 * checked once the drawer has arrived, because a theme can put its header
	 * in a layer nothing inside it can rise out of. If the hamburger is not
	 * what lies on top at its own centre, the lift is taken back.
	 *
	 * The drawer keeps its own close button. The drawer holds keyboard focus
	 * while it is open and the hamburger is outside it; without a button
	 * inside, a keyboard or screen-reader user would have only Escape.
	 */
	Menu.prototype.liftBurgerIfUncovered = function () {
		var burger = this.burger;
		var vp = this.viewport;

		this.arrivedAt = 0;
		this.root.classList.remove( 'is-burger-lifted' );

		if ( ! burger || ! vp ) {
			return;
		}

		var b = burger.getBoundingClientRect();

		if ( ! b.width || ! b.height ) {
			return;
		}

		var transition = vp.style.transition;
		var transform = vp.style.transform;

		vp.style.transition = 'none';
		vp.style.transform = 'none';

		var d = vp.getBoundingClientRect();

		// Same order as above: closed position committed with transitions off.
		vp.style.transform = transform;
		void vp.offsetWidth;
		vp.style.transition = transition;

		var covered = b.left < d.right && b.right > d.left && b.top < d.bottom && b.bottom > d.top;

		if ( ! covered ) {
			this.root.classList.add( 'is-burger-lifted' );
		}
	};

	/**
	 * Keep the lift only if it worked.
	 */
	Menu.prototype.confirmBurgerLift = function () {
		if ( ! this.root.classList.contains( 'is-burger-lifted' ) || ! this.burger ) {
			return;
		}

		var r = this.burger.getBoundingClientRect();
		var top = document.elementFromPoint( r.left + r.width / 2, r.top + r.height / 2 );

		if ( ! top || ! this.burger.contains( top ) ) {
			this.root.classList.remove( 'is-burger-lifted' );
		}
	};

	Menu.prototype.openDrawer = function () {
		this.lastFocus = document.activeElement;

		var viewport = this.viewport;

		// Everything that costs layout happens before the class that starts
		// the animation. Locking the page scroll reflows the document, and
		// moving focus into a panel forces the browser to resolve where that
		// panel is; doing either in the same frame as the transition start
		// meant the first frames were dropped and the drawer arrived with a
		// jolt instead of a glide.
		viewport.setAttribute( 'role', 'dialog' );
		viewport.setAttribute( 'aria-modal', 'true' );
		viewport.style.willChange = 'transform';

		// Lock the page behind the drawer.
		//
		// overflow:hidden on <html> alone does not hold on iOS: momentum
		// scrolling carries on behind the drawer, and closing it returns the
		// visitor to the top of the page rather than where they were. Pinning
		// the body at its current offset is the version that holds, and the
		// offset is put back on close.
		self_lockScroll();

		// The tap that opened the drawer must not also close it.
		//
		// Opening puts two ways to close it exactly where the finger just
		// was: the drawer's cross lands on the hamburger, and the hamburger
		// itself is lifted above the veil. One stray second event from that
		// same tap — a finger that moves a little, a double tap, a synthetic
		// click from the theme — and the menu shut again the instant it
		// appeared.
		this.openedAt = Date.now();
		this.arrivedAt = 0;

		if ( this.burger ) {
			this.burger.setAttribute( 'aria-expanded', 'true' );
		}

		var self = this;

		// Back into the layout first, then let a frame pass, so the transform
		// has somewhere to animate from.
		this.root.classList.remove( 'is-drawer-parked' );

		// Now that the drawer is back in the layout, and before it moves.
		this.placeCloseAtBurger();
		this.liftBurgerIfUncovered();

		// And make the browser see the closed position before anything asks
		// for the open one.
		//
		// Parked, the drawer is display:none — it has no position at all. The
		// comment above promised that a frame passes between un-parking and
		// opening, but requestAnimationFrame runs before the next style pass,
		// so both changes landed in the same one: the drawer went straight from
		// nowhere to open, and there was no slide to see. It had been popping
		// into place, veil and all, since parking was introduced. Reading a
		// layout value here commits the closed position for the drawer and its
		// veil alike.
		void viewport.offsetWidth;

		requestAnimationFrame( function () {
			self.root.classList.add( 'is-drawer-open' );
			self.syncPortalState();

			// Focus lands once the drawer is there, not while it travels.
			window.setTimeout( function () {
				if ( ! self.root.classList.contains( 'is-drawer-open' ) ) {
					return;
				}

				viewport.style.removeProperty( 'will-change' );

				// It is in. From here a deliberate tap may close it.
				self.arrivedAt = Date.now();

				// With the drawer and its veil in place, see whether the lift held.
				self.confirmBurgerLift();

				// The dialog itself takes focus, not the first thing inside
				// it. Focusing the first link put a focus ring around the shop
				// logo every time the drawer opened — on iOS a scripted
				// focus() is treated as keyboard focus often enough that the
				// ring appeared at random. A dialog is also what a screen
				// reader should be told about first; its heading is more
				// useful than "link, logo".
				viewport.setAttribute( 'tabindex', '-1' );
				viewport.focus( { preventScroll: true } );
			}, self.drawerDuration() );
		} );
	};

	/**
	 * How long the drawer takes, read from the CSS variable that drives it so
	 * the timing is never stated twice.
	 *
	 * @return {number} Milliseconds.
	 */
	Menu.prototype.drawerDuration = function () {
		var raw = getComputedStyle( this.root )
			.getPropertyValue( '--mmf-drawer-duration' )
			.trim();

		if ( ! raw ) {
			return 260;
		}

		var ms = raw.slice( -2 ) === 'ms' ? parseFloat( raw ) : parseFloat( raw ) * 1000;

		return isNaN( ms ) ? 260 : ms;
	};

	Menu.prototype.closeDrawer = function () {
		var wasOpen = this.root.classList.contains( 'is-drawer-open' );

		this.root.classList.remove( 'is-burger-lifted' );

		this.root.classList.remove( 'is-drawer-open' );
		this.syncPortalState();

		if ( this.burger ) {
			this.burger.setAttribute( 'aria-expanded', 'false' );
		}

		self_unlockScroll();

		var parked = this;

		window.setTimeout( function () {
			if ( parked.isMobile && ! parked.root.classList.contains( 'is-drawer-open' ) ) {
				parked.root.classList.add( 'is-drawer-parked' );
			}
		}, 500 );

		// Put the drawer back once it has finished leaving, so the markup is
		// as the page delivered it and a second open starts from the same
		// place. Time-based rather than transitionend, because a drawer with
		// its animation turned off never fires one.
		// The drawer stays where it is: if an ancestor captures it, that is
		// true whether it is open or shut.

		// The dialog role is dropped only once the drawer has left, so the
		// close animation is not interrupted by the page reclaiming it.
		var viewport = this.viewport;
		if ( viewport ) {
			var self = this;
			window.setTimeout( function () {
				if ( self.root.classList.contains( 'is-drawer-open' ) ) {
					return;
				}
				viewport.removeAttribute( 'role' );
				viewport.removeAttribute( 'aria-modal' );
				viewport.removeAttribute( 'tabindex' );
				viewport.style.removeProperty( 'will-change' );
			}, this.drawerDuration() );
		}

		// Return focus to whatever opened the drawer.
		if ( wasOpen && this.lastFocus && this.lastFocus.focus ) {
			this.lastFocus.focus();
		}
	};

	/* ---------------------------------------------------------------- boot */

	/**
	 * Put each menu where the theme is currently showing it.
	 *
	 * A responsive header is usually three headers, one per width, each with
	 * its own copy of the shortcode. Measured on a live shop that meant three
	 * identical copies of 200 kB, 400 kB of which no visitor could ever see.
	 * The markup is now printed once and the other places are left as empty
	 * slots; this moves the one copy into whichever slot the theme has
	 * visible, and moves it again when the window changes.
	 */
	// Each menu's first place, by id.
	var homes = {};

	function fillSlots() {
		var slots = document.querySelectorAll( '.mmf-slot[data-mmf-slot]' );

		if ( ! slots.length ) {
			return;
		}

		var byId = {};

		Array.prototype.forEach.call( slots, function ( slot ) {
			var id = slot.getAttribute( 'data-mmf-slot' );
			( byId[ id ] = byId[ id ] || [] ).push( slot );
		} );

		Object.keys( byId ).forEach( function ( id ) {
			var menu = document.querySelector( '.mmf--' + id );

			if ( ! menu ) {
				return;
			}

			// The place the menu was printed is remembered, and stays a
			// candidate for good.
			//
			// It used to count only while the menu stood in it. The empty
			// slots are marked in the markup; the menu's own place is not, so
			// once the menu left it — a window narrowed for a moment, a
			// monitor waking, devtools opened — there was no record of it.
			// Wide again, the desktop header was not on the list, and the menu
			// stayed in a tablet header the theme had hidden: gone from a
			// desktop until the page was reloaded.
			if ( ! homes[ id ] && menu.parentElement ) {
				homes[ id ] = menu.parentElement;
			}

			// Where it stands now first, so a menu already in a visible place
			// is never moved; then home; then the empty slots.
			var candidates = [];

			[ menu.parentElement, homes[ id ] ].concat( byId[ id ] ).forEach( function ( el ) {
				if ( el && -1 === candidates.indexOf( el ) ) {
					candidates.push( el );
				}
			} );

			var shown = null;

			for ( var i = 0; i < candidates.length; i++ ) {
				var el = candidates[ i ];

				// offsetParent is null for anything display:none, which is how
				// a theme hides the header it is not using.
				if ( el.offsetParent || el.getBoundingClientRect().width > 0 ) {
					shown = el;
					break;
				}
			}

			if ( ! shown || shown === menu.parentElement ) {
				return;
			}

			shown.appendChild( menu );
		} );
	}

	function boot( scope ) {
		// Before anything is wired up, so each menu is initialised where it
		// will actually live.
		fillSlots();

		var roots = ( scope || document ).querySelectorAll( '.mmf:not([data-mmf-ready])' );

		Array.prototype.forEach.call( roots, function ( root ) {
			root.setAttribute( 'data-mmf-ready', '1' );
			instances.push( new Menu( root ) );
		} );
	}

	// Again once the page has finished loading, and once more on the next
	// frame.
	//
	// At boot the theme's own stylesheet may not have settled, so every slot
	// still reports itself visible and the menu stays in the first one — which
	// on a phone is the desktop header, hidden. The menu was then invisible
	// until something happened to call this again, and a visitor who did not
	// scroll never saw it at all.
	window.addEventListener( 'load', scheduleFill );
	window.requestAnimationFrame( scheduleFill );

	// And whenever a menu's own box appears or disappears.
	//
	// This replaces a 300 ms timer that guessed how long a theme's stylesheet
	// takes to arrive. The guess was right in a test that waited 250 ms and
	// wrong on any visit where the stylesheet came later. What actually
	// happens when the theme hides the header a menu stands in is that the
	// menu's box goes to nothing — so that is what is watched.
	if ( 'ResizeObserver' in window ) {
		var watching = new window.ResizeObserver( scheduleFill );

		document.querySelectorAll( '.mmf[data-mmf]' ).forEach( function ( menu ) {
			watching.observe( menu );
		} );
	}

	// A page restored from the back-forward cache, or brought back after the
	// tab sat in the background, may come back to a different window.
	window.addEventListener( 'pageshow', scheduleFill );
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			scheduleFill();
		}
	} );

	// And again when the window changes shape, because that is when a theme
	// swaps which of its headers is on show.
	var slotFrame = 0;

	function scheduleFill() {
		if ( slotFrame ) {
			return;
		}

		slotFrame = window.requestAnimationFrame( function () {
			slotFrame = 0;
			fillSlots();
		} );
	}

	window.addEventListener( 'resize', scheduleFill );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			boot();
		} );
	} else {
		boot();
	}

	// Safety net: if the script somehow ran between events, or a builder
	// injected the markup later, catch it on load too. boot() skips anything
	// already initialised.
	window.addEventListener( 'load', function () {
		boot();
	} );

	window.mmfInit = boot;

	/**
	 * Re-evaluate every menu's breakpoint on demand.
	 *
	 * Browsers throttle rendering in off-screen iframes, which stops resize
	 * events and ResizeObserver from firing at all. An embedding page can call
	 * this when it knows the size changed.
	 */
	window.mmfSync = function () {
		instances.forEach( function ( menu ) {
			menu.syncViewport();
		} );
	};

	if ( window.elementorFrontend && window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			boot();
		} );
	}

	document.addEventListener( 'breakdance_element_rendered', function () {
		boot();
	} );
} )();
