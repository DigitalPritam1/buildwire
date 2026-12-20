<?php
/**
 * OAuth 2.1 sign-in for MCP clients that cannot send a key header, such as Claude.ai connectors.
 *
 * The site acts as its own authorization server. Discovery documents live under the site's
 * own path, so a WordPress install in a subfolder never sends clients to another site's
 * server. An approved sign-in becomes an ordinary BuildWire key, with the permission the
 * user picked, so it shows in Keys and Activity and can be revoked there.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authorization server.
 */
final class BuildWire_OAuth {

	const CLIENTS     = 'buildwire_oauth_clients';
	const MAX_CLIENTS = 50;
	const CODE_TTL    = 600;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'route' ), 1 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Header probe for the setup site check. Says only whether an Authorization header arrived.
	 */
	public static function routes() {
		// OAuth token and client registration endpoints (RFC 6749, RFC 7591). They are public by
		// design: an app proves itself with its client id, a one-time code and PKCE, never with
		// a WordPress login, so the permission callback allows every caller and each callback
		// checks those values itself.
		if ( self::enabled() ) {
			register_rest_route(
				'buildwire',
				'/oauth/token',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'token' ),
				)
			);
			register_rest_route(
				'buildwire',
				'/oauth/register',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'register' ),
				)
			);
		}
		register_rest_route(
			'buildwire',
			'/auth-check',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$seen = ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
					return rest_ensure_response( array( 'authorization_header' => $seen ) );
				},
			)
		);
	}

	/**
	 * Is OAuth sign-in switched on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = BuildWire_Admin::settings();
		return ! empty( $settings['allow_oauth'] );
	}

	/**
	 * Issuer: the site address without a trailing slash.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * Front-end endpoint URL.
	 *
	 * @param string $what authorize, token or register.
	 * @return string
	 */
	public static function url( $what ) {
		if ( in_array( $what, array( 'token', 'register' ), true ) ) {
			return rest_url( 'buildwire/oauth/' . $what );
		}
		return add_query_arg( 'buildwire_oauth', $what, home_url( '/' ) );
	}

	/**
	 * Protected resource metadata URL.
	 *
	 * @return string
	 */
	public static function resource_metadata_url() {
		return home_url( '/.well-known/oauth-protected-resource' );
	}

	/**
	 * Point unauthenticated MCP requests at this site's own sign-in.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function challenge( $response, $server, $request ) {
		if ( self::enabled() && 401 === (int) $response->get_status() && 0 === strpos( (string) $request->get_route(), '/buildwire/mcp' ) ) {
			$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . esc_url_raw( self::resource_metadata_url() ) . '", scope="buildwire"' );
			$response->header( 'Access-Control-Expose-Headers', 'WWW-Authenticate, Mcp-Session-Id' );
		}
		return $response;
	}

	/**
	 * Query variables the authorization endpoint reads, so WordPress parses them.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		return array_merge( $vars, array( 'buildwire_oauth', 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) );
	}

	/**
	 * Serve the discovery documents and the authorization screen. Reads only what WordPress
	 * has parsed for this request: the request path and the registered query variables.
	 *
	 * @param WP $wp Current request.
	 */
	public static function route( $wp ) {
		if ( ! self::enabled() || ! is_object( $wp ) ) {
			return;
		}
		$vars = is_array( $wp->query_vars ) ? $wp->query_vars : array();
		$what = isset( $vars['buildwire_oauth'] ) ? sanitize_key( (string) $vars['buildwire_oauth'] ) : '';
		if ( '' === $what ) {
			$what = self::well_known( (string) $wp->request );
		}
		if ( '' === $what ) {
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
			self::cors();
			status_header( 204 );
			exit;
		}
		if ( 'as' === $what ) {
			self::json( self::server_metadata() );
		} elseif ( 'prm' === $what ) {
			self::json( self::resource_metadata() );
		} elseif ( 'authorize' === $what ) {
			self::authorize( $vars );
		}
	}

	/**
	 * Which discovery document the request path asks for, if any.
	 *
	 * @param string $request Request path relative to the site, as WordPress parsed it.
	 * @return string as, prm or empty.
	 */
	private static function well_known( $request ) {
		$request  = trim( $request, '/' );
		$base     = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$endpoint = trim( (string) wp_parse_url( BuildWire_Server::endpoint(), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $endpoint, $base . '/' ) ) {
			$endpoint = substr( $endpoint, strlen( $base ) + 1 );
		}
		$map = array(
			'.well-known/oauth-authorization-server'               => 'as',
			'.well-known/openid-configuration'                     => 'as',
			'.well-known/oauth-protected-resource'                 => 'prm',
			'.well-known/oauth-protected-resource/' . $endpoint    => 'prm',
		);
		return isset( $map[ $request ] ) ? $map[ $request ] : '';
	}

	/**
	 * Authorization server metadata (RFC 8414).
	 *
	 * @return array
	 */
	private static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => self::url( 'authorize' ),
			'token_endpoint'                        => self::url( 'token' ),
			'registration_endpoint'                 => self::url( 'register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => array( 'buildwire' ),
			'client_id_metadata_document_supported' => true,
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	/**
	 * Protected resource metadata (RFC 9728).
	 *
	 * @return array
	 */
	private static function resource_metadata() {
		return array(
			'resource'                 => BuildWire_Server::endpoint(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => array( 'buildwire' ),
			/* translators: 1: product name (BuildWire, or an agency name), 2: site name. */
			'resource_name'            => sprintf( __( '%1$s on %2$s', 'buildwire' ), self::brand()['name'], get_bloginfo( 'name' ) ),
		);
	}

	/**
	 * CORS headers for browser-based clients.
	 */
	private static function cors() {
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Authorization, MCP-Protocol-Version' );
	}

	/**
	 * Send JSON and stop.
	 *
	 * @param array $data   Body.
	 * @param int   $status HTTP status.
	 */
	private static function json( $data, $status = 200 ) {
		self::cors();
		nocache_headers();
		header( 'Cache-Control: no-store' );
		wp_send_json( $data, $status, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * REST response with the OAuth headers.
	 *
	 * @param array $data   Body.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function rest_json( array $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		return $response;
	}

	/**
	 * OAuth error in a REST response.
	 *
	 * @param string $code    Error code.
	 * @param string $message Description.
	 * @param int    $status  HTTP status.
	 * @return WP_REST_Response
	 */
	private static function rest_error( $code, $message, $status = 400 ) {
		return self::rest_json(
			array(
				'error'             => $code,
				'error_description' => $message,
			),
			$status
		);
	}

	/**
	 * Is a redirect URI acceptable to register.
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	private static function valid_redirect( $uri ) {
		$parts = wp_parse_url( $uri );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		if ( 'https' === $parts['scheme'] ) {
			return true;
		}
		return 'http' === $parts['scheme'] && in_array( $parts['host'], array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	/**
	 * Dynamic client registration (RFC 7591).
	 */
	public static function register( $request ) {
		$body      = (array) $request->get_params();
		$redirects = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_values( array_filter( array_map( 'esc_url_raw', $body['redirect_uris'] ) ) ) : array();
		if ( ! $redirects || count( $redirects ) > 5 ) {
			return self::rest_error( 'invalid_redirect_uri', 'Send one to five redirect_uris.' );
		}
		foreach ( $redirects as $uri ) {
			if ( ! self::valid_redirect( $uri ) ) {
				return self::rest_error( 'invalid_redirect_uri', 'Redirect URIs must use https, or http on localhost.' );
			}
		}
		$name    = isset( $body['client_name'] ) ? substr( sanitize_text_field( (string) $body['client_name'] ), 0, 80 ) : '';
		$id      = 'bwc_' . wp_generate_password( 24, false );
		$clients = get_option( self::CLIENTS, array() );
		$clients = is_array( $clients ) ? $clients : array();
		$clients[ $id ] = array(
			'name'          => '' !== $name ? $name : __( 'MCP client', 'buildwire' ),
			'redirect_uris' => $redirects,
			'created'       => time(),
		);
		if ( count( $clients ) > self::MAX_CLIENTS ) {
			uasort(
				$clients,
				function ( $a, $b ) {
					return $a['created'] - $b['created'];
				}
			);
			$clients = array_slice( $clients, -self::MAX_CLIENTS, null, true );
		}
		update_option( self::CLIENTS, $clients, false );
		return self::rest_json(
			array(
				'client_id'                  => $id,
				'client_id_issued_at'        => time(),
				'client_name'                => $clients[ $id ]['name'],
				'redirect_uris'              => $redirects,
				'grant_types'                => array( 'authorization_code' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
	}

	/**
	 * Look up a client by id: a registered client, or a client ID metadata document URL.
	 *
	 * @param string $client_id Client id.
	 * @return array|null name and redirect_uris.
	 */
	private static function client( $client_id ) {
		$clients = get_option( self::CLIENTS, array() );
		if ( is_array( $clients ) && isset( $clients[ $client_id ] ) ) {
			return $clients[ $client_id ];
		}
		if ( 0 !== strpos( $client_id, 'https://' ) ) {
			return null;
		}
		$cache = 'buildwire_cimd_' . md5( $client_id );
		$doc   = get_transient( $cache );
		if ( ! is_array( $doc ) ) {
			$res = wp_safe_remote_get(
				$client_id,
				array(
					'timeout'             => 6,
					'redirection'         => 0,
					'limit_response_size' => 65536,
					'user-agent'          => 'BuildWire/' . BUILDWIRE_VERSION,
					'headers'             => array( 'Accept' => 'application/json' ),
				)
			);
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				return null;
			}
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $json ) || ! isset( $json['client_id'] ) || $json['client_id'] !== $client_id || empty( $json['redirect_uris'] ) || ! is_array( $json['redirect_uris'] ) ) {
				return null;
			}
			$doc = array(
				'name'          => isset( $json['client_name'] ) ? substr( sanitize_text_field( (string) $json['client_name'] ), 0, 80 ) : (string) wp_parse_url( $client_id, PHP_URL_HOST ),
				'redirect_uris' => array_values( array_filter( array_map( 'esc_url_raw', $json['redirect_uris'] ), array( __CLASS__, 'valid_redirect' ) ) ),
			);
			set_transient( $cache, $doc, DAY_IN_SECONDS );
		}
		return $doc;
	}

	/**
	 * Authorization request parameters, sanitized.
	 *
	 * @param array $src Source array.
	 * @return array
	 */
	private static function params( $src ) {
		$out = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $key ) {
			$out[ $key ] = isset( $src[ $key ] ) ? trim( sanitize_text_field( wp_unslash( (string) $src[ $key ] ) ) ) : '';
		}
		$out['redirect_uri'] = isset( $src['redirect_uri'] ) ? esc_url_raw( wp_unslash( (string) $src['redirect_uri'] ) ) : '';
		return $out;
	}

	/**
	 * Send the user back to the client.
	 *
	 * @param string $redirect_uri Registered redirect URI.
	 * @param array  $args         Query args.
	 */
	private static function back_to_client( $redirect_uri, $args ) {
		$args['iss'] = self::issuer();
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the client's redirect URI is on another host by design and was matched exactly against its registration.
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $redirect_uri ) );
		exit;
	}

	/**
	 * Authorization endpoint: consent screen and decision.
	 */
	private static function authorize( array $vars ) {
		$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$p    = self::params( $vars );
		// Sign-in first: an app's metadata document is only fetched for a signed-in editor.
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( add_query_arg( array_map( 'rawurlencode', array_filter( $p, 'strlen' ) ), self::url( 'authorize' ) ) ) );
			exit;
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			/* translators: %s: product name, BuildWire unless an add-on changed it. */
			self::page_error( sprintf( __( 'Your account cannot edit pages, so it cannot connect %s. Sign in as an editor or administrator.', 'buildwire' ), self::brand()['name'] ) );
		}
		$client = '' !== $p['client_id'] ? self::client( $p['client_id'] ) : null;
		if ( ! $client ) {
			self::page_error( __( 'This app is not registered with this site, or its details could not be loaded.', 'buildwire' ) );
		}
		if ( ! in_array( $p['redirect_uri'], (array) $client['redirect_uris'], true ) ) {
			self::page_error( __( 'The app sent a return address that does not match its registration, so the request was stopped.', 'buildwire' ) );
		}
		if ( 'code' !== $p['response_type'] ) {
			self::back_to_client( $p['redirect_uri'], array( 'error' => 'unsupported_response_type', 'state' => $p['state'] ) );
		}
		if ( '' === $p['code_challenge'] || 'S256' !== $p['code_challenge_method'] ) {
			self::back_to_client( $p['redirect_uri'], array( 'error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.', 'state' => $p['state'] ) );
		}
		if ( ! $post ) {
			self::page_consent( $p, $client );
		}
		check_admin_referer( 'buildwire_oauth_' . $p['client_id'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just above.
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		if ( 'allow' !== $decision ) {
			self::back_to_client( $p['redirect_uri'], array( 'error' => 'access_denied', 'state' => $p['state'] ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just above.
		$profile  = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : 'draft';
		$profiles = BuildWire_Auth::grantable_profiles( 'oauth' );
		if ( ! isset( $profiles[ $profile ] ) ) {
			$profile = isset( $profiles['draft'] ) || ! $profiles ? 'draft' : (string) key( $profiles );
		}
		$code = wp_generate_password( 48, false );
		set_transient(
			'buildwire_oauth_' . hash( 'sha256', $code ),
			array(
				'client_id'    => $p['client_id'],
				'client_name'  => $client['name'],
				'redirect_uri' => $p['redirect_uri'],
				'challenge'    => $p['code_challenge'],
				'user_id'      => get_current_user_id(),
				'profile'      => $profile,
			),
			self::CODE_TTL
		);
		self::back_to_client(
			$p['redirect_uri'],
			array(
				'code'  => $code,
				'state' => $p['state'],
			)
		);
	}

	/**
	 * Token endpoint: trade a code for a BuildWire key.
	 */
	public static function token( $request ) {
		$body = (array) $request->get_params();
		$get  = function ( $key ) use ( $body ) {
			return isset( $body[ $key ] ) ? trim( sanitize_text_field( (string) $body[ $key ] ) ) : '';
		};
		if ( 'authorization_code' !== $get( 'grant_type' ) ) {
			return self::rest_error( 'unsupported_grant_type', 'Only authorization_code is supported.' );
		}
		$code = $get( 'code' );
		$slot = 'buildwire_oauth_' . hash( 'sha256', $code );
		$data = '' !== $code ? get_transient( $slot ) : false;
		delete_transient( $slot );
		if ( ! is_array( $data ) ) {
			return self::rest_error( 'invalid_grant', 'The code is unknown, used or expired.' );
		}
		$redirect = isset( $body['redirect_uri'] ) ? esc_url_raw( (string) $body['redirect_uri'] ) : '';
		if ( $get( 'client_id' ) !== $data['client_id'] || $redirect !== $data['redirect_uri'] ) {
			return self::rest_error( 'invalid_grant', 'The client or redirect URI does not match the code.' );
		}
		$verifier = isset( $body['code_verifier'] ) ? (string) $body['code_verifier'] : '';
		$expected = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 is defined as base64url of SHA-256.
		if ( '' === $verifier || ! hash_equals( $data['challenge'], $expected ) ) {
			return self::rest_error( 'invalid_grant', 'PKCE verification failed.' );
		}
		/* translators: 1: app name, 2: date. */
		$name     = sprintf( __( '%1$s (signed in %2$s)', 'buildwire' ), $data['client_name'], wp_date( 'j M Y' ) );
		$profiles = BuildWire_Auth::profiles();
		$order    = array_keys( $profiles );
		/**
		 * Filter the key level an OAuth sign-in gets, just before its key is created. Return a lower
		 * level to cap it; a higher or unknown level is ignored.
		 *
		 * @since 1.3.1
		 *
		 * @param string $profile   Level the user chose on the sign-in screen.
		 * @param int    $user_id   User who approved the app.
		 * @param string $client_id OAuth client id of the app.
		 */
		$profile = (string) apply_filters( 'buildwire_oauth_key_profile', (string) $data['profile'], (int) $data['user_id'], (string) $data['client_id'] );
		$chosen  = array_search( (string) $data['profile'], $order, true );
		$wanted  = array_search( $profile, $order, true );
		if ( false === $wanted || false === $chosen || $wanted > $chosen ) {
			$profile = (string) $data['profile'];
		}
		$key = BuildWire_Auth::create_key( $name, (int) $data['user_id'], $profile, array() );
		if ( is_wp_error( $key ) ) {
			return self::rest_error( 'server_error', $key->get_error_message(), 500 );
		}
		BuildWire_Auth::bind_oauth_client( $key['id'], $data['client_id'] );
		return self::rest_json(
			array(
				'access_token' => $key['secret'],
				'token_type'   => 'Bearer',
				'scope'        => 'buildwire',
			)
		);
	}

	/**
	 * Shared page shell.
	 *
	 * @param string $title Title.
	 * @param string $body  Inner HTML, already escaped.
	 */
	private static function page( $title, $body ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: DENY' );
		wp_register_style( 'buildwire-oauth', BUILDWIRE_URL . 'assets/oauth.css', array(), BUILDWIRE_VERSION . '.' . filemtime( BUILDWIRE_DIR . 'assets/oauth.css' ) );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
		echo '<title>' . esc_html( $title . ' | ' . get_bloginfo( 'name' ) ) . '</title>';
		wp_print_styles( 'buildwire-oauth' );
		echo '</head><body class="bwo">';
		echo '<main class="bwo-card">' . wp_kses( $body, self::page_html() ) . '</main>';
		/* translators: %s: product name, BuildWire unless an add-on changed it. */
		echo '<p class="bwo-foot">' . esc_html( sprintf( __( 'Secured by %s', 'buildwire' ), self::brand()['name'] ) ) . '</p></body></html>';
		exit;
	}

	/**
	 * Name and icon shown on the sign-in screens.
	 *
	 * @return array{name:string,icon:string}
	 */
	private static function brand() {
		$default = array(
			'name' => 'BuildWire',
			'icon' => BUILDWIRE_URL . 'assets/icon.svg',
		);
		/**
		 * Filter the product name and icon on the OAuth sign-in screens, for example for an agency
		 * that connects AI apps under its own name. The site name is always shown as well.
		 *
		 * @since 1.3.1
		 *
		 * @param array $brand name (plain text) and icon (image URL, shown at 48 by 48 pixels).
		 */
		$brand = apply_filters( 'buildwire_oauth_brand', $default );
		$brand = is_array( $brand ) ? $brand : array();
		$name  = isset( $brand['name'] ) ? trim( sanitize_text_field( (string) $brand['name'] ) ) : '';
		$icon  = isset( $brand['icon'] ) ? esc_url_raw( (string) $brand['icon'] ) : '';
		return array(
			'name' => '' !== $name ? $name : $default['name'],
			'icon' => '' !== $icon ? $icon : $default['icon'],
		);
	}

	/**
	 * HTML allowed on the sign-in screens.
	 *
	 * @return array
	 */
	private static function page_html() {
		$common = array( 'class' => true );
		return array(
			'div'      => $common,
			'span'     => array_merge( $common, array( 'aria-hidden' => true ) ),
			'p'        => $common,
			'h1'       => $common,
			'strong'   => array(),
			'b'        => array(),
			'em'       => array(),
			'small'    => array(),
			'br'       => array(),
			'a'        => array( 'href' => true, 'class' => true ),
			'img'      => array( 'src' => true, 'width' => true, 'height' => true, 'alt' => true, 'class' => true ),
			'form'     => array( 'method' => true, 'action' => true, 'class' => true ),
			'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'id' => true, 'class' => true ),
			'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'class' => true ),
			'fieldset' => $common,
			'legend'   => $common,
			'label'    => array( 'for' => true, 'class' => true ),
			'ul'       => $common,
			'li'       => $common,
		);
	}

	/**
	 * Header block with the mark.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function head( $title ) {
		return '<div class="bwo-head"><img src="' . esc_url( self::brand()['icon'] ) . '" width="48" height="48" alt=""><div><p class="bwo-site">' . esc_html( get_bloginfo( 'name' ) ) . '</p><h1>' . esc_html( $title ) . '</h1></div></div>';
	}

	/**
	 * Error page.
	 *
	 * @param string $message Message.
	 */
	private static function page_error( $message ) {
		status_header( 400 );
		self::page( __( 'Connection stopped', 'buildwire' ), self::head( __( 'Connection stopped', 'buildwire' ) ) . '<p class="bwo-text">' . esc_html( $message ) . '</p><p class="bwo-text">' . esc_html__( 'Close this tab and start the connection again from your AI app.', 'buildwire' ) . '</p>' );
	}

	/**
	 * Consent screen.
	 *
	 * @param array $p      Request parameters.
	 * @param array $client Client.
	 */
	private static function page_consent( $p, $client ) {
		$user  = wp_get_current_user();
		$host  = (string) wp_parse_url( $p['redirect_uri'], PHP_URL_HOST );
		$here  = self::url( 'authorize' );
		$again = add_query_arg( array_map( 'rawurlencode', $p ), $here );
		$body  = self::head( __( 'Connect an AI app', 'buildwire' ) );
		$body .= '<div class="bwo-app"><span class="bwo-app__icon" aria-hidden="true">' . esc_html( strtoupper( substr( $client['name'], 0, 1 ) ) ) . '</span><div><strong>' . esc_html( $client['name'] ) . '</strong><span>' . esc_html( sprintf( /* translators: %s: host name. */ __( 'Returns to %s', 'buildwire' ), $host ) ) . '</span></div></div>';
		$body .= '<p class="bwo-text">' . sprintf(
			/* translators: 1: app name, 2: site name, 3: product name (BuildWire unless an add-on changed it). */
			esc_html__( '%1$s wants to work on %2$s through %3$s: pages, content and media. Choose what it may do. You can revoke it any time under %3$s, Keys.', 'buildwire' ),
			'<strong>' . esc_html( $client['name'] ) . '</strong>',
			'<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>',
			esc_html( self::brand()['name'] )
		) . '</p>';
		// The request's OAuth values travel in the form address, so the decision is read the same way as the screen.
		$body .= '<form method="post" action="' . esc_url( add_query_arg( array_map( 'rawurlencode', array_filter( $p, 'strlen' ) ), self::url( 'authorize' ) ) ) . '">';
		$body .= wp_nonce_field( 'buildwire_oauth_' . $p['client_id'], '_wpnonce', true, false );
		$body .= '<fieldset class="bwo-choices"><legend>' . esc_html__( 'Permission', 'buildwire' ) . '</legend>';
		$choices = BuildWire_Auth::grantable_profiles( 'oauth' );
		$default = isset( $choices['draft'] ) || ! $choices ? 'draft' : (string) key( $choices );
		foreach ( $choices as $slug => $profile ) {
			$body .= '<label class="bwo-choice"><input type="radio" name="profile" value="' . esc_attr( $slug ) . '"' . checked( $default, $slug, false ) . '><span><strong>' . esc_html( $profile['label'] ) . ( 'draft' === $slug ? ' <em>' . esc_html__( 'Recommended', 'buildwire' ) . '</em>' : '' ) . '</strong><small>' . esc_html( $profile['help'] ) . '</small></span></label>';
		}
		$all = BuildWire_Auth::profiles();
		if ( isset( $all['admin'] ) && ! isset( $choices['admin'] ) && empty( BuildWire_Gate::safety()['admin_tools'] ) && user_can( $user, 'manage_options' ) ) {
			/* translators: %s: Site admin level label. */
			$body .= '<p class="bwo-note">' . esc_html( sprintf( __( '%s is not offered because admin tools are off. To give an app full site admin access, open BuildWire, Setup in wp-admin and allow it there first.', 'buildwire' ), $all['admin']['label'] ) ) . '</p>';
		}
		$body .= '</fieldset><div class="bwo-actions"><button type="submit" name="decision" value="allow" class="bwo-btn bwo-btn--allow">' . esc_html__( 'Allow', 'buildwire' ) . '</button><button type="submit" name="decision" value="deny" class="bwo-btn bwo-btn--deny">' . esc_html__( 'Deny', 'buildwire' ) . '</button></div></form>';
		$body .= '<p class="bwo-who">' . sprintf(
			/* translators: %s: user name. */
			esc_html__( 'Signed in as %s.', 'buildwire' ),
			'<b>' . esc_html( $user->display_name ) . '</b>'
		) . ' <a href="' . esc_url( wp_logout_url( $again ) ) . '">' . esc_html__( 'Use another account', 'buildwire' ) . '</a></p>';
		self::page( __( 'Connect an AI app', 'buildwire' ), $body );
	}
}
