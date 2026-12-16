<?php
/**
 * Self-hosted fonts. A font is downloaded once from Google Fonts into the uploads
 * folder, then served from this site, so visitors never connect to Google. Fonts are
 * registered with Elementor's font list and with theme.json so both editors offer them.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font registry.
 */
final class BuildWire_Fonts {

	const OPTION = 'buildwire_fonts';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue' ), 5 );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue' ) );
		add_filter( 'elementor/fonts/additional_fonts', array( __CLASS__, 'elementor_fonts' ) );
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'theme_json' ) );
	}

	/**
	 * Stored fonts.
	 *
	 * @return array family => array( css, files, weights, added ).
	 */
	public static function all() {
		$fonts = get_option( self::OPTION, array() );
		return is_array( $fonts ) ? $fonts : array();
	}

	/**
	 * Family names.
	 *
	 * @return string[]
	 */
	public static function families() {
		return array_keys( self::all() );
	}

	/**
	 * Build @font-face rules for one family from its stored, checked values.
	 *
	 * @param string $family Family name.
	 * @param array  $font   Stored font record.
	 * @return string
	 */
	private static function face_css( $family, array $font ) {
		if ( empty( $font['faces'] ) || ! is_array( $font['faces'] ) || ! preg_match( '/^[A-Za-z0-9 ]+$/', $family ) ) {
			return '';
		}
		$slug = sanitize_title( $family );
		$base = trailingslashit( wp_upload_dir()['baseurl'] ) . 'buildwire-fonts/' . $slug . '/';
		$css  = '';
		foreach ( $font['faces'] as $face ) {
			$file   = isset( $face['file'] ) ? sanitize_file_name( (string) $face['file'] ) : '';
			$format = isset( $face['format'] ) && 'truetype' === $face['format'] ? 'truetype' : 'woff2';
			$style  = isset( $face['style'] ) && 'italic' === $face['style'] ? 'italic' : 'normal';
			$weight = isset( $face['weight'] ) ? max( 100, min( 900, (int) $face['weight'] ) ) : 400;
			$range  = isset( $face['range'] ) && preg_match( '/^[U+0-9A-Fa-f?,\s\-]*$/', (string) $face['range'] ) ? (string) $face['range'] : '';
			if ( '' === $file ) {
				continue;
			}
			$css .= '@font-face{font-family:"' . $family . '";font-style:' . $style . ';font-weight:' . $weight . ';font-display:swap;src:url("' . esc_url( $base . $file ) . '") format("' . $format . '")' . ( '' !== $range ? ';unicode-range:' . $range : '' ) . '}';
		}
		return $css;
	}

	/**
	 * Print @font-face rules.
	 */
	public static function enqueue() {
		$css = '';
		foreach ( self::all() as $family => $font ) {
			$css .= self::face_css( (string) $family, $font );
		}
		if ( '' === $css ) {
			return;
		}
		if ( ! wp_style_is( 'buildwire-fonts', 'registered' ) ) {
			wp_register_style( 'buildwire-fonts', false, array(), BUILDWIRE_VERSION );
		}
		if ( ! wp_style_is( 'buildwire-fonts', 'enqueued' ) ) {
			wp_enqueue_style( 'buildwire-fonts' );
			wp_add_inline_style( 'buildwire-fonts', $css );
		}
	}

	/**
	 * Add fonts to Elementor's list as system fonts, so Elementor does not load them from Google.
	 *
	 * @param array $fonts Fonts.
	 * @return array
	 */
	public static function elementor_fonts( $fonts ) {
		foreach ( self::families() as $family ) {
			$fonts[ $family ] = 'system';
		}
		return $fonts;
	}

	/**
	 * Offer fonts in the block editor typography panel.
	 *
	 * @param WP_Theme_JSON_Data $data Theme data.
	 * @return WP_Theme_JSON_Data
	 */
	public static function theme_json( $data ) {
		$families = self::families();
		if ( ! $families || ! is_object( $data ) || ! method_exists( $data, 'update_with' ) ) {
			return $data;
		}
		// update_with() replaces lists, so start from the theme's own families and add ours,
		// or the theme loses its fonts (and every page falls back to the browser default).
		$raw   = method_exists( $data, 'get_data' ) ? $data->get_data() : array();
		$items = isset( $raw['settings']['typography']['fontFamilies'] ) && is_array( $raw['settings']['typography']['fontFamilies'] ) ? $raw['settings']['typography']['fontFamilies'] : array();
		// Theme data keeps presets per origin ("theme" => list); theme.json files use a plain list.
		$items = isset( $items['theme'] ) && is_array( $items['theme'] ) ? $items['theme'] : $items;
		$items = array_values(
			array_filter(
				$items,
				static function ( $item ) {
					return is_array( $item ) && isset( $item['slug'] );
				}
			)
		);
		$slugs = wp_list_pluck( $items, 'slug' );
		foreach ( $families as $family ) {
			$slug = 'buildwire-' . sanitize_title( $family );
			if ( in_array( $slug, $slugs, true ) ) {
				continue;
			}
			$items[] = array(
				'name'       => $family,
				'slug'       => $slug,
				'fontFamily' => '"' . $family . '", sans-serif',
			);
		}
		return $data->update_with(
			array(
				'version'  => 3,
				'settings' => array( 'typography' => array( 'fontFamilies' => $items ) ),
			)
		);
	}

	/**
	 * Download a Google font and register it.
	 *
	 * @param string $family  Family name, e.g. "Funnel Sans".
	 * @param int[]  $weights Weights.
	 * @param bool   $italic  Include italics.
	 * @return array|WP_Error
	 */
	public static function add( $family, array $weights, $italic = false ) {
		$family = trim( preg_replace( '/[^A-Za-z0-9 ]/', '', (string) $family ) );
		if ( '' === $family ) {
			return BuildWire_Util::error( 'bad_font', __( 'Give a Google Fonts family name such as "Inter" or "Funnel Sans".', 'buildwire' ) );
		}
		$weights = array_values( array_unique( array_filter( array_map( 'absint', $weights ), static function ( $w ) {
			return $w >= 100 && $w <= 900 && 0 === $w % 100;
		} ) ) );
		sort( $weights );
		if ( ! $weights ) {
			$weights = array( 400, 700 );
		}
		$axis = array();
		foreach ( $italic ? array( 0, 1 ) : array( 0 ) as $ital ) {
			foreach ( $weights as $w ) {
				$axis[] = ( $italic ? $ital . ',' : '' ) . $w;
			}
		}
		$url      = 'https://fonts.googleapis.com/css2?family=' . rawurlencode( $family ) . ':' . ( $italic ? 'ital,wght@' : 'wght@' ) . implode( ';', $axis ) . '&display=swap';
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'BuildWire/' . BUILDWIRE_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return BuildWire_Util::error( 'font_not_found', sprintf( /* translators: %s: font family. */ __( 'Google Fonts has no family called "%s" with those weights. Check the exact name on fonts.google.com.', 'buildwire' ), $family ) );
		}
		// Google's stylesheet is only read for its values; the CSS printed on the site is built
		// from those checked values and the local file addresses.
		$faces = array();
		if ( preg_match_all( '#@font-face\s*\{([^}]*)\}#', (string) wp_remote_retrieve_body( $response ), $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				if ( ! preg_match( '#url\((https://fonts\.gstatic\.com/[A-Za-z0-9/_.\-]+\.(woff2|ttf))\)#', $block, $src ) ) {
					continue;
				}
				$style = preg_match( '#font-style:\s*italic#', $block ) ? 'italic' : 'normal';
				$wght  = preg_match( '#font-weight:\s*(\d{3})#', $block, $w ) ? (int) $w[1] : 400;
				$range = preg_match( '#unicode-range:\s*([U+0-9A-Fa-f?,\s\-]+);#', $block, $r ) ? trim( $r[1] ) : '';
				$faces[] = array(
					'remote' => $src[1],
					'format' => 'ttf' === $src[2] ? 'truetype' : 'woff2',
					'ext'    => $src[2],
					'style'  => $style,
					'weight' => $wght,
					'range'  => $range,
				);
			}
		}
		if ( ! $faces ) {
			return BuildWire_Util::error( 'font_files_missing', __( 'Google Fonts returned no font files.', 'buildwire' ) );
		}
		$uploads = wp_upload_dir();
		$slug    = sanitize_title( $family );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'buildwire-fonts/' . $slug;
		$base    = trailingslashit( $uploads['baseurl'] ) . 'buildwire-fonts/' . $slug;
		if ( ! wp_mkdir_p( $dir ) ) {
			return BuildWire_Util::error( 'font_dir', __( 'Could not create the uploads/buildwire-fonts folder.', 'buildwire' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return BuildWire_Util::error( 'font_dir', __( 'WordPress could not write to the uploads folder.', 'buildwire' ) );
		}
		$files = array();
		$saved = array();
		foreach ( $faces as $i => $face ) {
			$tmp = download_url( $face['remote'], 30 );
			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}
			$name = $slug . '-' . ( $i + 1 ) . '-' . substr( md5( $face['remote'] ), 0, 8 ) . '.' . $face['ext'];
			if ( ! $wp_filesystem->move( $tmp, $dir . '/' . $name, true ) ) {
				wp_delete_file( $tmp );
				return BuildWire_Util::error( 'font_copy', __( 'Could not save a font file.', 'buildwire' ) );
			}
			$files[] = $base . '/' . $name;
			$saved[] = array(
				'file'   => $name,
				'format' => $face['format'],
				'style'  => $face['style'],
				'weight' => $face['weight'],
				'range'  => $face['range'],
			);
		}
		$fonts          = self::all();
		$fonts[ $family ] = array(
			'slug'    => $slug,
			'faces'   => $saved,
			'files'   => $files,
			'weights' => $weights,
			'italic'  => (bool) $italic,
			'added'   => time(),
		);
		update_option( self::OPTION, $fonts, true );
		return array(
			'family'  => $family,
			'weights' => $weights,
			'italic'  => (bool) $italic,
			'files'   => count( $files ),
			'served'  => 'from this site (' . $base . '/), no requests to Google from visitors',
			'use'     => sprintf( 'Elementor: typography_typography "custom" and typography_font_family "%1$s". Blocks: style.typography.fontFamily "var:preset|font-family|buildwire-%2$s". CSS: font-family:"%1$s".', $family, $slug ),
		);
	}

	/**
	 * Remove a font and its files.
	 *
	 * @param string $family Family.
	 * @return bool
	 */
	public static function remove( $family ) {
		$fonts = self::all();
		if ( ! isset( $fonts[ $family ] ) ) {
			return false;
		}
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'buildwire-fonts/' . sanitize_title( $family );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( is_dir( $dir ) && WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->delete( $dir, true );
		}
		unset( $fonts[ $family ] );
		update_option( self::OPTION, $fonts, true );
		return true;
	}
}
