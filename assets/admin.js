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

/* What's new window and dashboard tour. */
( function () {
	var labels = window.buildwireAdmin || {};
	var app = document.querySelector( '.bw-app' );
	var modal = document.querySelector( '[data-bw-news]' );
	if ( ! app ) {
		return;
	}
	var lastFocus = null;
	var openNews = function () {
		if ( ! modal ) {
			return;
		}
		lastFocus = document.activeElement;
		modal.hidden = false;
		modal.querySelector( '.bw-modal__box' ).focus();
	};
	var closeNews = function () {
		if ( ! modal || modal.hidden ) {
			return;
		}
		modal.hidden = true;
		if ( modal.hasAttribute( 'data-bw-news-auto' ) && labels.ajax ) {
			modal.removeAttribute( 'data-bw-news-auto' );
			var body = new FormData();
			body.append( 'action', 'buildwire_seen_news' );
			body.append( '_ajax_nonce', labels.news );
			fetch( labels.ajax, { method: 'POST', credentials: 'same-origin', body: body } );
		}
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	};

	var steps = ( labels.tour || [] ).filter( function ( s ) {
		return document.querySelector( s[ 0 ] );
	} );
	var tip = null;
	var ring = null;
	var at = 0;
	var place = function () {
		var target = document.querySelector( steps[ at ][ 0 ] );
		var r = target.getBoundingClientRect();
		var pad = 6;
		ring.style.top = ( r.top - pad ) + 'px';
		ring.style.left = ( r.left - pad ) + 'px';
		ring.style.width = ( r.width + pad * 2 ) + 'px';
		ring.style.height = ( r.height + pad * 2 ) + 'px';
		var w = Math.min( 340, window.innerWidth - 24 );
		var left = Math.max( 12, Math.min( r.left, window.innerWidth - w - 12 ) );
		tip.style.width = w + 'px';
		tip.style.left = left + 'px';
		var below = r.bottom + 14 + tip.offsetHeight < window.innerHeight || r.top < tip.offsetHeight + 20;
		tip.style.top = Math.max( 12, below ? r.bottom + 14 : r.top - tip.offsetHeight - 14 ) + 'px';
	};
	var show = function ( i ) {
		at = i;
		var s = steps[ at ];
		var target = document.querySelector( s[ 0 ] );
		target.scrollIntoView( { block: 'center', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
		tip.querySelector( '.bw-tour__step' ).textContent = ( labels.stepOf || '%1$d / %2$d' ).replace( '%1$d', at + 1 ).replace( '%2$d', steps.length );
		tip.querySelector( '.bw-tour__title' ).textContent = s[ 1 ];
		tip.querySelector( '.bw-tour__text' ).textContent = s[ 2 ];
		tip.querySelector( '[data-bw-tour-back]' ).hidden = 0 === at;
		tip.querySelector( '[data-bw-tour-next]' ).textContent = at === steps.length - 1 ? labels.done : labels.next;
		window.setTimeout( place, 320 );
		place();
		tip.focus();
	};
	var end = function () {
		if ( tip ) {
			tip.remove();
			ring.remove();
			tip = null;
			ring = null;
			window.removeEventListener( 'resize', place );
			window.removeEventListener( 'scroll', place );
		}
	};
	var start = function () {
		if ( ! steps.length ) {
			return;
		}
		end();
		ring = document.createElement( 'div' );
		ring.className = 'bw-tour__ring';
		tip = document.createElement( 'div' );
		tip.className = 'bw-tour';
		tip.setAttribute( 'role', 'dialog' );
		tip.setAttribute( 'aria-live', 'polite' );
		tip.tabIndex = -1;
		tip.innerHTML = '<p class="bw-tour__step"></p><p class="bw-tour__title"></p><p class="bw-tour__text"></p><div class="bw-tour__actions"><button type="button" class="bw-link" data-bw-tour-end></button><span><button type="button" class="bw-btn" data-bw-tour-back></button> <button type="button" class="bw-btn bw-btn--primary" data-bw-tour-next></button></span></div>';
		tip.querySelector( '[data-bw-tour-end]' ).textContent = labels.skip;
		tip.querySelector( '[data-bw-tour-back]' ).textContent = labels.back;
		document.body.appendChild( ring );
		document.body.appendChild( tip );
		window.addEventListener( 'resize', place );
		window.addEventListener( 'scroll', place, { passive: true } );
		show( 0 );
	};

	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest ? e.target : e.target.parentNode;
		if ( t.closest( '[data-bw-news-open]' ) ) {
			openNews();
		} else if ( t.closest( '[data-bw-news-tour]' ) ) {
			closeNews();
			start();
		} else if ( t.closest( '[data-bw-news-close]' ) || t === modal ) {
			closeNews();
		} else if ( t.closest( '[data-bw-tour-start]' ) ) {
			start();
		} else if ( t.closest( '[data-bw-tour-next]' ) ) {
			if ( at < steps.length - 1 ) {
				show( at + 1 );
			} else {
				end();
			}
		} else if ( t.closest( '[data-bw-tour-back]' ) ) {
			show( Math.max( 0, at - 1 ) );
		} else if ( t.closest( '[data-bw-tour-end]' ) ) {
			end();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		if ( tip ) {
			end();
		} else {
			closeNews();
		}
	} );
	if ( modal && ( modal.hasAttribute( 'data-bw-news-auto' ) || '#bw-news' === window.location.hash ) ) {
		if ( '#bw-news' === window.location.hash ) {
			window.history.replaceState( null, '', window.location.pathname + window.location.search );
		}
		openNews();
	} else if ( '#bw-tour' === window.location.hash ) {
		window.history.replaceState( null, '', window.location.pathname + window.location.search );
		window.setTimeout( start, 400 );
	}
}() );
