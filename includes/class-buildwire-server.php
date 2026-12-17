<?php
/**
 * Registers the BuildWire MCP server on the official MCP Adapter.
 *
 * The adapter owns the transport, sessions and protocol versions. BuildWire adds one
 * server at /wp-json/buildwire/mcp that lists every buildwire/* ability as a direct
 * MCP tool with its full schema.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP server registration.
 */
final class BuildWire_Server {

	const SERVER_ID = 'buildwire';
	const NS        = 'buildwire';
	const ROUTE     = 'mcp';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'mcp_adapter_init', array( __CLASS__, 'register' ) );
		add_filter( 'mcp_adapter_tools_list', array( __CLASS__, 'filter_tools' ), 10, 2 );
	}

	/**
	 * Show a key only the tools it can run.
	 *
	 * @param array  $tools  Tool records.
	 * @param object $server McpServer instance.
	 * @return array
	 */
	public static function filter_tools( $tools, $server ) {
		if ( ! is_array( $tools ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || self::SERVER_ID !== $server->get_server_id() ) {
			return $tools;
		}
		$risks = BuildWire_Gate::risks();
		$allow = array();
		foreach ( self::tool_names() as $name ) {
			$meta = BuildWire_Gate::meta( $name );
			if ( BuildWire_Auth::profile_allows( $risks[ $meta['risk'] ]['profile'] ) ) {
				$allow[ str_replace( '/', '-', $name ) ] = true;
			}
		}
		return array_values(
			array_filter(
				$tools,
				static function ( $tool ) use ( $allow ) {
					return is_object( $tool ) && method_exists( $tool, 'getName' ) && isset( $allow[ $tool->getName() ] );
				}
			)
		);
	}

	/**
	 * Tool mode in force: compact (one tool per toolset) or direct (every ability).
	 *
	 * @return string
	 */
	public static function mode() {
		$settings = BuildWire_Admin::settings();
		return 'direct' === $settings['tool_mode'] ? 'direct' : 'compact';
	}

	/**
	 * Ability names the server lists as tools for a mode.
	 *
	 * @param string $mode compact or direct; empty for the current mode.
	 * @return string[]
	 */
	public static function tool_names( $mode = '' ) {
		$mode     = $mode ? $mode : self::mode();
		$toolsets = BuildWire_Toolsets::names();
		if ( 'compact' === $mode && $toolsets ) {
			return array_values( array_merge( array( 'buildwire/get-started' ), $toolsets ) );
		}
		$out = array();
		foreach ( BuildWire_Abilities::names() as $name ) {
			if ( ! in_array( $name, $toolsets, true ) && BuildWire_Gate::enabled( $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Rough size of the tool list a client receives, in tokens (JSON bytes / 4).
	 *
	 * @param string $mode compact or direct.
	 * @return int
	 */
	public static function tool_tokens( $mode = '' ) {
		$bytes = 0;
		foreach ( self::tool_names( $mode ) as $name ) {
			$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
			if ( $ability ) {
				$bytes += strlen(
					(string) wp_json_encode(
						array(
							'name'        => str_replace( '/', '-', $name ),
							'description' => $ability->get_description(),
							'inputSchema' => $ability->get_input_schema(),
						)
					)
				);
			}
		}
		return (int) round( $bytes / 4 );
	}

	/**
	 * Is the MCP Adapter available.
	 *
	 * @return bool
	 */
	public static function adapter_active() {
		return class_exists( '\WP\MCP\Core\McpAdapter' );
	}

	/**
	 * Adapter version, when known.
	 *
	 * @return string
	 */
	public static function adapter_version() {
		if ( defined( 'WP_MCP_VERSION' ) ) {
			return (string) constant( 'WP_MCP_VERSION' );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( 0 === strpos( $file, 'mcp-adapter/' ) ) {
				return (string) $data['Version'];
			}
		}
		return '';
	}

	/**
	 * Endpoint URL.
	 *
	 * @return string
	 */
	public static function endpoint() {
		return rest_url( self::NS . '/' . self::ROUTE );
	}

	/**
	 * Create the server.
	 *
	 * @param object $adapter McpAdapter instance.
	 */
	public static function register( $adapter ) {
		if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) ) {
			return;
		}
		if ( function_exists( 'wp_get_abilities' ) ) {
			wp_get_abilities();
		}
		$tools = self::tool_names();
		/**
		 * Filter the abilities listed as tools on the BuildWire MCP server.
		 *
		 * @param string[] $tools Ability names.
		 */
		$tools     = array_values( array_unique( (array) apply_filters( 'buildwire_mcp_tools', $tools ) ) );
		$transport = '\WP\MCP\Transport\HttpTransport';
		// Log refused and failed calls only while debugging, so bots probing the endpoint do not fill the error log.
		$errors    = ( defined( 'WP_DEBUG' ) && WP_DEBUG && class_exists( '\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' ) ) ? '\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' : null;
		/**
		 * Filter the server name AI apps see when they connect.
		 *
		 * @param string $name Server name.
		 */
		$name      = sanitize_text_field( (string) apply_filters( 'buildwire_server_name', 'BuildWire' ) );
		$result    = $adapter->create_server(
			self::SERVER_ID,
			self::NS,
			self::ROUTE,
			'' !== $name ? $name : 'BuildWire',
			'Build pages and manage the WordPress site ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '. Start with buildwire-get-started. ' . ( 'compact' === self::mode() ? 'Tools are grouped in toolsets: call a toolset with action discover, then info, then execute. ' : '' ) . 'Every page is created as a draft, every change returns a preview link and a change_id for undo.' . BuildWire_Nudges::ai_hint(),
			BUILDWIRE_VERSION,
			array( $transport ),
			$errors,
			null,
			$tools,
			array(),
			array(),
			array( 'BuildWire_Auth', 'transport_permission' )
		);
		if ( is_wp_error( $result ) ) {
			update_option( 'buildwire_server_error', $result->get_error_message(), false );
		} else {
			delete_option( 'buildwire_server_error' );
		}
	}
}
