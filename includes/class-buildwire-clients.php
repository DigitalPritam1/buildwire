<?php
/**
 * AI client catalogue: how to connect each client, with ready config for this site.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client catalogue and the connect grid.
 */
final class BuildWire_Clients {

	/**
	 * Is the site on a local address that cloud AI apps cannot reach.
	 *
	 * @return bool
	 */
	public static function is_local() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true ) || (bool) preg_match( '/\.(local|test|localhost|lan|internal)$/', $host ) || (bool) preg_match( '/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host );
	}

	/**
	 * Clients. kind: oauth (paste URL, sign in), command, json, toml.
	 *
	 * @param string $key Key text to put in snippets.
	 * @return array
	 */
	public static function all( $key = 'YOUR_BUILDWIRE_KEY' ) {
		$url    = BuildWire_Server::endpoint();
		$bearer = 'Bearer ' . $key;
		$remote = array(
			'command' => 'npx',
			'args'    => array( '-y', 'mcp-remote', $url, '--header', 'Authorization:${BUILDWIRE_AUTH}' ),
			'env'     => array( 'BUILDWIRE_AUTH' => $bearer ),
		);
		$json   = static function ( $data ) {
			return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		};
		$http   = array(
			'url'     => $url,
			'headers' => array( 'Authorization' => $bearer ),
		);
		$out    = array(
			'claude-ai'      => array( 'Claude.ai', 'oauth', 'Claude web, desktop and mobile', array( 'Open Claude, Settings, Connectors, Add custom connector.', 'Paste the address below as the URL. Leave the client id and secret empty.', 'Click Add, then Connect, sign in here and choose a permission.' ), $url, 'https://claude.ai/settings/connectors' ),
			'chatgpt'        => array( 'ChatGPT', 'oauth', 'ChatGPT with developer mode connectors', array( 'In ChatGPT open Settings, Apps and Connectors, Advanced, and turn on developer mode.', 'Create a connector and paste the address below as the MCP server URL, with OAuth.', 'Sign in here and choose a permission.' ), $url, 'https://chatgpt.com/' ),
			'claude-code'    => array( 'Claude Code', 'command', 'Terminal', array( 'Run this in your project folder.', 'Start a new session so it loads the tools.' ), 'claude mcp add --transport http buildwire ' . $url . ' --header "Authorization: ' . $bearer . '"', '' ),
			'claude-desktop' => array( 'Claude Desktop', 'json', 'claude_desktop_config.json (Settings, Developer, Edit config)', array( 'macOS: ~/Library/Application Support/Claude/claude_desktop_config.json', 'Windows: %APPDATA%\\Claude\\claude_desktop_config.json', 'Needs Node.js. Restart Claude after saving.' ), $json( array( 'mcpServers' => array( 'buildwire' => $remote ) ) ), '' ),
			'cursor'         => array( 'Grok Build', 'json', '~/.cursor/mcp.json', array( 'Open Grok Build (formerly Cursor) Settings, MCP, Add new global MCP server, or edit ~/.cursor/mcp.json.' ), $json( array( 'mcpServers' => array( 'buildwire' => $http ) ) ), '' ),
			'vscode'         => array( 'VS Code (Copilot)', 'json', '.vscode/mcp.json', array( 'Create .vscode/mcp.json in your workspace (or run "MCP: Add Server").', 'Open Copilot Chat in Agent mode.' ), $json( array( 'servers' => array( 'buildwire' => array_merge( array( 'type' => 'http' ), $http ) ) ) ), '' ),
			'windsurf'       => array( 'Windsurf', 'json', '~/.codeium/windsurf/mcp_config.json', array( 'Open Windsurf Settings, Cascade, MCP servers, View raw config.' ), $json( array( 'mcpServers' => array( 'buildwire' => array( 'serverUrl' => $url, 'headers' => array( 'Authorization' => $bearer ) ) ) ) ), '' ),
			'gemini-cli'     => array( 'Gemini CLI', 'json', '~/.gemini/settings.json', array( 'Add this to ~/.gemini/settings.json, then run gemini.' ), $json( array( 'mcpServers' => array( 'buildwire' => array( 'httpUrl' => $url, 'headers' => array( 'Authorization' => $bearer ) ) ) ) ), '' ),
			'codex'          => array( 'OpenAI Codex', 'toml', '~/.codex/config.toml', array( 'Add this to ~/.codex/config.toml. Needs Node.js.' ), "[mcp_servers.buildwire]\ncommand = \"npx\"\nargs = [\"-y\", \"mcp-remote\", \"" . $url . "\", \"--header\", \"Authorization:" . $bearer . "\"]", '' ),
			'cline'          => array( 'Cline', 'json', 'cline_mcp_settings.json', array( 'In Cline open MCP Servers, Configure, and paste this.' ), $json( array( 'mcpServers' => array( 'buildwire' => array_merge( array( 'type' => 'streamableHttp' ), $http ) ) ) ), '' ),
			'zed'            => array( 'Zed', 'json', '~/.config/zed/settings.json', array( 'Add this under context_servers in Zed\'s settings. Needs Node.js.' ), $json( array( 'context_servers' => array( 'buildwire' => array( 'command' => array( 'path' => 'npx', 'args' => $remote['args'], 'env' => $remote['env'] ) ) ) ) ), '' ),
			'lm-studio'      => array( 'LM Studio', 'json', 'mcp.json (Program, Install, Edit mcp.json)', array( 'Open the Program tab, Install, Edit mcp.json and paste this.' ), $json( array( 'mcpServers' => array( 'buildwire' => $http ) ) ), '' ),
			'goose'          => array( 'Goose', 'command', 'Terminal', array( 'Add BuildWire as a remote extension, then start goose.' ), 'goose configure  # Add Extension, Remote Extension (Streamable HTTP), URL: ' . $url . ', header Authorization: ' . $bearer, '' ),
			'continue'       => array( 'Continue', 'json', '.continue/mcpServers/buildwire.json', array( 'Create this file in your workspace, then use Continue in Agent mode.' ), $json( array( 'name' => 'buildwire', 'type' => 'streamable-http', 'url' => $url, 'requestOptions' => array( 'headers' => array( 'Authorization' => $bearer ) ) ) ), '' ),
			'le-chat'        => array( 'Mistral Le Chat', 'oauth', 'Le Chat connectors', array( 'In Le Chat open Connectors, Add connector, Custom MCP connector.', 'Paste the address below, then sign in here.' ), $url, '' ),
			'custom'         => array( 'Any other client', 'json', 'Streamable HTTP MCP', array( 'Any client that supports remote MCP over HTTP works: use this address with an Authorization header, or OAuth sign-in if it supports that.' ), $json( array( 'url' => $url, 'transport' => 'streamable-http', 'headers' => array( 'Authorization' => $bearer ) ) ), '' ),
		);
		/**
		 * Filter the AI clients shown on the connect screens.
		 *
		 * @param array $out Clients.
		 */
		return (array) apply_filters( 'buildwire_clients', $out );
	}

	/**
	 * Labels for each kind.
	 *
	 * @return array
	 */
	private static function kinds() {
		return array(
			'oauth'   => __( 'Paste a URL', 'buildwire' ),
			'command' => __( 'Run a command', 'buildwire' ),
			'json'    => __( 'Paste config', 'buildwire' ),
			'toml'    => __( 'Paste config', 'buildwire' ),
		);
	}

	/**
	 * Small lettered badge for an AI app card. BuildWire's own marks, not the apps' logos,
	 * so nothing trademarked or non-GPL ships with the plugin.
	 *
	 * @param string $id App id.
	 * @return string HTML.
	 */
	public static function mark( $id ) {
		$marks = array(
			'claude-ai'      => array( 'C', '#a8502a' ),
			'chatgpt'        => array( 'G', '#0b7a5f' ),
			'claude-code'    => array( 'CC', '#a8502a' ),
			'claude-desktop' => array( 'CD', '#a8502a' ),
			'cursor'         => array( 'GB', '#1f2328' ),
			'vscode'         => array( 'VS', '#0067b8' ),
			'windsurf'       => array( 'W', '#0b6f66' ),
			'gemini-cli'     => array( 'Ge', '#1a66d6' ),
			'codex'          => array( 'Cx', '#0b7a5f' ),
			'cline'          => array( 'Cl', '#6d4fc2' ),
			'zed'            => array( 'Z', '#084ccf' ),
			'lm-studio'      => array( 'LM', '#4f46e5' ),
			'goose'          => array( 'Go', '#1f2328' ),
			'continue'       => array( 'Co', '#b4400b' ),
			'le-chat'        => array( 'M', '#b4400b' ),
			'custom'         => array( '+', '#5b6275' ),
		);
		$m = isset( $marks[ $id ] ) ? $marks[ $id ] : array( strtoupper( substr( $id, 0, 1 ) ), '#5b6275' );
		return '<span class="bw-mark" style="background:' . esc_attr( $m[1] ) . '" aria-hidden="true">' . esc_html( $m[0] ) . '</span>';
	}

	/**
	 * Claude Desktop extension: one file to double-click, with this site's address filled in.
	 */
	private static function render_extension_box() {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_mcpb' ), 'buildwire_mcpb' );
		echo '<div class="bw-ext"><img src="' . esc_url( BUILDWIRE_URL . 'assets/mcpb/icon.png' ) . '" alt="" width="44" height="44" loading="lazy" /><div><strong>' . esc_html__( 'Easiest: install the BuildWire extension', 'buildwire' ) . '</strong><ol class="bw-howto"><li>' . esc_html__( 'Download the extension below. Your site address is already in it.', 'buildwire' ) . '</li><li>' . esc_html__( 'Double-click the file, or in Claude Desktop open Settings, Extensions, Install Extension.', 'buildwire' ) . '</li><li>' . esc_html__( 'Click Install and paste a BuildWire key from this screen when Claude asks.', 'buildwire' ) . '</li></ol><p><a class="bw-btn bw-btn--primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Download for Claude Desktop', 'buildwire' ) . '</a></p><p class="bw-hint">' . esc_html__( 'Works with sites on localhost too, because the extension runs on your computer. Or add BuildWire by hand with the config below.', 'buildwire' ) . '</p></div></div>';
	}

	/**
	 * The manifest of the Claude Desktop extension (MCPB format).
	 *
	 * @return array
	 */
	public static function mcpb_manifest() {
		return array(
			'manifest_version' => '0.3',
			'name'             => 'buildwire',
			'display_name'     => 'BuildWire',
			'version'          => BUILDWIRE_VERSION,
			'description'      => 'Run your WordPress site from Claude: pages, posts, media, menus and more, through the BuildWire plugin.',
			'long_description' => 'Connects Claude Desktop to the BuildWire plugin on your WordPress site. New pages start as drafts, page changes can be undone, and each key only gets the access you give it. Needs the free BuildWire plugin and a BuildWire key from BuildWire, Setup.',
			'author'           => array(
				'name' => 'Pritam Sonone',
				'url'  => 'https://profiles.wordpress.org/digitalpritam/',
			),
			'homepage'         => 'https://wordpress.org/plugins/buildwire/',
			'support'          => 'https://wordpress.org/support/plugin/buildwire/',
			'icon'             => 'icon.png',
			'license'          => 'GPL-2.0-or-later',
			'keywords'         => array( 'wordpress', 'elementor', 'blocks', 'website', 'cms' ),
			'server'           => array(
				'type'        => 'node',
				'entry_point' => 'server/index.js',
				'mcp_config'  => array(
					'command' => 'node',
					'args'    => array( '${__dirname}/server/index.js' ),
					'env'     => array(
						'BUILDWIRE_SITE' => '${user_config.site_url}',
						'BUILDWIRE_KEY'  => '${user_config.api_key}',
					),
				),
			),
			'tools_generated'  => true,
			'compatibility'    => array(
				'platforms' => array( 'darwin', 'win32', 'linux' ),
				'runtimes'  => array( 'node' => '>=18.0.0' ),
			),
			'user_config'      => array(
				'site_url' => array(
					'type'        => 'string',
					'title'       => 'Site address',
					'description' => 'Your WordPress site address, for example https://example.com',
					'required'    => true,
					'default'     => home_url( '/' ),
				),
				'api_key'  => array(
					'type'        => 'string',
					'title'       => 'BuildWire key',
					'description' => 'Create one in WordPress under BuildWire, Setup. It starts with bw_.',
					'sensitive'   => true,
					'required'    => true,
				),
			),
		);
	}

	/**
	 * Send the Claude Desktop extension (.mcpb, a zip) for this site.
	 */
	public static function download_mcpb() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_mcpb' );
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'This server cannot create zip files (the PHP zip extension is missing). Add BuildWire to Claude Desktop with the config on the Setup screen instead.', 'buildwire' ) );
		}
		$tmp = wp_tempnam( 'buildwire.mcpb' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'The extension file could not be created.', 'buildwire' ) );
		}
		$zip->addFromString( 'manifest.json', (string) wp_json_encode( self::mcpb_manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		$zip->addFile( BUILDWIRE_DIR . 'assets/mcpb/server/index.js', 'server/index.js' );
		$zip->addFile( BUILDWIRE_DIR . 'assets/mcpb/icon.png', 'icon.png' );
		$zip->close();
		$host = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="buildwire-' . $host . '.mcpb"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated download.
		wp_delete_file( $tmp );
		exit;
	}

	/**
	 * Render the grid and the per-client panels.
	 *
	 * @param string $key Key for the snippets.
	 */
	public static function render( $key = 'YOUR_BUILDWIRE_KEY' ) {
		$kinds = self::kinds();
		$local = self::is_local();
		echo '<div class="bw-clients"><input type="search" class="bw-clients__search" placeholder="' . esc_attr__( 'Find your AI app', 'buildwire' ) . '" aria-label="' . esc_attr__( 'Find your AI app', 'buildwire' ) . '" /><div class="bw-clients__grid" role="tablist">';
		$first = true;
		foreach ( self::all( $key ) as $id => $c ) {
			echo '<button type="button" role="tab" class="bw-client-card' . ( $first ? ' is-active' : '' ) . '" data-client="' . esc_attr( $id ) . '" data-also="' . esc_attr( 'cursor' === $id ? 'cursor' : '' ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '">' . wp_kses_post( self::mark( $id ) ) . '<strong>' . esc_html( $c[0] ) . '</strong><span class="bw-tag' . ( 'oauth' === $c[1] ? ' bw-tag--accent' : '' ) . '">' . esc_html( $kinds[ $c[1] ] ) . '</span></button>';
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ( self::all( $key ) as $id => $c ) {
			echo '<div class="bw-client-panel' . ( $first ? ' is-active' : '' ) . '" id="bw-cl-' . esc_attr( $id ) . '">';
			if ( 'claude-desktop' === $id ) {
				self::render_extension_box();
			}
			echo '<p class="bw-muted">' . esc_html( $c[2] ) . '</p><ol class="bw-howto">';
			foreach ( $c[3] as $step ) {
				echo '<li>' . esc_html( $step ) . '</li>';
			}
			echo '</ol>';
			if ( 'oauth' === $c[1] && ! BuildWire_OAuth::enabled() ) {
				echo '<p class="bw-warn">' . esc_html__( 'OAuth sign-in is off. Turn it on in Settings to connect this app.', 'buildwire' ) . '</p>';
			}
			if ( 'oauth' === $c[1] && $local ) {
				echo '<p class="bw-warn">' . esc_html__( 'This site is on a local address (such as localhost). Cloud apps cannot reach it. Use a tunnel (for example Cloudflare Tunnel or ngrok) and set the site address to the tunnel\'s https URL, or connect once the site is live.', 'buildwire' ) . '</p>';
			}
			if ( 'oauth' === $c[1] ) {
				BuildWire_Admin::render_oauth_access( 'connect' );
			}
			self::code( 'oauth' === $c[1] ? __( 'MCP address', 'buildwire' ) : ( 'command' === $c[1] ? __( 'Terminal', 'buildwire' ) : __( 'Config', 'buildwire' ) ), $c[4] );
			if ( '' !== $c[5] ) {
				/* translators: %s: app name. */
				echo '<p><a class="bw-btn bw-btn--ghost" href="' . esc_url( $c[5] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( sprintf( __( 'Open %s', 'buildwire' ), $c[0] ) ) . '</a></p>';
			}
			if ( 'oauth' !== $c[1] && 'YOUR_BUILDWIRE_KEY' === $key ) {
				echo '<p class="bw-hint">' . esc_html__( 'Replace YOUR_BUILDWIRE_KEY with a key from this screen.', 'buildwire' ) . '</p>';
			}
			echo '</div>';
			$first = false;
		}
		echo '</div>';
	}

	/**
	 * Copyable code block.
	 *
	 * @param string $label Label.
	 * @param string $code  Code.
	 */
	private static function code( $label, $code ) {
		echo '<div class="bw-code"><div class="bw-code__head"><span class="bw-mono">' . esc_html( $label ) . '</span><button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></div><pre><code>' . esc_html( $code ) . '</code></pre></div>';
	}

	/**
	 * Latest successful call, for the "it works" signal.
	 *
	 * @return array{connected:bool,client?:string,when?:string,ability?:string}
	 */
	public static function status( $since = 0 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live status poll.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT client, ability, created_at FROM %i WHERE ok = 1 AND created_at >= %s ORDER BY id DESC LIMIT 1', BuildWire_Log::table(), gmdate( 'Y-m-d H:i:s', (int) $since ) ), ARRAY_A );
		if ( ! $row ) {
			return array( 'connected' => false );
		}
		return array(
			'connected' => true,
			'client'    => '' !== $row['client'] ? $row['client'] : __( 'an AI client', 'buildwire' ),
			'when'      => get_date_from_gmt( $row['created_at'], get_option( 'time_format' ) ),
			'ago'       => human_time_diff( strtotime( $row['created_at'] . ' UTC' ) ),
			'ability'   => str_replace( 'buildwire/', '', $row['ability'] ),
		);
	}

	/**
	 * AJAX: connection status for the wizard and setup screens.
	 */
	public static function ajax_status() {
		check_ajax_referer( 'buildwire_status' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::status( isset( $_POST['since'] ) ? absint( $_POST['since'] ) : 0 ) );
	}
}
