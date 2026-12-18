<?php
/**
 * Connection keys and per-key permission profiles.
 *
 * A key is a random secret shown once. Only its hash is stored. Each key acts as one
 * WordPress user and is limited by a profile and an optional page allow-list, on top
 * of that user's own capabilities.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key storage, request authentication and permission checks.
 */
final class BuildWire_Auth {

	const OPTION = 'buildwire_keys';
	const PREFIX = 'bw_';

	/**
	 * Key used for the current request.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Depth of internal REST requests made by BuildWire tools for the current key.
	 *
	 * @var int
	 */
	private static $internal = 0;

	/**
	 * Run a core REST request on behalf of a BuildWire tool. The key's scope limit is lifted
	 * for this one internal request only; the user's own capabilities still apply.
	 *
	 * @param string $method Method.
	 * @param string $route  Route, e.g. /wp/v2/templates.
	 * @param array  $params Parameters.
	 * @return array|WP_Error Response data.
	 */
	public static function rest( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		++self::$internal;
		$response = rest_do_request( $request );
		--self::$internal;
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		return $response->get_data();
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'determine_current_user', array( __CLASS__, 'authenticate' ), 30 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'limit_to_namespace' ), 5, 3 );
	}

	/**
	 * Permission profiles. Each one includes everything in the profiles before it.
	 *
	 * @return array
	 */
	public static function profiles() {
		return array(
			'read'      => array(
				'label' => __( 'Read only', 'buildwire' ),
				'help'  => __( 'Inspect pages, design tokens and media. No changes.', 'buildwire' ),
				'rank'  => 0,
			),
			'draft'     => array(
				'label' => __( 'Build drafts', 'buildwire' ),
				'help'  => __( 'Create and edit draft pages, upload media, undo. Cannot touch published pages.', 'buildwire' ),
				'rank'  => 1,
			),
			'edit'      => array(
				'label' => __( 'Edit live pages', 'buildwire' ),
				'help'  => __( 'Everything in Build drafts, plus edits to published pages. Cannot publish or unpublish.', 'buildwire' ),
				'rank'  => 2,
			),
			'publisher' => array(
				'label' => __( 'Full access', 'buildwire' ),
				'help'  => __( 'Everything, including publishing and unpublishing pages.', 'buildwire' ),
				'rank'  => 3,
			),
			'admin'     => array(
				'label' => __( 'Site admin', 'buildwire' ),
				'help'  => __( 'Full access plus site administration: plugins, themes, users, settings and maintenance. Only when admin tools are on.', 'buildwire' ),
				'rank'  => 4,
			),
		);
	}

	/**
	 * Profiles the current user may give a new key. Site admin needs an administrator and the
	 * admin tools switch on the Safety screen.
	 *
	 * @param string $context Where the choice is offered: admin (Setup screen) or oauth (sign-in screen).
	 * @return array
	 */
	public static function grantable_profiles( $context = 'admin' ) {
		$all      = self::profiles();
		$profiles = $all;
		if ( empty( BuildWire_Gate::safety()['admin_tools'] ) || ! current_user_can( 'manage_options' ) ) {
			unset( $profiles['admin'] );
		}
		/**
		 * Filter the key levels the current user may choose. Add-ons can remove levels, for example
		 * to cap what a role may grant. Levels that BuildWire does not know, or that it already
		 * removed, are ignored, so this filter can only narrow the choice.
		 *
		 * @since 1.3.1
		 *
		 * @param array  $profiles Profile slug => array( label, help ).
		 * @param int    $user_id  Current user.
		 * @param string $context  admin (new key on the Setup screen), oauth (sign-in screen) or
		 *                         change (moving an existing key; $user_id is then the key user).
		 * @param array  $key      With context change: the key record (name, profile, user_id,
		 *                         oauth_client). Empty otherwise.
		 */
		$filtered = apply_filters( 'buildwire_grantable_profiles', $profiles, get_current_user_id(), (string) $context, array() );
		return is_array( $filtered ) ? array_intersect_key( $profiles, $filtered ) : $profiles;
	}

	/**
	 * Note the first successful call made with a key.
	 *
	 * @param string $id Key id.
	 */
	public static function mark_first_call( $id ) {
		$keys = self::keys();
		if ( isset( $keys[ $id ] ) && empty( $keys[ $id ]['first_call'] ) ) {
			$keys[ $id ]['first_call'] = time();
			update_option( self::OPTION, $keys, false );
			if ( self::$current && $id === self::$current['id'] ) {
				self::$current['first_call'] = $keys[ $id ]['first_call'];
			}
		}
	}

	/**
	 * All stored keys, without hashes removed.
	 *
	 * @return array
	 */
	public static function keys() {
		$keys = get_option( self::OPTION, array() );
		return is_array( $keys ) ? $keys : array();
	}

	/**
	 * Create a key.
	 *
	 * @param string $name    Label.
	 * @param int    $user_id User the key acts as.
	 * @param string $profile Profile slug.
	 * @param int[]  $pages   Optional allow-list of post ids.
	 * @return array{id:string,secret:string}|WP_Error
	 */
	public static function create_key( $name, $user_id, $profile, array $pages = array() ) {
		$profiles = self::profiles();
		if ( ! isset( $profiles[ $profile ] ) ) {
			return BuildWire_Util::error( 'bad_profile', __( 'Unknown permission profile.', 'buildwire' ) );
		}
		$user = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, 'edit_pages' ) ) {
			return BuildWire_Util::error( 'bad_user', __( 'The key user must be able to edit pages.', 'buildwire' ) );
		}
		if ( 'admin' === $profile && ( empty( BuildWire_Gate::safety()['admin_tools'] ) || ! user_can( $user, 'manage_options' ) ) ) {
			return BuildWire_Util::error( 'bad_profile', __( 'Site admin keys need an administrator and admin tools turned on under BuildWire, Safety.', 'buildwire' ) );
		}
		$id     = BuildWire_Util::hex_id( 12 );
		$secret = self::PREFIX . $id . '_' . wp_generate_password( 40, false, false );
		$keys   = self::keys();
		$keys[ $id ] = array(
			'id'        => $id,
			'name'      => sanitize_text_field( $name ) ? sanitize_text_field( $name ) : __( 'AI client', 'buildwire' ),
			'hash'      => wp_hash_password( $secret ),
			'user_id'   => (int) $user_id,
			'profile'   => $profile,
			'pages'     => array_values( array_filter( array_map( 'absint', $pages ) ) ),
			'created'   => time(),
			'last_used' => 0,
		);
		update_option( self::OPTION, $keys, false );
		return array(
			'id'     => $id,
			'secret' => $secret,
		);
	}

	/**
	 * Post ids a limited key may use, or an empty array when the request may use every page.
	 *
	 * @return int[]
	 */
	public static function allowed_pages() {
		return self::$current && ! empty( self::$current['pages'] ) ? array_map( 'intval', (array) self::$current['pages'] ) : array();
	}

	/**
	 * May the client read one post: a user who can edit it, and inside a limited key's pages.
	 *
	 * @param int $post_id Post id.
	 * @return bool|WP_Error
	 */
	public static function can_read_post( $post_id ) {
		$read = self::can_read();
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return BuildWire_Util::error( 'not_found', __( 'No post with that id.', 'buildwire' ), array( 'status' => 404 ) );
		}
		$pages = self::allowed_pages();
		if ( $pages && ! in_array( (int) $post->ID, $pages, true ) ) {
			return self::deny( __( 'This key is not allowed to read that page.', 'buildwire' ) );
		}
		return current_user_can( 'edit_post', $post->ID ) ? true : self::deny( __( 'The connected user cannot edit this post.', 'buildwire' ) );
	}

	/**
	 * Store which OAuth app a key belongs to, and revoke that app's earlier keys for the same
	 * user, so signing in again replaces the old key instead of adding another.
	 *
	 * @param string $id        New key id.
	 * @param string $client_id OAuth client id.
	 */
	public static function bind_oauth_client( $id, $client_id ) {
		$keys = self::keys();
		if ( ! isset( $keys[ $id ] ) ) {
			return;
		}
		$user = (int) $keys[ $id ]['user_id'];
		foreach ( $keys as $other => $key ) {
			if ( $other !== $id && isset( $key['oauth_client'] ) && $client_id === $key['oauth_client'] && $user === (int) $key['user_id'] ) {
				unset( $keys[ $other ] );
			}
		}
		$keys[ $id ]['oauth_client'] = (string) $client_id;
		update_option( self::OPTION, $keys, false );
	}

	/**
	 * Change the access level of an existing key. The key keeps acting as the same user, so the
	 * same rules as a new key apply: Site admin needs an administrator key user and admin tools on,
	 * and add-ons can narrow the levels through buildwire_grantable_profiles (context "change").
	 * The new level applies from the app's next request; the app does not need to reconnect.
	 *
	 * @param string $id      Key id.
	 * @param string $profile New profile slug.
	 * @return true|WP_Error
	 */
	public static function change_profile( $id, $profile ) {
		$keys = self::keys();
		if ( ! isset( $keys[ $id ] ) ) {
			return BuildWire_Util::error( 'bad_key', __( 'That key no longer exists.', 'buildwire' ) );
		}
		$user = get_userdata( (int) $keys[ $id ]['user_id'] );
		if ( ! $user || ! user_can( $user, 'edit_pages' ) ) {
			return BuildWire_Util::error( 'bad_user', __( 'The key user must be able to edit pages.', 'buildwire' ) );
		}
		if ( 'admin' === $profile && ( empty( BuildWire_Gate::safety()['admin_tools'] ) || ! user_can( $user, 'manage_options' ) ) ) {
			return BuildWire_Util::error( 'bad_profile', __( 'Site admin keys need an administrator and admin tools turned on under BuildWire, Safety.', 'buildwire' ) );
		}
		$choices = self::change_choices( $keys[ $id ], true );
		if ( ! isset( $choices[ $profile ] ) || ! empty( $choices[ $profile ]['bw_locked'] ) ) {
			return BuildWire_Util::error( 'bad_profile', __( 'That level is not allowed for this key\'s user.', 'buildwire' ) );
		}
		$keys[ $id ]['profile']         = $profile;
		$keys[ $id ]['profile_changed'] = time();
		$keys[ $id ]['changed_by']      = get_current_user_id();
		update_option( self::OPTION, $keys, false );
		return true;
	}

	/**
	 * Levels an existing key may be moved to. Site admin is left in only when the key user is an
	 * administrator; whether admin tools are on is checked when saving. Add-ons can narrow the
	 * list through buildwire_grantable_profiles with context "change" and the key as 4th argument.
	 *
	 * @param array $key        Key record.
	 * @param bool  $with_admin Keep Site admin when the key user is an administrator.
	 * @return array Profile slug => profile.
	 */
	public static function change_choices( array $key, $with_admin = true ) {
		$profiles = self::profiles();
		$user_id  = isset( $key['user_id'] ) ? (int) $key['user_id'] : 0;
		if ( ! $with_admin || ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			unset( $profiles['admin'] );
		}
		/** This filter is documented in includes/class-buildwire-auth.php (grantable_profiles). */
		$filtered = apply_filters( 'buildwire_grantable_profiles', $profiles, $user_id, 'change', $key );
		$out      = is_array( $filtered ) ? array_intersect_key( $profiles, $filtered ) : $profiles;
		// The level the key has now always stays visible, so the form shows where it stands.
		if ( isset( $key['profile'] ) && ! isset( $out[ $key['profile'] ] ) && isset( self::profiles()[ $key['profile'] ] ) ) {
			$out[ $key['profile'] ] = self::profiles()[ $key['profile'] ];
			$out[ $key['profile'] ]['bw_locked'] = true;
		}
		return $out;
	}

	/**
	 * Rename a key. Only the label changes; the secret, level and app stay the same.
	 *
	 * @param string $id   Key id.
	 * @param string $name New name.
	 * @return true|WP_Error
	 */
	public static function rename_key( $id, $name ) {
		$keys = self::keys();
		$name = trim( sanitize_text_field( (string) $name ) );
		if ( ! isset( $keys[ $id ] ) ) {
			return BuildWire_Util::error( 'bad_key', __( 'That key no longer exists.', 'buildwire' ) );
		}
		if ( '' === $name ) {
			return BuildWire_Util::error( 'bad_name', __( 'Give the key a name.', 'buildwire' ) );
		}
		$keys[ $id ]['name'] = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80 ) : substr( $name, 0, 80 );
		update_option( self::OPTION, $keys, false );
		return true;
	}

	/**
	 * Delete a key.
	 *
	 * @param string $id Key id.
	 */
	public static function revoke_key( $id ) {
		$keys = self::keys();
		unset( $keys[ $id ] );
		update_option( self::OPTION, $keys, false );
	}

	/**
	 * Is this request aimed at the BuildWire REST namespace.
	 *
	 * @return bool
	 */
	private static function is_buildwire_request() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		// Only the URL path counts, never the query string.
		if ( 0 === strpos( $path, $base . '/' . trim( rest_get_url_prefix(), '/' ) . '/buildwire/' ) ) {
			return true;
		}
		// Sites without pretty permalinks route REST requests through ?rest_route=.
		$query = array();
		wp_parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $query );
		return isset( $query['rest_route'] ) && is_string( $query['rest_route'] ) && 0 === strpos( $query['rest_route'], '/buildwire/' );
	}

	/**
	 * A BuildWire key signs in to BuildWire routes only. Any other REST route reached with a
	 * key is refused, so a key never works for the rest of the REST API.
	 *
	 * @param mixed           $result  Response so far.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function limit_to_namespace( $result, $server, $request ) {
		if ( self::$internal ) {
			return $result;
		}
		if ( self::$current && 0 !== strpos( (string) $request->get_route(), '/buildwire/' ) ) {
			return new WP_Error( 'buildwire_key_scope', __( 'BuildWire keys only work for BuildWire routes.', 'buildwire' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Read a key secret from the request headers.
	 *
	 * @return string
	 */
	private static function request_secret() {
		$header = '';
		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}
		if ( 0 === stripos( $header, 'Bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}
		if ( isset( $_SERVER['HTTP_X_BUILDWIRE_KEY'] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_BUILDWIRE_KEY'] ) ) );
		}
		return '';
	}

	/**
	 * Log a request in as the key's user when it carries a valid BuildWire key.
	 *
	 * @param int|false $user_id User id found so far.
	 * @return int|false
	 */
	public static function authenticate( $user_id ) {
		if ( ! self::is_buildwire_request() ) {
			return $user_id;
		}
		$secret = self::request_secret();
		if ( '' === $secret || 0 !== strpos( $secret, self::PREFIX ) ) {
			return $user_id;
		}
		$parts = explode( '_', $secret, 3 );
		$id    = isset( $parts[1] ) ? $parts[1] : '';
		$keys  = self::keys();
		if ( '' === $id || ! isset( $keys[ $id ] ) || ! wp_check_password( $secret, $keys[ $id ]['hash'] ) ) {
			return $user_id;
		}
		$key = $keys[ $id ];
		if ( ! get_userdata( $key['user_id'] ) ) {
			return $user_id;
		}
		self::$current = $key;
		if ( time() - (int) $key['last_used'] > 300 ) {
			$keys[ $id ]['last_used'] = time();
			update_option( self::OPTION, $keys, false );
		}
		return (int) $key['user_id'];
	}

	/**
	 * The key for this request, if any.
	 *
	 * @return array|null
	 */
	public static function current_key() {
		return self::$current;
	}

	/**
	 * Profile in force for this request. Sessions without a key get full access,
	 * still bounded by the user's own capabilities.
	 *
	 * @return string
	 */
	public static function current_profile() {
		if ( self::$current ) {
			return self::$current['profile'];
		}
		// Application Passwords and WP-CLI: full access, and site admin only when an administrator
		// is signed in and admin tools are on.
		return ( ! empty( BuildWire_Gate::safety()['admin_tools'] ) && current_user_can( 'manage_options' ) ) ? 'admin' : 'publisher';
	}

	/**
	 * Does the current profile reach a level.
	 *
	 * @param string $level Profile slug.
	 * @return bool
	 */
	public static function profile_allows( $level ) {
		$profiles = self::profiles();
		$have     = $profiles[ self::current_profile() ]['rank'];
		$need     = isset( $profiles[ $level ] ) ? $profiles[ $level ]['rank'] : 99;
		return $have >= $need;
	}

	/**
	 * May the current client reach the MCP endpoint at all.
	 *
	 * @return bool|WP_Error
	 */
	public static function transport_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'buildwire_unauthorized', __( 'Authenticate with a BuildWire key (Authorization: Bearer bw_...) or a WordPress Application Password.', 'buildwire' ), array( 'status' => 401 ) );
		}
		if ( ! self::$current ) {
			$settings = BuildWire_Admin::settings();
			if ( empty( $settings['allow_app_passwords'] ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
				return new WP_Error( 'buildwire_key_required', __( 'This site only accepts BuildWire keys. Create one under BuildWire in wp-admin.', 'buildwire' ), array( 'status' => 403 ) );
			}
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'buildwire_forbidden', __( 'The connected user cannot edit pages.', 'buildwire' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Read access to the site.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_read() {
		return current_user_can( 'edit_pages' ) ? true : self::deny( __( 'Reading requires a user who can edit pages.', 'buildwire' ) );
	}

	/**
	 * May the client create a new page.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_create() {
		if ( ! self::profile_allows( 'draft' ) ) {
			return self::deny( __( 'This key is read only.', 'buildwire' ) );
		}
		if ( self::$current && ! empty( self::$current['pages'] ) ) {
			return self::deny( __( 'This key is limited to specific pages and cannot create new ones.', 'buildwire' ) );
		}
		return current_user_can( 'edit_pages' ) ? true : self::deny( __( 'The connected user cannot create pages.', 'buildwire' ) );
	}

	/**
	 * May the client change an existing post.
	 *
	 * @param int  $post_id     Post id.
	 * @param bool $allow_trash Allow a post in the trash (undo restores it).
	 * @return bool|WP_Error
	 */
	public static function can_edit( $post_id, $allow_trash = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return BuildWire_Util::error( 'not_found', __( 'No post with that id.', 'buildwire' ), array( 'status' => 404 ) );
		}
		if ( 'trash' === $post->post_status && ! $allow_trash ) {
			return BuildWire_Util::error( 'in_trash', __( 'This page is in the trash. Restore it with buildwire/undo or in wp-admin first.', 'buildwire' ) );
		}
		if ( ! self::profile_allows( 'draft' ) ) {
			return self::deny( __( 'This key is read only.', 'buildwire' ) );
		}
		if ( self::$current && ! empty( self::$current['pages'] ) && ! in_array( (int) $post->ID, self::$current['pages'], true ) ) {
			return self::deny( __( 'This key is not allowed to edit that page.', 'buildwire' ) );
		}
		$live = in_array( $post->post_status, array( 'publish', 'private', 'future' ), true );
		if ( $live && ! self::profile_allows( 'edit' ) ) {
			return self::deny( __( 'This key can only edit drafts. Ask the site owner for the "Edit live pages" profile, or duplicate the page as a draft first.', 'buildwire' ) );
		}
		return current_user_can( 'edit_post', $post->ID ) ? true : self::deny( __( 'The connected user cannot edit this post.', 'buildwire' ) );
	}

	/**
	 * May the client change publish status.
	 *
	 * @param int  $post_id     Post id.
	 * @param bool $allow_trash Allow a post in the trash (undo restores it).
	 * @return bool|WP_Error
	 */
	public static function can_publish( $post_id, $allow_trash = false ) {
		$edit = self::can_edit( $post_id, $allow_trash );
		if ( is_wp_error( $edit ) ) {
			return $edit;
		}
		if ( ! self::profile_allows( 'publisher' ) ) {
			return self::deny( __( 'This key cannot publish. Share the preview link with the site owner instead.', 'buildwire' ) );
		}
		$type = get_post_type_object( get_post_type( $post_id ) );
		return ( $type && current_user_can( $type->cap->publish_posts ) ) ? true : self::deny( __( 'The connected user cannot publish this post type.', 'buildwire' ) );
	}

	/**
	 * May the client upload media.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_upload() {
		if ( ! self::profile_allows( 'draft' ) ) {
			return self::deny( __( 'This key is read only.', 'buildwire' ) );
		}
		return current_user_can( 'upload_files' ) ? true : self::deny( __( 'The connected user cannot upload files.', 'buildwire' ) );
	}

	/**
	 * Permission error.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function deny( $message ) {
		return new WP_Error( 'buildwire_forbidden', $message, array( 'status' => 403 ) );
	}
}
