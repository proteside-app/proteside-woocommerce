/**
 * Proteside for WooCommerce — settings screen.
 * Handles the "Check status" button: calls the AJAX revalidation and refreshes
 * the status pill, its meta line and the diagnostics list in place.
 */
( function ( $ ) {
	'use strict';

	$( function () {
		var $btn  = $( '#proteside-check-status' );
		var $pill = $( '#proteside-status-pill' );
		var $meta = $( '#proteside-status-meta' );

		if ( ! $btn.length || 'undefined' === typeof window.ProtesideAdmin ) {
			return;
		}

		function updateDiagnostics( lines ) {
			if ( ! lines ) {
				return;
			}
			$.each( lines, function ( id, line ) {
				var $li = $( '.proteside-diag-list li[data-diag="' + id + '"]' );
				if ( ! $li.length || ! line || line.length < 2 ) {
					return;
				}
				$li.find( '.proteside-diag-value' ).text( line[ 1 ] );
			} );
		}

		$btn.on( 'click', function ( e ) {
			e.preventDefault();
			var label = $btn.data( 'label' );
			$btn.prop( 'disabled', true ).text( ProtesideAdmin.i18n.checking );

			$.post( ProtesideAdmin.ajaxUrl, {
				action: 'proteside_check_status',
				nonce: ProtesideAdmin.nonce
			} ).done( function ( res ) {
				if ( res && res.success && res.data ) {
					var d = res.data;
					$pill.attr( 'class', 'proteside-pill ' + d.cssClass ).text( d.label );
					$meta.text( d.meta || '' );
					updateDiagnostics( d.diagnostics );
				} else {
					var msg = ( res && res.data && res.data.message ) ? res.data.message : ProtesideAdmin.i18n.error;
					$meta.text( msg );
				}
			} ).fail( function () {
				$meta.text( ProtesideAdmin.i18n.error );
			} ).always( function () {
				$btn.prop( 'disabled', false ).text( label );
			} );
		} );
	} );
} )( jQuery );
