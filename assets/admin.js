/* BuildWire admin: copy buttons and client tabs. */
( function () {
	'use strict';
	var labels = window.buildwireAdmin || { copy: 'Copy', copied: 'Copied' };
	// AI client grid: pick a card to show its panel; search filters the cards.
	document.querySelectorAll( '.bw-clients' ).forEach( function ( box ) {
		box.addEventListener( 'click', function ( event ) {
			var card = event.target.closest( 'button.bw-client-card' );
			if ( ! card ) {
				return;
			}
			box.querySelectorAll( 'button.bw-client-card' ).forEach( function ( c ) {
				c.classList.toggle( 'is-active', c === card );
				c.setAttribute( 'aria-selected', c === card ? 'true' : 'false' );
			} );
			box.querySelectorAll( '.bw-client-panel' ).forEach( function ( p ) {
				p.classList.toggle( 'is-active', p.id === 'bw-cl-' + card.getAttribute( 'data-client' ) );
			} );
		} );
		var find = box.querySelector( '.bw-clients__search' );
		if ( find ) {
			find.addEventListener( 'input', function () {
				var q = find.value.trim().toLowerCase();
				box.querySelectorAll( 'button.bw-client-card' ).forEach( function ( c ) {
					c.hidden = q && c.textContent.toLowerCase().indexOf( q ) === -1;
				} );
			} );
		}
	} );
	// "It works" signal: poll until the first successful tool call is logged.
	var live = document.querySelectorAll( '[data-bw-live]' );
	if ( live.length && labels.ajax ) {
		var poll = function () {
			var body = new window.FormData();
			body.append( 'action', 'buildwire_status' );
			body.append( '_ajax_nonce', labels.nonce );
			body.append( 'since', live[0].getAttribute( 'data-bw-since' ) || '0' );
			window.fetch( labels.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
				return r.json();
			} ).then( function ( res ) {
				if ( res && res.success && res.data.connected ) {
					live.forEach( function ( el ) {
						el.classList.add( 'is-on' );
						el.querySelector( '.bw-live__text' ).textContent = labels.working.replace( '%1$s', res.data.client ).replace( '%2$s', res.data.when ).replace( '%3$s', res.data.ability );
					} );
					return;
				}
				window.setTimeout( poll, 4000 );
			} ).catch( function () {
				window.setTimeout( poll, 8000 );
			} );
		};
		poll();
	}
	var search = document.querySelector( '.bw-tools-search' );
	var risk = document.querySelector( '.bw-tools-risk' );
	var filterTools = function () {
		var text = search ? search.value.trim().toLowerCase() : '';
		var level = risk ? risk.value : '';
		document.querySelectorAll( '.bw-tool-list li' ).forEach( function ( item ) {
			var show = ( ! text || item.getAttribute( 'data-text' ).indexOf( text ) !== -1 ) && ( ! level || item.getAttribute( 'data-risk' ) === level );
			item.classList.toggle( 'is-hidden', ! show );
		} );
		document.querySelectorAll( '.bw-toolset' ).forEach( function ( set ) {
			set.hidden = ! set.querySelector( '.bw-tool-list li:not(.is-hidden)' );
		} );
	};
	if ( search ) {
		search.addEventListener( 'input', filterTools );
	}
	if ( risk ) {
		risk.addEventListener( 'change', filterTools );
	}
	document.addEventListener( 'click', function ( event ) {
		var all = event.target.closest( '.bw-set-all' );
		if ( all ) {
			var on = '1' === all.getAttribute( 'data-on' );
			all.closest( '.bw-toolset' ).querySelectorAll( 'input[type=checkbox]:not(:disabled)' ).forEach( function ( box ) {
				box.checked = on;
			} );
			return;
		}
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
