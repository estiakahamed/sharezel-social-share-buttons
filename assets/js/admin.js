/**
 * Sharezel admin behavior — Settings page.
 *
 * Handles the WordPress color pickers, hides/shows the Position field
 * based on the selected style, and drives the "Live Preview" panel:
 * a fully client-side re-render of the actual .sharezel-menu markup
 * (same classes, same CSS custom properties as the real front end)
 * that updates instantly as any field changes — nothing here ever
 * saves or reloads the page.
 */
( function ( $ ) {
	'use strict';

	/**
	 * Human-friendly formatting for large counts, e.g. 12345 -> "12.3K".
	 * Mirrors SHAREZEL_Share_Counts::format_count() in PHP so the preview
	 * matches what the front end will actually show.
	 *
	 * @param {number} n
	 * @return {string}
	 */
	function formatCount( n ) {
		n = parseInt( n, 10 ) || 0;
		if ( n >= 1000000 ) {
			return ( Math.round( ( n / 1000000 ) * 10 ) / 10 ) + 'M';
		}
		if ( n >= 1000 ) {
			return ( Math.round( ( n / 1000 ) * 10 ) / 10 ) + 'K';
		}
		return String( n );
	}

	/**
	 * Show only the Position <option>s valid for the currently selected
	 * style (floating -> left/right, bar -> top/bottom), hide the whole
	 * row entirely for styles that don't use position at all, and hide
	 * the row's field.
	 */
	function togglePositionRow() {
		var style = $( '#sharezel_style' ).val();
		var $row = $( '#sharezel_position_row' );
		var $position = $( '#sharezel_position' );

		if ( 'floating' !== style && 'bar' !== style ) {
			$row.hide();
			return;
		}

		$row.show();
		$position.find( 'option' ).each( function () {
			var styles = ( $( this ).data( 'styles' ) || '' ).toString().split( ',' );
			$( this ).toggle( -1 !== styles.indexOf( style ) );
		} );

		if ( ! $position.find( 'option:selected:visible' ).length ) {
			$position.find( 'option:visible' ).first().prop( 'selected', true );
		}
	}

	/**
	 * Build a live .sharezel-menu DOM element from the settings form's
	 * current (possibly unsaved) values, using the exact same classes and
	 * CSS custom properties Sharezel's real front-end markup uses, so the
	 * preview is styled entirely by the real assets/css/frontend.css file
	 * rather than a separate mock stylesheet.
	 *
	 * @return {jQuery}
	 */
	function buildPreviewMenu() {
		var data = window.sharezelAdminData || { platforms: {}, i18n: {} };

		var style = $( '#sharezel_style' ).val() || 'floating';
		// Mirror the server-side rule in class-sharezel-settings.php: the
		// Position field is hidden for "sticky" (see togglePositionRow()),
		// so its raw value is stale leftover from floating/bar, not a real
		// choice for this style — force "left" so the preview matches what
		// will actually be saved/rendered.
		var position = 'sticky' === style ? 'left' : ( $( '#sharezel_position' ).val() || 'right' );
		var shape = $( '#sharezel_icon_shape' ).val() || 'circle';
		var color = $( '#sharezel_primary_color' ).val() || '#2563eb';
		var bgColor = $( '#sharezel_bg_color' ).val() || '#ffffff';
		var showLabels = $( 'input[name$="[show_labels]"]' ).is( ':checked' );
		var nativeShare = $( 'input[name$="[native_share]"]' ).is( ':checked' );
		var qrCode = $( 'input[name$="[qr_code]"]' ).is( ':checked' );
		var offset = parseInt( $( '#sharezel_vertical_offset' ).val(), 10 );
		if ( isNaN( offset ) ) {
			offset = 40;
		}

		var checkedPlatforms = [];
		$( 'input[name$="[platforms][]"]:checked' ).each( function () {
			checkedPlatforms.push( $( this ).val() );
		} );

		var shareCountEnabled = $( 'input[name$="[share_count_enabled]"]' ).is( ':checked' );
		var shareCountSeed = parseInt( $( '#sharezel_share_count_seed' ).val(), 10 );
		if ( isNaN( shareCountSeed ) ) {
			shareCountSeed = 0;
		}

		var $menu = $( '<div class="sharezel-menu"></div>' )
			.addClass( 'sharezel-style-' + style )
			.addClass( 'sharezel-position-' + position )
			.addClass( 'sharezel-shape-' + shape )
			.attr( 'data-labels', showLabels ? '1' : '0' )
			.css( {
				'--sharezel-color': color,
				'--sharezel-bg-color': bgColor,
				'--sharezel-offset': offset + 'px'
			} );

		if ( shareCountEnabled && shareCountSeed > 0 ) {
			$menu.addClass( 'sharezel-has-count' );
			$( '<span class="sharezel-share-count"></span>' )
				.text( formatCount( shareCountSeed ) + ' ' + ( ( data.i18n && data.i18n.previewSharesLabel ) || 'Shares' ) )
				.appendTo( $menu );
		}

		if ( 'floating' === style ) {
			var $toggle = $( '<button type="button" class="sharezel-toggle" tabindex="-1"></button>' )
				.attr( 'aria-label', ( data.i18n && data.i18n.previewToggleLabel ) || 'Open share menu' );
			$( '<span class="sharezel-icon"></span>' ).html( data.toggleIcon || '' ).appendTo( $toggle );
			$menu.append( $toggle );
		}

		var $list = $( '<div class="sharezel-list is-open"></div>' );

		if ( nativeShare ) {
			var $native = $( '<span class="sharezel-item sharezel-native-share sharezel-webshare-preview" tabindex="-1"></span>' )
				.css( '--sharezel-item-color', '#111827' )
				.attr( 'aria-label', ( data.i18n && data.i18n.previewShareLabel ) || 'Share…' );
			$( '<span class="sharezel-item-icon"></span>' ).html( data.nativeShareIcon || '' ).appendTo( $native );
			if ( showLabels ) {
				$( '<span class="sharezel-item-label"></span>' ).text( ( data.i18n && data.i18n.previewShareLabel ) || 'Share' ).appendTo( $native );
			}
			$list.append( $native );
		}

		if ( qrCode ) {
			var $qr = $( '<span class="sharezel-item sharezel-qr-toggle" tabindex="-1"></span>' )
				.css( '--sharezel-item-color', '#111827' )
				.attr( 'aria-label', ( data.i18n && data.i18n.previewQrLabel ) || 'Show QR code' );
			$( '<span class="sharezel-item-icon"></span>' ).html( data.qrIcon || '' ).appendTo( $qr );
			if ( showLabels ) {
				$( '<span class="sharezel-item-label"></span>' ).text( ( data.i18n && data.i18n.previewQrLabel ) || 'QR code' ).appendTo( $qr );
			}
			$list.append( $qr );
		}

		checkedPlatforms.forEach( function ( key ) {
			var platform = data.platforms ? data.platforms[ key ] : null;
			if ( ! platform ) {
				return;
			}
			var $item = $( '<span class="sharezel-item" tabindex="-1"></span>' )
				.css( '--sharezel-item-color', platform.color )
				.attr( 'aria-label', platform.label );
			$( '<span class="sharezel-item-icon"></span>' ).html( platform.icon || '' ).appendTo( $item );
			if ( showLabels ) {
				$( '<span class="sharezel-item-label"></span>' ).text( platform.label ).appendTo( $item );
			}
			$list.append( $item );
		} );

		$menu.append( $list );

		return $menu;
	}

	/**
	 * Re-render the Live Preview panel from the settings form's current
	 * (unsaved) state. Debounced by the caller for text/number inputs;
	 * called directly on discrete events (checkbox/select change).
	 */
	function refreshPreview() {
		var $stage = $( '#sharezel-preview-stage' );
		if ( ! $stage.length ) {
			return;
		}

		var hasAnyPlatform = $( 'input[name$="[platforms][]"]:checked' ).length > 0;

		$stage.find( '.sharezel-menu, .sharezel-preview-empty' ).remove();

		if ( ! hasAnyPlatform ) {
			$( '<p class="sharezel-preview-empty"></p>' )
				.text( ( window.sharezelAdminData && sharezelAdminData.i18n && sharezelAdminData.i18n.previewEmpty ) || 'Select at least one platform to see a preview.' )
				.appendTo( $stage );
			return;
		}

		$stage.append( buildPreviewMenu() );
	}

	/**
	 * Return a debounced version of fn that only runs `delay` ms after the
	 * last call — used for the free-typing vertical-offset number field so
	 * the preview doesn't rebuild on every keystroke.
	 *
	 * @param {Function} fn
	 * @param {number} delay
	 * @return {Function}
	 */
	function debounce( fn, delay ) {
		var timer = null;
		return function () {
			var ctx = this;
			var args = arguments;
			clearTimeout( timer );
			timer = setTimeout( function () {
				fn.apply( ctx, args );
			}, delay );
		};
	}

	$( function () {
		var debouncedRefresh = debounce( refreshPreview, 150 );

		if ( $.fn.wpColorPicker ) {
			$( '.sharezel-color-picker' ).wpColorPicker( {
				// wpColorPicker updates the underlying <input>'s value on
				// the tick right after this callback fires, so read it on
				// a short defer rather than synchronously here.
				change: function () {
					setTimeout( refreshPreview, 10 );
				},
				clear: function () {
					setTimeout( refreshPreview, 10 );
				}
			} );
		}

		togglePositionRow();
		refreshPreview();

		$( '#sharezel_style' ).on( 'change', function () {
			togglePositionRow();
			refreshPreview();
		} );

		$( document ).on( 'change', '.sharezel-live-field', refreshPreview );
		$( document ).on( 'input', '#sharezel_vertical_offset, #sharezel_share_count_seed', debouncedRefresh );
	} );
}( jQuery ) );
