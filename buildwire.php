<?php
/**
 * Plugin Name:       BuildWire – AI Page Builder MCP Server for Elementor & Block Editor
 * Description:       Free MCP server: Claude, ChatGPT and other AI apps build Elementor and block editor pages and manage your WordPress site. Drafts first, undo, scoped keys.
 * Version:           1.3.1
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Pritam Sonone
 * Author URI:        https://profiles.wordpress.org/digitalpritam/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       buildwire
 * Domain Path:       /languages
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BUILDWIRE_VERSION', '1.3.1' );
define( 'BUILDWIRE_DB_VERSION', '3' );
define( 'BUILDWIRE_FILE', __FILE__ );
define( 'BUILDWIRE_DIR', plugin_dir_path( __FILE__ ) );
define( 'BUILDWIRE_URL', plugin_dir_url( __FILE__ ) );

require_once BUILDWIRE_DIR . 'includes/class-buildwire-util.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-history.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-gate.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-log.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-auth.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-tokens.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-composer.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-checks.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-fonts.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-css.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-style.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-preview.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-inspect.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-stock.php';
require_once BUILDWIRE_DIR . 'includes/emitters/class-buildwire-emitter-elementor.php';
require_once BUILDWIRE_DIR . 'includes/emitters/class-buildwire-emitter-atomic.php';
require_once BUILDWIRE_DIR . 'includes/emitters/class-buildwire-emitter-blocks.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-elementor.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-blocks.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-site.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-writer.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-abilities.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-toolsets.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-reg.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-block-make.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-blocks.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-elementor.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-design.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-design-fix.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-pages.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-content.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-structure.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-admin.php';
require_once BUILDWIRE_DIR . 'includes/abilities/class-buildwire-ab-ops.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-server.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-oauth.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-clients.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-admin.php';
require_once BUILDWIRE_DIR . 'includes/class-buildwire-nudges.php';

register_activation_hook( __FILE__, 'buildwire_activate' );
register_deactivation_hook( __FILE__, array( 'BuildWire_History', 'deactivate' ) );

add_action( 'plugins_loaded', 'buildwire_boot' );

/**
 * Activation: create the history table, queue the setup welcome, and on a first, single
 * activation from wp-admin open the setup screen once. The MCP Adapter is not a hard plugin
 * dependency: BuildWire loads safely without it, and its setup screen installs the adapter
 * from WordPress.org in one click.
 *
 * @param bool $network_wide Whether the plugin is being network activated.
 */
function buildwire_activate( $network_wide = false ) {
	BuildWire_History::install();
	update_option( 'buildwire_onboarding', 1, false );
	if ( ! $network_wide && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! BuildWire_Auth::keys() ) {
		update_option( 'buildwire_activation_redirect', 1, false );
	}
}

/**
 * Wire up every component once all plugins are loaded.
 */
function buildwire_boot() {
	BuildWire_History::init();
	BuildWire_Log::init();
	BuildWire_Auth::init();
	BuildWire_Fonts::init();
	BuildWire_CSS::init();
	BuildWire_Preview::init();
	BuildWire_Abilities::init();
	BuildWire_Toolsets::init();
	BuildWire_Ab_Blocks::init();
	BuildWire_Ab_Elementor::init();
	BuildWire_Ab_Design::init();
	BuildWire_Ab_Pages::init();
	BuildWire_Ab_Content::init();
	BuildWire_Ab_Structure::init();
	BuildWire_Ab_Admin::init();
	BuildWire_Ab_Ops::init();
	BuildWire_Server::init();
	BuildWire_OAuth::init();
	if ( is_admin() ) {
		BuildWire_Admin::init();
		BuildWire_Nudges::init();
	}
}
