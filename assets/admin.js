/* BuildWire admin: copy buttons and client tabs. */
( function () {
	'use strict';
	var labels = window.buildwireAdmin || { copy: 'Copy', copied: 'Copied' };
	document.addEventListener( 'click', function ( event ) {
		var tab = event.target.closest( '.bw-switch__btn' );
		if ( tab ) {
			var group = tab.parentNode;
			group.querySelectorAll( '.bw-switch__btn' ).forEach( function ( b ) {
				b.classList.toggle( 'is-active', b === tab );
				b.setAttribute( 'aria-selected', b === tab ? 'true' : 'false' );
				var panel = document.getElementById( b.getAttribute( 'data-target' ) );
				if ( panel ) {
					panel.classList.toggle( 'is-active', b === tab );
				}
			} );
			return;
		}
		var button = event.target.closest( '.bw-copy' );
		if ( ! button ) {
			return;
		}
		var block = button.closest( '.bw-code' );
		var code = block ? block.querySelector( 'code' ) : null;
		if ( ! code ) {
			return;
		}
		var done = function () {
			button.textContent = labels.copied;
			button.classList.add( 'is-done' );
			window.setTimeout( function () {
				button.textContent = labels.copy;
				button.classList.remove( 'is-done' );
			}, 1600 );
		};
		var fallback = function () {
			var range = document.createRange();
			range.selectNodeContents( code );
			var selection = window.getSelection();
			selection.removeAllRanges();
			selection.addRange( range );
			try {
				document.execCommand( 'copy' );
			} catch ( e ) {}
			selection.removeAllRanges();
			done();
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( code.textContent ).then( done, fallback );
			return;
		}
		fallback();
	} );
}() );
