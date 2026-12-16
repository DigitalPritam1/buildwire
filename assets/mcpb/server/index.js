#!/usr/bin/env node
/*
 * BuildWire for Claude Desktop.
 *
 * A small bridge with no dependencies: Claude Desktop talks MCP to this process over stdio,
 * and it forwards every message to the BuildWire endpoint on your WordPress site over HTTPS
 * (Streamable HTTP), with your BuildWire key. Nothing is stored and nothing is sent anywhere
 * else. Needs Node.js 18 or newer (Claude Desktop ships one).
 *
 * License: GPL-2.0-or-later.
 */
'use strict';

const SITE = String( process.env.BUILDWIRE_SITE || '' ).trim();
const KEY = String( process.env.BUILDWIRE_KEY || '' ).trim();
const VERSION = '1.3.0';

const log = ( ...args ) => process.stderr.write( '[buildwire] ' + args.join( ' ' ) + '\n' );
const send = ( msg ) => process.stdout.write( JSON.stringify( msg ) + '\n' );

/**
 * Endpoint from the site address. Accepts the site home URL or the full MCP address.
 * HTTPS is required, except for local development addresses.
 */
function endpoint( site ) {
	let url;
	try {
		url = new URL( site );
	} catch ( e ) {
		throw new Error( 'The site address is not a valid URL. Use your site address, for example https://example.com' );
	}
	const local = /^(localhost|127\.0\.0\.1|\[::1\])$/.test( url.hostname ) || /\.(localhost|test|local)$/.test( url.hostname );
	if ( 'https:' !== url.protocol && ! ( 'http:' === url.protocol && local ) ) {
		throw new Error( 'Use an https:// site address. Your key is only sent over a secure connection (http is allowed for local development sites).' );
	}
	let path = url.pathname.replace( /\/+$/, '' );
	if ( ! /\/buildwire\/mcp$/.test( path ) ) {
		path += '/wp-json/buildwire/mcp';
	}
	url.pathname = path;
	url.search = '';
	url.hash = '';
	return url.toString();
}

let URL_ = '';
let setupError = '';
try {
	if ( ! SITE ) {
		throw new Error( 'Add your site address in the extension settings.' );
	}
	if ( ! /^bw_/.test( KEY ) ) {
		throw new Error( 'Add a BuildWire key in the extension settings. Create one in WordPress under BuildWire, Setup.' );
	}
	URL_ = endpoint( SITE );
} catch ( e ) {
	setupError = e.message;
	log( setupError );
}

let session = '';
let protocol = '';

/** Read Server-Sent Events from a response and forward each JSON-RPC message. */
async function forwardStream( res ) {
	const decoder = new TextDecoder();
	let buffer = '';
	for await ( const chunk of res.body ) {
		buffer += decoder.decode( chunk, { stream: true } );
		let cut;
		while ( ( cut = buffer.search( /\r?\n\r?\n/ ) ) !== -1 ) {
			const event = buffer.slice( 0, cut );
			buffer = buffer.slice( cut ).replace( /^\r?\n\r?\n/, '' );
			const data = event.split( /\r?\n/ ).filter( ( l ) => l.startsWith( 'data:' ) ).map( ( l ) => l.slice( 5 ).replace( /^ /, '' ) ).join( '\n' );
			if ( data ) {
				try {
					send( JSON.parse( data ) );
				} catch ( e ) {
					log( 'Skipped an event that was not JSON.' );
				}
			}
		}
	}
}

function fail( msg, text ) {
	if ( msg && undefined !== msg.id && null !== msg.id ) {
		send( { jsonrpc: '2.0', id: msg.id, error: { code: -32000, message: text } } );
	}
}

async function forward( msg ) {
	if ( setupError ) {
		fail( msg, setupError );
		return;
	}
	const headers = {
		'Content-Type': 'application/json',
		Accept: 'application/json, text/event-stream',
		Authorization: 'Bearer ' + KEY,
		'User-Agent': 'BuildWire-Claude-Desktop/' + VERSION,
	};
	if ( session ) {
		headers[ 'Mcp-Session-Id' ] = session;
	}
	if ( protocol ) {
		headers[ 'MCP-Protocol-Version' ] = protocol;
	}
	let res;
	try {
		res = await fetch( URL_, { method: 'POST', headers, body: JSON.stringify( msg ), redirect: 'manual' } );
	} catch ( e ) {
		fail( msg, 'Could not reach ' + URL_ + ' (' + ( e.cause && e.cause.code ? e.cause.code : e.message ) + '). Check the site address and that the site is online.' );
		return;
	}
	if ( res.status >= 300 && res.status < 400 ) {
		fail( msg, 'The site sent BuildWire to another address (HTTP ' + res.status + ( res.headers.get( 'location' ) ? ', ' + res.headers.get( 'location' ) : '' ) + '). Use the exact site address from BuildWire, Setup, including https and www if your site uses them.' );
		return;
	}
	const sid = res.headers.get( 'mcp-session-id' );
	if ( sid ) {
		session = sid;
	}
	if ( 401 === res.status || 403 === res.status ) {
		fail( msg, 'Your BuildWire key was not accepted (' + res.status + '). Create a new key in WordPress under BuildWire, Setup, and update it in the extension settings.' );
		return;
	}
	if ( 404 === res.status && msg.method !== 'initialize' && session ) {
		// The site forgot the session: start over on the next request.
		session = '';
	}
	if ( 202 === res.status || 204 === res.status ) {
		return;
	}
	const type = res.headers.get( 'content-type' ) || '';
	if ( type.includes( 'text/event-stream' ) ) {
		await forwardStream( res );
		return;
	}
	const text = await res.text();
	if ( ! text ) {
		return;
	}
	let body;
	try {
		body = JSON.parse( text );
	} catch ( e ) {
		fail( msg, 'The site answered with something other than MCP (HTTP ' + res.status + '). Is BuildWire active and the MCP Adapter installed?' );
		return;
	}
	( Array.isArray( body ) ? body : [ body ] ).forEach( ( m ) => {
		if ( 'initialize' === msg.method && m.result && m.result.protocolVersion ) {
			protocol = m.result.protocolVersion;
		}
		send( m );
	} );
}

// One message at a time, in order, so the session from "initialize" is in place first.
let queue = Promise.resolve();
let pending = '';
process.stdin.setEncoding( 'utf8' );
process.stdin.on( 'data', ( chunk ) => {
	pending += chunk;
	let nl;
	while ( ( nl = pending.indexOf( '\n' ) ) !== -1 ) {
		const line = pending.slice( 0, nl ).trim();
		pending = pending.slice( nl + 1 );
		if ( ! line ) {
			continue;
		}
		let msg;
		try {
			msg = JSON.parse( line );
		} catch ( e ) {
			log( 'Ignored a line that was not JSON.' );
			continue;
		}
		queue = queue.then( () => forward( msg ) ).catch( ( e ) => {
			log( e && e.stack ? e.stack : String( e ) );
			fail( msg, 'BuildWire bridge error: ' + ( e && e.message ? e.message : e ) );
		} );
	}
} );
process.stdin.on( 'end', () => queue.then( () => process.exit( 0 ) ) );
log( 'ready for', URL_ || '(not set up yet)' );
