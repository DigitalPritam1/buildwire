<?php
/**
 * Shareable previews: a time-limited link that shows a draft to anyone holding it,
 * so an AI client's own browser (or a client of yours) can see the page without
 * logging in. Off until a link is created for that page; links expire.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public draft preview links.
 */
final class BuildWire_Preview {

	const META  = '_buildwire_preview';
	const PARAM = 'bw_preview';

	/**
	 * Post id being shown through a valid link, for this request.
	 *
	 * @var int
	 */
	private static $showing = 0;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'posts_results', array( __CLASS__, 'posts_results' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'send_headers', array( __CLASS__, 'headers' ) );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_redirect' ) );
	}

	/**
	 * Register the preview token as a public query variable.
	 *
	 * @param string[] $vars Query variables.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::PARAM;
		return $vars;
	}

	/**
	 * Keep the token in the URL: no canonical redirect while showing a shared preview.
	 *
	 * @param string|false $url Redirect URL.
	 * @return string|false
	 */
	public static function no_redirect( $url ) {
		return self::$showing ? false : $url;
	}

	/**
	 * Create a link.
	 *
	 * @param int $post_id Post id.
	 * @param int $hours   Lifetime in hours.
	 * @return array
	 */
	public static function create( $post_id, $hours ) {
		$hours   = max( 1, min( 168, (int) $hours ) );
		$token   = wp_generate_password( 32, false, false );
		$expires = time() + $hours * HOUR_IN_SECONDS;
		update_post_meta(
			$post_id,
			self::META,
			array(
				'hash'    => wp_hash( $token ),
				'expires' => $expires,
			)
		);
		$url = add_query_arg(
			array(
				'page_id'   => 'page' === get_post_type( $post_id ) ? $post_id : null,
				'p'         => 'page' === get_post_type( $post_id ) ? null : $post_id,
				self::PARAM => $post_id . '.' . $token,
			),
			home_url( '/' )
		);
		return array(
			'share_url'  => $url,
			'expires_at' => gmdate( 'c', $expires ),
			'note'       => 'Anyone with this link can view the page until it expires. Open it in your browser tool to check layout at desktop and mobile widths. Call buildwire/share-preview with revoke true to switch it off.',
		);
	}

	/**
	 * Revoke a link.
	 *
	 * @param int $post_id Post id.
	 */
	public static function revoke( $post_id ) {
		delete_post_meta( $post_id, self::META );
	}

	/**
	 * Is the request carrying a valid token for a post.
	 *
	 * @param int    $post_id Post id.
	 * @param string $raw     Token from the query, as post_id.secret.
	 * @return bool
	 */
	private static function valid_for( $post_id, $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		if ( '' === $raw || false === strpos( $raw, '.' ) ) {
			return false;
		}
		list( $id, $token ) = explode( '.', $raw, 2 );
		if ( (int) $id !== (int) $post_id ) {
			return false;
		}
		$meta = get_post_meta( $post_id, self::META, true );
		return is_array( $meta ) && ! empty( $meta['hash'] ) && (int) $meta['expires'] > time() && hash_equals( $meta['hash'], wp_hash( $token ) );
	}

	/**
	 * Let the main query show a draft for a valid link.
	 *
	 * @param WP_Post[] $posts Posts.
	 * @param WP_Query  $query Query.
	 * @return WP_Post[]
	 */
	public static function posts_results( $posts, $query ) {
		if ( is_admin() || ! $query->is_main_query() || 1 !== count( $posts ) ) {
			return $posts;
		}
		$post = $posts[0];
		if ( in_array( $post->post_status, array( 'draft', 'pending', 'future', 'private' ), true ) && self::valid_for( $post->ID, $query->get( self::PARAM ) ) ) {
			self::$showing     = $post->ID;
			$post->post_status = 'publish';
			$posts[0]          = $post;
		}
		return $posts;
	}

	/**
	 * Keep shared previews out of search engines.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( self::$showing || '' !== (string) get_query_var( self::PARAM ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * No caching or indexing of preview responses.
	 *
	 * @param WP $wp Current request.
	 */
	public static function headers( $wp ) {
		if ( is_object( $wp ) && ! empty( $wp->query_vars[ self::PARAM ] ) ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
			}
		}
	}
}
