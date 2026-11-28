<?php
/**
 * Background gradients for sections built with build-page or add-sections. BuildWire builds
 * each gradient itself from checked colour values (BuildWire_Composer::gradient()) and stores
 * only those values, per page: element class => gradient. The CSS printed on the page is built
 * from them here, scoped to that page. Clients cannot send CSS: no tool accepts it.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stored section gradients.
 */
final class BuildWire_CSS {

	const META = '_buildwire_layout';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/**
	 * Scope class for a post.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function scope_class( $post_id ) {
		return 'buildwire-page-' . (int) $post_id;
	}

	/**
	 * Is a value a gradient in the exact form BuildWire_Composer::gradient() builds.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_gradient( $value ) {
		$color = '(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\))';
		return (bool) preg_match( '/^(linear-gradient\(\d{1,3}deg|radial-gradient\(circle)(, ' . $color . '){2,5}\)$/i', (string) $value );
	}

	/**
	 * Read element class => gradient pairs from an emitter's layout rules.
	 *
	 * @param string $rules Rules such as .class{background-image:linear-gradient(...)}.
	 * @return array
	 */
	public static function parse( $rules ) {
		$pairs = array();
		if ( preg_match_all( '/\.([A-Za-z0-9_-]+)\{background-image:([^{}]+)\}/', (string) $rules, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $rule ) {
				if ( self::is_gradient( $rule[2] ) ) {
					$pairs[ $rule[1] ] = $rule[2];
				}
			}
		}
		return $pairs;
	}

	/**
	 * Add gradients to a page.
	 *
	 * @param int    $post_id Post id.
	 * @param string $rules   Emitter layout rules.
	 */
	public static function add( $post_id, $rules ) {
		$pairs = self::parse( $rules );
		if ( ! $pairs ) {
			return;
		}
		$existing = get_post_meta( $post_id, self::META, true );
		update_post_meta( $post_id, self::META, array_merge( is_array( $existing ) ? $existing : array(), $pairs ) );
	}

	/**
	 * CSS for a page, built from its stored gradients.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function css( $post_id ) {
		$pairs = get_post_meta( $post_id, self::META, true );
		$css   = '';
		foreach ( is_array( $pairs ) ? $pairs : array() as $class => $gradient ) {
			if ( preg_match( '/^[A-Za-z0-9_-]+$/', (string) $class ) && self::is_gradient( $gradient ) ) {
				$css .= 'body.' . self::scope_class( $post_id ) . ' .' . $class . '{background-image:' . $gradient . '}';
			}
		}
		return $css;
	}

	/**
	 * Add the scope class to pages that have gradients.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$id = get_queried_object_id();
		if ( $id && is_singular() && get_post_meta( $id, self::META, true ) ) {
			$classes[] = self::scope_class( $id );
		}
		return $classes;
	}

	/**
	 * Print the page's gradients.
	 */
	public static function enqueue() {
		if ( ! is_singular() ) {
			return;
		}
		$id  = get_queried_object_id();
		$css = $id ? self::css( $id ) : '';
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'buildwire-page', false, array(), BUILDWIRE_VERSION );
		wp_enqueue_style( 'buildwire-page' );
		wp_add_inline_style( 'buildwire-page', $css );
	}
}
