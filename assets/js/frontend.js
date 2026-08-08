/**
 * Sharezel frontend behavior.
 *
 * Vanilla JS, zero dependencies, zero external requests. Everything
 * this file does is progressive *enhancement*: every menu instance is
 * already fully functional (server-rendered real <a href> links) with
 * this file entirely absent — see class-sharezel-frontend.php for the
 * markup and the tiny inline feature-detection script that runs ahead
 * of this file.
 */
( function () {
	'use strict';

	if ( typeof document === 'undefined' ) {
		return;
	}

	var d = document;

	/**
	 * Resolves a comma-separated CSS selector list in PRIORITY order — tries
	 * the first selector and only falls through to the next one if nothing
	 * matched. This is different from plain `document.querySelector(list)`,
	 * which ignores the written order entirely and returns whichever match
	 * happens to come first in DOCUMENT order. Many themes (Astra,
	 * GeneratePress, Kadence, and others) wrap BOTH the main column and the
	 * sidebar in a single `#content`/`main` element that sits earlier in the
	 * DOM than the narrower `.entry-content` these selector options are
	 * meant to target — so a plain multi-selector querySelector can silently
	 * grab that much wider wrapper instead, throwing off anything measuring
	 * its position (e.g. the sticky menu, below).
	 *
	 * @param {string} selectorList Comma-separated CSS selectors, in priority order.
	 * @return {Element|null}
	 */
	function queryFirstMatch( selectorList ) {
		var selectors = ( selectorList || '' ).split( ',' );
		for ( var i = 0; i < selectors.length; i++ ) {
			var selector = selectors[ i ].trim();
			if ( ! selector ) {
				continue;
			}
			try {
				var el = d.querySelector( selector );
				if ( el ) {
					return el;
				}
			} catch ( err ) {
				// Invalid selector (e.g. from a badly-formed filter) — skip it
				// and keep trying the rest of the priority list.
			}
		}
		return null;
	}

	/* -----------------------------------------------------------
	 * Floating menu open/close
	 * --------------------------------------------------------- */
	d.addEventListener( 'click', function ( e ) {
		var toggle = e.target.closest( '.sharezel-toggle' );

		if ( toggle ) {
			var menu = toggle.closest( '.sharezel-menu' );
			var list = menu && menu.querySelector( '.sharezel-list' );
			if ( ! list ) {
				return;
			}
			var isOpen = list.classList.toggle( 'is-open' );
			toggle.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
			list.setAttribute( 'aria-hidden', isOpen ? 'false' : 'true' );
			return;
		}

		// Click outside an open floating menu closes it.
		var openList = d.querySelector( '.sharezel-style-floating .sharezel-list.is-open' );
		if ( openList && ! e.target.closest( '.sharezel-menu' ) ) {
			closeList( openList );
		}
	} );

	d.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		var openList = d.querySelector( '.sharezel-style-floating .sharezel-list.is-open' );
		if ( openList ) {
			var toggle = openList.closest( '.sharezel-menu' ).querySelector( '.sharezel-toggle' );
			closeList( openList );
			if ( toggle ) {
				toggle.focus();
			}
		}
	} );

	function closeList( list ) {
		list.classList.remove( 'is-open' );
		list.setAttribute( 'aria-hidden', 'true' );
		var toggle = list.closest( '.sharezel-menu' ).querySelector( '.sharezel-toggle' );
		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', 'false' );
		}
	}

	/* -----------------------------------------------------------
	 * Per-platform popup window (fixed size, centered)
	 * --------------------------------------------------------- */
	function openSharePopup( url, label ) {
		var w = 600;
		var h = 500;
		var left = window.screenX + ( window.outerWidth - w ) / 2;
		var top = window.screenY + ( window.outerHeight - h ) / 2;

		window.open(
			url,
			'sharezel-share',
			'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top + ',noopener,noreferrer'
		);

		if ( label ) {
			var tpl = ( window.sharezelData && sharezelData.openingText ) || 'Opening %s share window.';
			announce( tpl.replace( '%s', label ) );
		}
	}

	d.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '[data-sharezel-popup]' );
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		openSharePopup( link.href, link.getAttribute( 'aria-label' ) );
	} );

	/* -----------------------------------------------------------
	 * Copy Link
	 * --------------------------------------------------------- */
	d.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sharezel-copy-link' );
		if ( ! btn ) {
			return;
		}
		var menu = btn.closest( '.sharezel-menu' );
		var url = menu ? menu.getAttribute( 'data-sharezel-copy-text' ) : '';
		if ( ! url ) {
			return;
		}
		copyText( url ).then(
			function () {
				announce( ( window.sharezelData && sharezelData.copiedText ) || 'Link copied!' );
			},
			function () {
				announce( ( window.sharezelData && sharezelData.copyErrorText ) || 'Could not copy link.' );
			}
		);
	} );

	function copyText( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text );
		}
		// Fallback for older browsers without the Clipboard API.
		return new Promise( function ( resolve, reject ) {
			try {
				var ta = d.createElement( 'textarea' );
				ta.value = text;
				ta.setAttribute( 'readonly', '' );
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				d.body.appendChild( ta );
				ta.select();
				d.execCommand( 'copy' );
				d.body.removeChild( ta );
				resolve();
			} catch ( err ) {
				reject( err );
			}
		} );
	}

	var liveRegion;
	function announce( message ) {
		if ( ! liveRegion ) {
			liveRegion = d.createElement( 'div' );
			liveRegion.setAttribute( 'role', 'status' );
			liveRegion.setAttribute( 'aria-live', 'polite' );
			liveRegion.style.cssText =
				'position:absolute;width:1px;height:1px;overflow:hidden;' +
				'clip:rect(0,0,0,0);white-space:nowrap;';
			d.body.appendChild( liveRegion );
		}
		liveRegion.textContent = '';
		window.requestAnimationFrame( function () {
			liveRegion.textContent = message;
		} );
	}

	/* -----------------------------------------------------------
	 * Native Web Share API
	 *
	 * The button this targets only exists in the DOM with
	 * `display: inline-flex` when the inline detection script
	 * (output right after each menu, before this file even loads)
	 * has already confirmed `navigator.share` support — so this
	 * handler firing on an unsupported browser is not a realistic
	 * path, but the guard is kept for defense in depth.
	 * --------------------------------------------------------- */
	d.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sharezel-native-share' );
		if ( ! btn || ! navigator.share ) {
			return;
		}
		var menu = btn.closest( '.sharezel-menu' );
		if ( ! menu ) {
			return;
		}
		var url = menu.getAttribute( 'data-sharezel-native-text' ) || menu.getAttribute( 'data-sharezel-copy-text' ) || window.location.href;
		var title = menu.getAttribute( 'data-sharezel-share-title' ) || d.title;

		navigator.share( { title: title, url: url } ).catch( function ( err ) {
			// AbortError just means the visitor dismissed the native
			// sheet themselves — not a failure worth surfacing.
			if ( err && 'AbortError' === err.name ) {
				return;
			}
		} );
	} );

	/* -----------------------------------------------------------
	 * Sticky style: align next to the theme's content column.
	 *
	 * CLS-critical detail: this NEVER writes `style.left`/`style.top`.
	 * The element already has a valid, fully-usable resting position
	 * from CSS alone (see frontend.css). This only measures the delta
	 * between that resting position and the ideal position, then
	 * applies it with `transform: translateX()` — a compositor-only
	 * property change that the Cumulative Layout Shift metric does
	 * not score, regardless of how late this script runs.
	 * --------------------------------------------------------- */
	var stickyMenus = d.querySelectorAll( '.sharezel-style-sticky' );
	if ( stickyMenus.length && window.sharezelData && sharezelData.stickyContentSelector ) {
		var raf = null;
		var edgeMargin = 8; // px — never let the menu slide fully off-screen.

		var positionSticky = function () {
			raf = null;
			// Priority-ordered match, not a plain multi-selector
			// querySelector() — see queryFirstMatch() above. Using the
			// wrong (too-wide) element here is exactly what previously
			// sent the menu off-screen on themes where a wrapper like
			// `#content` spans the sidebar too.
			var content = queryFirstMatch( sharezelData.stickyContentSelector );
			if ( ! content ) {
				return;
			}
			var contentRect = content.getBoundingClientRect();
			var gap = 24;

			stickyMenus.forEach( function ( menu ) {
				// Reset first so the measured rect reflects the real CSS
				// resting position (top: 50%, centered), not a previous
				// frame's horizontal nudge.
				menu.style.setProperty( '--sharezel-x', '0px' );
				var menuRect = menu.getBoundingClientRect();
				var isLeft = menu.classList.contains( 'sharezel-position-left' );
				var idealLeft = isLeft
					? contentRect.left - menuRect.width - gap
					: contentRect.right + gap;
				// Safety clamp: if the matched content element turns out to
				// span (close to) the full viewport width — a wide theme
				// wrapper, a narrow/mobile viewport, etc. — the computed
				// ideal position can land off-screen. Keep at least a small
				// margin on-screen instead of letting the menu disappear.
				var maxLeft = window.innerWidth - menuRect.width - edgeMargin;
				idealLeft = Math.max( edgeMargin, Math.min( idealLeft, maxLeft ) );
				var delta = Math.round( idealLeft - menuRect.left );
				// Only the X nudge lives here — the CSS `transform` rule's
				// vertical-centering half (translateY(-50%)) is untouched
				// because it reads this same custom property rather than
				// being overwritten by an inline `transform` value.
				menu.style.setProperty( '--sharezel-x', delta + 'px' );
			} );
		};

		var schedule = function () {
			if ( raf ) {
				return;
			}
			raf = window.requestAnimationFrame( positionSticky );
		};

		schedule();
		window.addEventListener( 'resize', schedule, { passive: true } );

		if ( 'ResizeObserver' in window ) {
			var content = queryFirstMatch( sharezelData.stickyContentSelector );
			if ( content ) {
				new ResizeObserver( schedule ).observe( content );
			}
		}

		/* -------------------------------------------------------
		 * Hide the sticky menu once the footer scrolls into view.
		 * -------------------------------------------------------- */
		var footerEl = sharezelData.stickyFooterSelector
			? queryFirstMatch( sharezelData.stickyFooterSelector )
			: null;

		if ( footerEl && 'IntersectionObserver' in window ) {
			var footerObserver = new IntersectionObserver(
				function ( entries ) {
					entries.forEach( function ( entry ) {
						stickyMenus.forEach( function ( menu ) {
							menu.classList.toggle( 'sharezel-hidden', entry.isIntersecting );
						} );
					} );
				},
				{ root: null, threshold: 0 }
			);
			footerObserver.observe( footerEl );
		}
	}

	/* -----------------------------------------------------------
	 * QR code modal
	 *
	 * Rendered as inline SVG (crisp at any size, no canvas needed)
	 * from the vendored qrcode-generator library (assets/js/sharezel-
	 * qrcode.js), which only ever runs in the visitor's own browser —
	 * no external QR image API is ever contacted.
	 * --------------------------------------------------------- */
	var qrOverlay, qrCodeContainer, qrUrlEl, qrCloseBtn, qrLastFocused;

	function buildQrModal() {
		if ( qrOverlay ) {
			return;
		}
		var data = window.sharezelData || {};

		qrOverlay = d.createElement( 'div' );
		qrOverlay.className = 'sharezel-qr-overlay';

		var modal = d.createElement( 'div' );
		modal.className = 'sharezel-qr-modal';
		modal.setAttribute( 'role', 'dialog' );
		modal.setAttribute( 'aria-modal', 'true' );
		modal.setAttribute( 'aria-labelledby', 'sharezel-qr-title' );

		qrCloseBtn = d.createElement( 'button' );
		qrCloseBtn.type = 'button';
		qrCloseBtn.className = 'sharezel-qr-close';
		qrCloseBtn.setAttribute( 'aria-label', data.qrCloseLabel || 'Close' );
		qrCloseBtn.innerHTML = data.qrCloseIcon || '&times;';

		var title = d.createElement( 'h2' );
		title.id = 'sharezel-qr-title';
		title.className = 'sharezel-qr-title';
		title.textContent = data.qrTitleText || 'Scan to open this page';

		qrCodeContainer = d.createElement( 'div' );
		qrCodeContainer.className = 'sharezel-qr-code';

		qrUrlEl = d.createElement( 'p' );
		qrUrlEl.className = 'sharezel-qr-url';

		modal.appendChild( qrCloseBtn );
		modal.appendChild( title );
		modal.appendChild( qrCodeContainer );
		modal.appendChild( qrUrlEl );
		qrOverlay.appendChild( modal );
		d.body.appendChild( qrOverlay );

		qrOverlay.addEventListener( 'click', function ( e ) {
			if ( e.target === qrOverlay ) {
				closeQrModal();
			}
		} );
		qrCloseBtn.addEventListener( 'click', closeQrModal );
	}

	/**
	 * Build a minimal, dependency-free SVG string for the given text using
	 * the vendored `qrcode` global. Returns '' if the library isn't loaded
	 * or generation fails for any reason (e.g. unsupported characters).
	 *
	 * @param {string} text
	 * @return {string}
	 */
	function renderQrSvg( text ) {
		if ( typeof window.qrcode !== 'function' ) {
			return '';
		}
		try {
			var qr = window.qrcode( 0, 'M' ); // type 0 = auto-size, level M error correction.
			qr.addData( text );
			qr.make();

			var count = qr.getModuleCount();
			var quiet = 2; // modules of white border around the code.
			var size = count + quiet * 2;
			var cells = '';

			for ( var row = 0; row < count; row++ ) {
				for ( var col = 0; col < count; col++ ) {
					if ( qr.isDark( row, col ) ) {
						cells += '<rect x="' + ( col + quiet ) + '" y="' + ( row + quiet ) + '" width="1" height="1"/>';
					}
				}
			}

			return '<svg viewBox="0 0 ' + size + ' ' + size + '" xmlns="http://www.w3.org/2000/svg" shape-rendering="crispEdges" role="img" aria-hidden="true">' +
				'<rect width="' + size + '" height="' + size + '" fill="#ffffff"/>' +
				'<g fill="#000000">' + cells + '</g>' +
				'</svg>';
		} catch ( err ) {
			return '';
		}
	}

	function openQrModal( url ) {
		buildQrModal();

		var svg = renderQrSvg( url );
		if ( ! svg ) {
			qrCodeContainer.textContent = ( window.sharezelData && sharezelData.qrErrorText ) || 'Could not generate QR code.';
			qrUrlEl.textContent = '';
		} else {
			qrCodeContainer.innerHTML = svg;
			qrUrlEl.textContent = url;
		}

		qrLastFocused = d.activeElement;
		qrOverlay.classList.add( 'is-open' );
		qrCloseBtn.focus();
		announce( ( window.sharezelData && sharezelData.qrOpenedText ) || 'QR code opened.' );
	}

	function closeQrModal() {
		if ( ! qrOverlay || ! qrOverlay.classList.contains( 'is-open' ) ) {
			return;
		}
		qrOverlay.classList.remove( 'is-open' );
		if ( qrLastFocused && typeof qrLastFocused.focus === 'function' ) {
			qrLastFocused.focus();
		}
	}

	if ( window.sharezelData && sharezelData.qrEnabled ) {
		d.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.sharezel-qr-toggle' );
			if ( ! btn ) {
				return;
			}
			var menu = btn.closest( '.sharezel-menu' );
			var url = menu ? ( menu.getAttribute( 'data-sharezel-qr-text' ) || menu.getAttribute( 'data-sharezel-copy-text' ) ) : window.location.href;
			openQrModal( url || window.location.href );
		} );

		d.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && qrOverlay && qrOverlay.classList.contains( 'is-open' ) ) {
				closeQrModal();
			}
		} );
	}

	/* -----------------------------------------------------------
	 * Text-selection share popup
	 *
	 * Opt-in (Settings > Text-selection share popup). Shows a small
	 * pill of share icons above a text selection made inside the
	 * configured content area, using the selected text as the shared
	 * quote alongside the page URL.
	 * --------------------------------------------------------- */
	(function () {
		var cfg = window.sharezelData;
		if ( ! cfg || ! cfg.selectionShareEnabled || ! cfg.selectionPlatforms || ! Object.keys( cfg.selectionPlatforms ).length ) {
			return;
		}

		var popup = null;

		function buildSelectionPopup() {
			if ( popup ) {
				return popup;
			}
			popup = d.createElement( 'div' );
			popup.className = 'sharezel-selection-popup';
			popup.setAttribute( 'role', 'toolbar' );
			popup.setAttribute( 'aria-label', 'Share selected text' );

			Object.keys( cfg.selectionPlatforms ).forEach( function ( key ) {
				var platform = cfg.selectionPlatforms[ key ];
				var btn = d.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'sharezel-selection-item';
				btn.style.setProperty( '--sharezel-item-color', platform.color );
				btn.setAttribute( 'aria-label', platform.label );
				btn.setAttribute( 'data-key', key );
				btn.setAttribute( 'data-url-tpl', platform.url );
				btn.innerHTML = platform.icon;
				popup.appendChild( btn );
			} );

			var copyBtn = d.createElement( 'button' );
			copyBtn.type = 'button';
			copyBtn.className = 'sharezel-selection-item sharezel-selection-copy';
			copyBtn.setAttribute( 'aria-label', cfg.selectionCopyLabel || 'Copy quote' );
			copyBtn.innerHTML = cfg.selectionCopyIcon || '';
			popup.appendChild( copyBtn );

			d.body.appendChild( popup );

			popup.addEventListener( 'mousedown', function ( e ) {
				// Prevent the click from collapsing the selection before
				// our own click handler below can still read it.
				e.preventDefault();
			} );

			popup.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( 'button' );
				if ( ! btn ) {
					return;
				}
				var text = popup.getAttribute( 'data-selected-text' ) || '';

				if ( btn.classList.contains( 'sharezel-selection-copy' ) ) {
					copyText( text ).then(
						function () { announce( ( cfg && cfg.copiedText ) || 'Link copied!' ); },
						function () { announce( ( cfg && cfg.copyErrorText ) || 'Could not copy link.' ); }
					);
					hideSelectionPopup();
					return;
				}

				var tpl = btn.getAttribute( 'data-url-tpl' ) || '';
				var shareUrl = tpl
					.replace( '{url}', encodeURIComponent( window.location.href ) )
					.replace( '{title}', encodeURIComponent( text ) );
				openSharePopup( shareUrl, btn.getAttribute( 'aria-label' ) );
				hideSelectionPopup();
			} );

			return popup;
		}

		function hideSelectionPopup() {
			if ( popup ) {
				popup.classList.remove( 'is-open' );
			}
		}

		function showSelectionPopup( text, rect ) {
			var el = buildSelectionPopup();
			el.setAttribute( 'data-selected-text', text );
			el.classList.add( 'is-open' );

			// Measure after making visible so offsetWidth/Height are real.
			var popupRect = el.getBoundingClientRect();
			var top = window.scrollY + rect.top - popupRect.height - 10;
			var left = window.scrollX + rect.left + ( rect.width / 2 ) - ( popupRect.width / 2 );

			// Keep it on-screen horizontally.
			left = Math.max( 8 + window.scrollX, Math.min( left, window.scrollX + d.documentElement.clientWidth - popupRect.width - 8 ) );
			if ( top < window.scrollY + 8 ) {
				// Not enough room above the selection — place it below instead.
				top = window.scrollY + rect.bottom + 10;
			}

			el.style.top = Math.round( top ) + 'px';
			el.style.left = Math.round( left ) + 'px';
		}

		function handleSelection() {
			var sel = window.getSelection();
			if ( ! sel || sel.isCollapsed || ! sel.toString().trim() ) {
				hideSelectionPopup();
				return;
			}

			var anchorEl = sel.anchorNode && ( sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement );
			var contentEl = anchorEl && anchorEl.closest( cfg.selectionContentSelector );
			if ( ! contentEl ) {
				hideSelectionPopup();
				return;
			}

			var text = sel.toString().trim();
			if ( text.length > 280 ) {
				text = text.slice( 0, 277 ) + '…';
			}

			var range = sel.getRangeAt( 0 );
			var rect = range.getBoundingClientRect();
			if ( ! rect || ( ! rect.width && ! rect.height ) ) {
				hideSelectionPopup();
				return;
			}

			showSelectionPopup( text, rect );
		}

		d.addEventListener( 'mouseup', function ( e ) {
			if ( popup && popup.contains( e.target ) ) {
				return;
			}
			// Defer a tick so the browser has finished updating the selection.
			window.setTimeout( handleSelection, 0 );
		} );

		d.addEventListener( 'touchend', function () {
			window.setTimeout( handleSelection, 0 );
		} );

		d.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				hideSelectionPopup();
			}
		} );

		d.addEventListener( 'scroll', hideSelectionPopup, { passive: true, capture: true } );

		d.addEventListener( 'mousedown', function ( e ) {
			if ( popup && ! popup.contains( e.target ) ) {
				hideSelectionPopup();
			}
		} );
	})();

	/* -----------------------------------------------------------
	 * Exit-intent share prompt
	 *
	 * Opt-in (Settings > Exit-intent share prompt). Triggered by:
	 *  - Desktop: the cursor leaving the viewport at the very top
	 *    (the classic "heading for the tab/address bar" signal).
	 *  - Mobile: a fast upward scroll while still fairly high on
	 *    the page (mouseleave doesn't exist on touch devices).
	 * Shown at most once per browser session (sessionStorage), and
	 * never before the visitor has spent at least
	 * exitIntentMinSeconds on the page, so a visitor who bounces
	 * immediately is never interrupted.
	 * --------------------------------------------------------- */
	(function () {
		var cfg = window.sharezelData;
		if ( ! cfg || ! cfg.exitIntentEnabled || ! cfg.exitIntentPlatforms || ! Object.keys( cfg.exitIntentPlatforms ).length ) {
			return;
		}

		var SESSION_KEY = 'sharezelExitIntentShown';
		var pageLoadTime = Date.now();
		var triggered = false;
		var overlay, lastFocused;

		function alreadyShownThisSession() {
			try {
				return window.sessionStorage.getItem( SESSION_KEY ) === '1';
			} catch ( err ) {
				// Storage disabled (private browsing, etc.) — fail open
				// rather than break the feature entirely.
				return false;
			}
		}

		function markShown() {
			try {
				window.sessionStorage.setItem( SESSION_KEY, '1' );
			} catch ( err ) {
				// Ignore — worst case it can show again later this session.
			}
		}

		function engagedLongEnough() {
			return ( Date.now() - pageLoadTime ) / 1000 >= ( cfg.exitIntentMinSeconds || 0 );
		}

		function buildModal() {
			if ( overlay ) {
				return overlay;
			}

			overlay = d.createElement( 'div' );
			overlay.className = 'sharezel-exit-overlay';

			var modal = d.createElement( 'div' );
			modal.className = 'sharezel-exit-modal';
			modal.setAttribute( 'role', 'dialog' );
			modal.setAttribute( 'aria-modal', 'true' );
			modal.setAttribute( 'aria-labelledby', 'sharezel-exit-title' );

			var closeBtn = d.createElement( 'button' );
			closeBtn.type = 'button';
			closeBtn.className = 'sharezel-exit-close';
			closeBtn.setAttribute( 'aria-label', cfg.exitIntentCloseLabel || 'Close' );
			closeBtn.innerHTML = cfg.exitIntentCloseIcon || '&times;';
			closeBtn.addEventListener( 'click', closeModal );

			var title = d.createElement( 'h2' );
			title.id = 'sharezel-exit-title';
			title.className = 'sharezel-exit-title';
			title.textContent = cfg.exitIntentMessage || 'Enjoying this? Share it before you go!';

			var list = d.createElement( 'div' );
			list.className = 'sharezel-exit-list';

			Object.keys( cfg.exitIntentPlatforms ).forEach( function ( key ) {
				var platform = cfg.exitIntentPlatforms[ key ];
				var btn;

				if ( 'copy' === platform.type ) {
					btn = d.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'sharezel-exit-item sharezel-exit-copy';
					btn.setAttribute( 'data-copy-url', platform.href );
					btn.setAttribute( 'aria-label', cfg.exitIntentCopyLabel || platform.label );
				} else {
					btn = d.createElement( 'a' );
					btn.href = platform.href;
					btn.className = 'sharezel-exit-item';
					btn.target = '_blank';
					btn.rel = 'noopener noreferrer';
					btn.setAttribute( 'aria-label', platform.label );
				}
				btn.style.setProperty( '--sharezel-item-color', platform.color );
				btn.innerHTML = '<span class="sharezel-exit-item-icon">' + platform.icon + '</span><span class="sharezel-exit-item-label">' + platform.label + '</span>';
				list.appendChild( btn );
			} );

			modal.appendChild( closeBtn );
			modal.appendChild( title );
			modal.appendChild( list );
			overlay.appendChild( modal );
			d.body.appendChild( overlay );

			overlay.addEventListener( 'click', function ( e ) {
				if ( e.target === overlay ) {
					closeModal();
				}
			} );

			list.addEventListener( 'click', function ( e ) {
				var copyBtn = e.target.closest( '.sharezel-exit-copy' );
				if ( ! copyBtn ) {
					if ( e.target.closest( 'a.sharezel-exit-item' ) ) {
						closeModal(); // Let the link open in its new tab; just close the modal behind it.
					}
					return;
				}
				e.preventDefault();
				var url = copyBtn.getAttribute( 'data-copy-url' ) || '';
				copyText( url ).then(
					function () { announce( ( cfg && cfg.copiedText ) || 'Link copied!' ); },
					function () { announce( ( cfg && cfg.copyErrorText ) || 'Could not copy link.' ); }
				);
				closeModal();
			} );

			return overlay;
		}

		function openModal() {
			buildModal();
			lastFocused = d.activeElement;
			overlay.classList.add( 'is-open' );
			var closeBtn = overlay.querySelector( '.sharezel-exit-close' );
			if ( closeBtn ) {
				closeBtn.focus();
			}
			markShown();
		}

		function closeModal() {
			if ( ! overlay || ! overlay.classList.contains( 'is-open' ) ) {
				return;
			}
			overlay.classList.remove( 'is-open' );
			if ( lastFocused && typeof lastFocused.focus === 'function' ) {
				lastFocused.focus();
			}
		}

		function maybeTrigger() {
			if ( triggered || alreadyShownThisSession() || ! engagedLongEnough() ) {
				return;
			}
			triggered = true;
			openModal();
		}

		// Desktop: mouseout that actually leaves the document (clientY at
		// the very top, no relatedTarget) rather than one that just moved
		// to a child element within the page.
		d.addEventListener( 'mouseout', function ( e ) {
			if ( e.clientY > 0 || e.relatedTarget ) {
				return;
			}
			maybeTrigger();
		} );

		// Mobile: watch for a fast upward scroll (a common "give up and
		// go back" gesture) while still fairly high on the page.
		var lastScrollY = window.scrollY;
		var lastScrollTime = Date.now();
		d.addEventListener(
			'scroll',
			function () {
				var now = Date.now();
				var deltaY = lastScrollY - window.scrollY; // positive = scrolled up
				var deltaT = now - lastScrollTime;
				lastScrollY = window.scrollY;
				lastScrollTime = now;

				if ( deltaT <= 0 || deltaT > 300 ) {
					return; // Not a continuous fast gesture — ignore stray/late events.
				}
				var velocity = deltaY / deltaT; // px per ms
				if ( velocity > 1.2 && window.scrollY < window.innerHeight * 1.5 ) {
					maybeTrigger();
				}
			},
			{ passive: true }
		);

		d.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && overlay && overlay.classList.contains( 'is-open' ) ) {
				closeModal();
			}
		} );
	})();

	/* -----------------------------------------------------------
	 * Pinterest multi-image picker
	 *
	 * Opt-in (Settings > Pinterest image picker). Intercepts a
	 * click on the Pinterest button, scans the post content for
	 * images, and lets the visitor pick which one becomes the
	 * pinned image via Pinterest's own `media` parameter — instead
	 * of leaving that choice up to Pinterest's own automatic
	 * detection. Falls back to Pinterest's normal, untouched share
	 * dialog if the post has no usable images.
	 * --------------------------------------------------------- */
	(function () {
		var cfg = window.sharezelData;
		if ( ! cfg || ! cfg.pinterestPickerEnabled ) {
			return;
		}

		var MIN_DIMENSION = 100; // px — skip tiny icons/spacer/tracking images.
		var MAX_IMAGES = 24;     // keep the picker light even on very image-heavy posts.

		var overlay, grid, lastFocused, pendingLink;

		function findImages() {
			// Priority-ordered match — see queryFirstMatch() above.
			var container = queryFirstMatch( cfg.pinterestContentSelector );
			if ( ! container ) {
				return [];
			}
			var seen = {};
			var images = [];
			var nodes = container.querySelectorAll( 'img' );

			for ( var i = 0; i < nodes.length && images.length < MAX_IMAGES; i++ ) {
				var img = nodes[ i ];
				var src = img.currentSrc || img.src || img.getAttribute( 'data-src' ) || img.getAttribute( 'data-lazy-src' );
				if ( ! src || seen[ src ] ) {
					continue;
				}
				var w = img.naturalWidth || img.width || 0;
				var h = img.naturalHeight || img.height || 0;
				// Dimensions can be 0 for a not-yet-loaded/lazy image — only
				// exclude images we can positively confirm are too small.
				if ( ( w && w < MIN_DIMENSION ) || ( h && h < MIN_DIMENSION ) ) {
					continue;
				}
				seen[ src ] = true;
				images.push( { src: src, alt: img.alt || '' } );
			}

			return images;
		}

		function buildModal( images ) {
			if ( overlay && overlay.parentNode ) {
				overlay.parentNode.removeChild( overlay );
			}

			overlay = d.createElement( 'div' );
			overlay.className = 'sharezel-pin-overlay';

			var modal = d.createElement( 'div' );
			modal.className = 'sharezel-pin-modal';
			modal.setAttribute( 'role', 'dialog' );
			modal.setAttribute( 'aria-modal', 'true' );
			modal.setAttribute( 'aria-labelledby', 'sharezel-pin-title' );

			var closeBtn = d.createElement( 'button' );
			closeBtn.type = 'button';
			closeBtn.className = 'sharezel-pin-close';
			closeBtn.setAttribute( 'aria-label', cfg.pinterestPickerCloseLabel || 'Close' );
			closeBtn.innerHTML = cfg.pinterestPickerCloseIcon || '&times;';
			closeBtn.addEventListener( 'click', closeModal );

			var title = d.createElement( 'h2' );
			title.id = 'sharezel-pin-title';
			title.className = 'sharezel-pin-title';
			title.textContent = cfg.pinterestPickerTitle || 'Choose an image to pin';

			grid = d.createElement( 'div' );
			grid.className = 'sharezel-pin-grid';

			images.forEach( function ( image ) {
				var btn = d.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'sharezel-pin-thumb';
				btn.setAttribute( 'data-src', image.src );
				btn.setAttribute( 'aria-label', image.alt || cfg.pinterestPickerTitle || 'Choose this image' );

				var thumb = d.createElement( 'img' );
				thumb.src = image.src;
				thumb.alt = '';
				thumb.loading = 'lazy';

				btn.appendChild( thumb );
				grid.appendChild( btn );
			} );

			modal.appendChild( closeBtn );
			modal.appendChild( title );
			modal.appendChild( grid );
			overlay.appendChild( modal );
			d.body.appendChild( overlay );

			overlay.addEventListener( 'click', function ( e ) {
				if ( e.target === overlay ) {
					closeModal();
				}
			} );

			grid.addEventListener( 'click', function ( e ) {
				var thumb = e.target.closest( '.sharezel-pin-thumb' );
				if ( ! thumb || ! pendingLink ) {
					return;
				}
				var src = thumb.getAttribute( 'data-src' );
				var finalUrl = pendingLink.href + ( pendingLink.href.indexOf( '?' ) > -1 ? '&' : '?' ) + 'media=' + encodeURIComponent( src );
				var tpl = cfg.pinterestOpeningText || 'Opening %s share window.';
				openSharePopup( finalUrl, ( pendingLink.getAttribute( 'aria-label' ) || 'Pinterest' ) );
				announce( tpl.replace( '%s', pendingLink.getAttribute( 'aria-label' ) || 'Pinterest' ) );
				closeModal();
			} );

			return overlay;
		}

		function openModal( link, images ) {
			pendingLink = link;
			buildModal( images );
			lastFocused = d.activeElement;
			overlay.classList.add( 'is-open' );
			var closeBtn = overlay.querySelector( '.sharezel-pin-close' );
			if ( closeBtn ) {
				closeBtn.focus();
			}
		}

		function closeModal() {
			if ( ! overlay || ! overlay.classList.contains( 'is-open' ) ) {
				return;
			}
			overlay.classList.remove( 'is-open' );
			pendingLink = null;
			if ( lastFocused && typeof lastFocused.focus === 'function' ) {
				lastFocused.focus();
			}
		}

		// Capture phase, so this runs BEFORE the bubble-phase
		// [data-sharezel-popup] handler further up this file — letting us
		// intercept the click when we actually have images to offer, and
		// otherwise leaving that handler to open Pinterest's normal share
		// dialog completely untouched.
		d.addEventListener(
			'click',
			function ( e ) {
				var link = e.target.closest( '.sharezel-item[data-platform="pinterest"]' );
				if ( ! link ) {
					return;
				}
				var images = findImages();
				if ( ! images.length ) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				openModal( link, images );
			},
			true
		);

		d.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && overlay && overlay.classList.contains( 'is-open' ) ) {
				closeModal();
			}
		} );
	})();
} )();
