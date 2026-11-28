<?php
/**
 * Openly licensed images from Openverse (a WordPress.org project), with the licence,
 * creator and source kept on the attachment.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Openverse search and credit records.
 */
final class BuildWire_Stock {

	const API = 'https://api.openverse.org/v1/images/';

	/**
	 * Search images.
	 *
	 * @param array $input query, commercial, per_page, orientation.
	 * @return array|WP_Error
	 */
	public static function search( array $input ) {
		$query = isset( $input['query'] ) ? sanitize_text_field( $input['query'] ) : '';
		if ( '' === $query ) {
			return BuildWire_Util::error( 'no_query', __( 'Give a search query.', 'buildwire' ) );
		}
		$args = array(
			'q'         => $query,
			'page_size' => isset( $input['per_page'] ) ? max( 1, min( 20, (int) $input['per_page'] ) ) : 10,
			'mature'    => 'false',
		);
		if ( ! isset( $input['commercial'] ) || $input['commercial'] ) {
			$args['license_type'] = 'commercial,modification';
		}
		if ( ! empty( $input['orientation'] ) && in_array( $input['orientation'], array( 'wide', 'tall', 'square' ), true ) ) {
			$args['aspect_ratio'] = $input['orientation'];
		}
		$response = wp_safe_remote_get(
			add_query_arg( $args, self::API ),
			array(
				'timeout'    => 20,
				'user-agent' => 'BuildWire/' . BUILDWIRE_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['results'] ) ) {
			return array(
				'results' => array(),
				'note'    => 'No openly licensed images found. Try a broader query.',
			);
		}
		$out = array();
		foreach ( $data['results'] as $item ) {
			$out[] = array(
				'openverse_id'    => isset( $item['id'] ) ? $item['id'] : '',
				'title'           => isset( $item['title'] ) ? $item['title'] : '',
				'creator'         => isset( $item['creator'] ) ? $item['creator'] : '',
				'license'         => strtoupper( isset( $item['license'] ) ? $item['license'] : '' ) . ( isset( $item['license_version'] ) ? ' ' . $item['license_version'] : '' ),
				'license_url'     => isset( $item['license_url'] ) ? $item['license_url'] : '',
				'url'             => isset( $item['url'] ) ? $item['url'] : '',
				'thumbnail'       => isset( $item['thumbnail'] ) ? $item['thumbnail'] : '',
				'source_page'     => isset( $item['foreign_landing_url'] ) ? $item['foreign_landing_url'] : '',
				'width'           => isset( $item['width'] ) ? (int) $item['width'] : 0,
				'height'          => isset( $item['height'] ) ? (int) $item['height'] : 0,
				'attribution'     => isset( $item['attribution'] ) ? wp_strip_all_tags( $item['attribution'] ) : '',
			);
		}
		return array(
			'results' => $out,
			'next'    => 'Import one with buildwire/upload-media and its openverse_id. The licence, creator and source are saved on the image. CC BY licences require showing the attribution near the image or on a credits page.',
		);
	}

	/**
	 * Look up one Openverse image by id, for import.
	 *
	 * @param string $id Openverse image id.
	 * @return array|WP_Error url and credit.
	 */
	public static function get( $id ) {
		$id = strtolower( trim( (string) $id ) );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id ) ) {
			return BuildWire_Util::error( 'bad_openverse_id', __( 'Give an openverse_id from buildwire/search-images.', 'buildwire' ) );
		}
		$response = wp_safe_remote_get(
			self::API . $id . '/',
			array(
				'timeout'    => 20,
				'user-agent' => 'BuildWire/' . BUILDWIRE_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$item = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $item ) || empty( $item['url'] ) ) {
			return BuildWire_Util::error( 'openverse_not_found', __( 'Openverse has no image with that id.', 'buildwire' ) );
		}
		return array(
			'url'    => (string) $item['url'],
			'title'  => isset( $item['title'] ) ? (string) $item['title'] : '',
			'credit' => array(
				'creator'     => isset( $item['creator'] ) ? $item['creator'] : '',
				'license'     => strtoupper( isset( $item['license'] ) ? $item['license'] : '' ) . ( isset( $item['license_version'] ) ? ' ' . $item['license_version'] : '' ),
				'license_url' => isset( $item['license_url'] ) ? $item['license_url'] : '',
				'source_page' => isset( $item['foreign_landing_url'] ) ? $item['foreign_landing_url'] : '',
			),
		);
	}

	/**
	 * Store credit on an attachment.
	 *
	 * @param int   $attachment_id Attachment id.
	 * @param array $credit        creator, license, license_url, source_page.
	 */
	public static function save_credit( $attachment_id, array $credit ) {
		$clean = array(
			'creator'     => isset( $credit['creator'] ) ? sanitize_text_field( $credit['creator'] ) : '',
			'license'     => isset( $credit['license'] ) ? sanitize_text_field( $credit['license'] ) : '',
			'license_url' => isset( $credit['license_url'] ) ? esc_url_raw( $credit['license_url'] ) : '',
			'source_page' => isset( $credit['source_page'] ) ? esc_url_raw( $credit['source_page'] ) : '',
		);
		if ( ! array_filter( $clean ) ) {
			return;
		}
		update_post_meta( $attachment_id, '_buildwire_credit', $clean );
		$caption = trim( ( $clean['creator'] ? 'Photo: ' . $clean['creator'] : '' ) . ( $clean['license'] ? ', ' . $clean['license'] : '' ), ', ' );
		if ( '' !== $caption && '' === get_post_field( 'post_excerpt', $attachment_id ) ) {
			wp_update_post(
				array(
					'ID'           => $attachment_id,
					'post_excerpt' => $caption,
				)
			);
		}
	}
}
