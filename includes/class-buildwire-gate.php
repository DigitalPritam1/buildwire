<?php
/**
 * The gate: one set of checks in front of every BuildWire ability, in direct and compact mode.
 *
 * Each ability has a toolset and a risk class. The risk class sets the lowest key profile that
 * may run it. Site-wide switches on the Safety screen (read-only mode, admin tools) and the
 * on/off switches on the Tools screen are enforced here, before the ability's own checks.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central permission gate and safety settings.
 */
final class BuildWire_Gate {

	const SAFETY_OPTION = 'buildwire_safety';
	const TOOLS_OPTION  = 'buildwire_tools_off';

	/**
	 * Ability metadata: name => array( toolset, risk ).
	 *
	 * @var array
	 */
	private static $meta = array();

	/**
	 * Denials already logged in this request, so a permission callback that runs twice logs once.
	 *
	 * @var array
	 */
	private static $logged = array();

	/**
	 * Risk classes and the lowest key profile each needs.
	 *
	 * @return array
	 */
	public static function risks() {
		return array(
			'read'        => array(
				'label'   => __( 'Read', 'buildwire' ),
				'profile' => 'read',
			),
			'write'       => array(
				'label'   => __( 'Write', 'buildwire' ),
				'profile' => 'draft',
			),
			'publish'     => array(
				'label'   => __( 'Publish', 'buildwire' ),
				'profile' => 'publisher',
			),
			'destructive' => array(
				'label'   => __( 'Destructive', 'buildwire' ),
				'profile' => 'publisher',
			),
			'admin'       => array(
				'label'   => __( 'Site admin', 'buildwire' ),
				'profile' => 'admin',
			),
		);
	}

	/**
	 * Safety settings with defaults.
	 *
	 * @return array
	 */
	public static function safety() {
		$saved = get_option( self::SAFETY_OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'read_only'   => 0,
				'admin_tools' => 0,
			)
		);
	}

	/**
	 * Sanitize safety settings.
	 *
	 * @param mixed $input Raw.
	 * @return array
	 */
	public static function sanitize_safety( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'read_only'   => empty( $input['read_only'] ) ? 0 : 1,
			'admin_tools' => empty( $input['admin_tools'] ) ? 0 : 1,
		);
	}

	/**
	 * Toolsets that administer the site. Their write and destructive tools also need a Site admin
	 * key and the admin tools switch.
	 *
	 * @return string[]
	 */
	public static function admin_toolsets() {
		return array( 'users', 'settings', 'plugins', 'themes', 'updates', 'cron', 'cache', 'health', 'database', 'files' );
	}

	/**
	 * Remember an ability's toolset and risk.
	 *
	 * @param string $name    Ability name.
	 * @param string $toolset Toolset slug.
	 * @param string $risk    Risk class.
	 */
	public static function describe( $name, $toolset, $risk ) {
		$risks               = self::risks();
		self::$meta[ $name ] = array(
			'toolset' => sanitize_key( $toolset ),
			'risk'    => isset( $risks[ $risk ] ) ? $risk : 'write',
		);
	}

	/**
	 * Metadata for one ability.
	 *
	 * @param string $name Ability name.
	 * @return array{toolset:string,risk:string}
	 */
	public static function meta( $name ) {
		return isset( self::$meta[ $name ] ) ? self::$meta[ $name ] : array(
			'toolset' => 'site',
			'risk'    => 'write',
		);
	}

	/**
	 * All described abilities.
	 *
	 * @return array
	 */
	public static function all_meta() {
		return self::$meta;
	}

	/**
	 * Ability names switched off on the Tools screen.
	 *
	 * @return string[]
	 */
	public static function tools_off() {
		$off = get_option( self::TOOLS_OPTION, array() );
		return is_array( $off ) ? array_values( array_filter( array_map( 'strval', $off ) ) ) : array();
	}

	/**
	 * Is an ability switched on. Admin tools also need the Safety switch.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	public static function enabled( $name ) {
		if ( in_array( $name, self::tools_off(), true ) ) {
			return false;
		}
		$meta = self::meta( $name );
		return 'admin' !== $meta['risk'] || ! empty( self::safety()['admin_tools'] );
	}

	/**
	 * Run the gate for one ability call.
	 *
	 * @param string $name Ability name.
	 * @param array  $args Input.
	 * @return true|WP_Error
	 */
	public static function check( $name, array $args ) {
		$transport = BuildWire_Auth::transport_permission();
		if ( is_wp_error( $transport ) ) {
			return $transport;
		}
		$meta   = self::meta( $name );
		$safety = self::safety();
		if ( in_array( $name, self::tools_off(), true ) ) {
			return self::deny( $name, 'buildwire_tool_off', __( 'The site owner switched this tool off under BuildWire, Tools.', 'buildwire' ) );
		}
		$admin_set = in_array( $meta['toolset'], self::admin_toolsets(), true );
		if ( $admin_set && 'admin' !== $meta['risk'] && 'read' !== $meta['risk'] ) {
			if ( empty( $safety['admin_tools'] ) ) {
				return self::deny( $name, 'buildwire_admin_off', __( 'Admin tools are off on this site. Ask the site owner to turn them on under BuildWire, Safety.', 'buildwire' ) );
			}
			if ( ! BuildWire_Auth::profile_allows( 'admin' ) ) {
				return self::deny( $name, 'buildwire_profile', __( 'This tool needs a Site admin key.', 'buildwire' ) );
			}
		}
		if ( 'admin' === $meta['risk'] && empty( $safety['admin_tools'] ) ) {
			return self::deny( $name, 'buildwire_admin_off', __( 'Admin tools are off on this site. Ask the site owner to turn them on under BuildWire, Safety.', 'buildwire' ) );
		}
		if ( 'read' !== $meta['risk'] && ! empty( $safety['read_only'] ) ) {
			return self::deny( $name, 'buildwire_read_only', __( 'This site is in read-only mode for AI clients. Ask the site owner to turn it off under BuildWire, Safety.', 'buildwire' ) );
		}
		$risks = self::risks();
		if ( ! BuildWire_Auth::profile_allows( $risks[ $meta['risk'] ]['profile'] ) ) {
			$profiles = BuildWire_Auth::profiles();
			$need     = $profiles[ $risks[ $meta['risk'] ]['profile'] ]['label'];
			/* translators: %s: key permission level. */
			return self::deny( $name, 'buildwire_profile', sprintf( __( 'This key cannot run this tool. It needs the "%s" permission level.', 'buildwire' ), $need ) );
		}
		if ( 'admin' === $meta['risk'] && ! current_user_can( 'manage_options' ) ) {
			return self::deny( $name, 'buildwire_forbidden', __( 'Admin tools need a WordPress administrator.', 'buildwire' ) );
		}
		if ( 'destructive' === $meta['risk'] && true !== ( isset( $args['confirm'] ) ? $args['confirm'] : false ) ) {
			return self::deny( $name, 'buildwire_confirm', __( 'This tool cannot be undone. Show the user what will change, and call it again with confirm: true only after they agree.', 'buildwire' ) );
		}
		return true;
	}

	/**
	 * Build a denial and log it once per request.
	 *
	 * @param string $name    Ability name.
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function deny( $name, $code, $message ) {
		if ( ! isset( self::$logged[ $name . $code ] ) ) {
			self::$logged[ $name . $code ] = true;
			BuildWire_Log::add( $name, 'execute', false, $code, 0, 0 );
		}
		return new WP_Error( $code, $message, array( 'status' => 403 ) );
	}
}
