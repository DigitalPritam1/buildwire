<?php
/**
 * Admin screens: connect an AI client, activity log with undo, settings.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * wp-admin UI.
 */
final class BuildWire_Admin {

	const SLUG    = 'buildwire';
	const OPTION  = 'buildwire_settings';
	const CAP     = 'manage_options';

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Wizard screen hook suffix.
	 *
	 * @var string
	 */
	private static $wizard_hook = '';

	/**
	 * Screen hook suffix of each tab's submenu page, keyed by tab.
	 *
	 * @var array
	 */
	private static $tab_hooks = array();

	/**
	 * Screen hook suffix of the More plugins page.
	 *
	 * @var string
	 */
	private static $more_hook = '';

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'allow_app_passwords' => 1,
				'allow_oauth'         => 1,
				'retention_days'      => 30,
				'default_builder'     => 'auto',
				'elementor_format'    => 'auto',
				'log_days'            => 30,
				'tool_mode'           => 'compact',
				'ai_addon_hint'       => 1,
			)
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_buildwire_create_key', array( __CLASS__, 'create_key' ) );
		add_action( 'admin_post_buildwire_allow_admin_signin', array( __CLASS__, 'allow_admin_signin' ) );
		add_action( 'admin_post_buildwire_revoke_key', array( __CLASS__, 'revoke_key' ) );
		add_action( 'admin_post_buildwire_change_key', array( __CLASS__, 'change_key' ) );
		add_action( 'admin_post_buildwire_undo', array( __CLASS__, 'undo' ) );
		add_action( 'admin_post_buildwire_redo', array( __CLASS__, 'redo' ) );
		add_action( 'admin_post_buildwire_hide_addon_note', array( __CLASS__, 'hide_addon_note' ) );
		add_action( 'admin_post_buildwire_remove_font', array( __CLASS__, 'remove_font' ) );
		add_action( 'admin_notices', array( __CLASS__, 'adapter_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'welcome_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'news_notice' ) );
		add_action( 'admin_post_buildwire_dismiss_news', array( __CLASS__, 'dismiss_news' ) );
		add_action( 'admin_post_buildwire_hide_more', array( __CLASS__, 'hide_more' ) );
		add_action( 'admin_post_buildwire_mcpb', array( 'BuildWire_Clients', 'download_mcpb' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_buildwire_dismiss_welcome', array( __CLASS__, 'dismiss_welcome' ) );
		add_action( 'admin_post_buildwire_setup_adapter', array( __CLASS__, 'setup_adapter' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_action( 'activated_plugin', array( __CLASS__, 'forget_site_check' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'forget_site_check' ) );
		add_action( 'admin_post_buildwire_activate_plugin', array( __CLASS__, 'activate_companion' ) );
		add_action( 'admin_post_buildwire_recheck', array( __CLASS__, 'recheck' ) );
		add_action( 'admin_post_buildwire_save_tools', array( __CLASS__, 'save_tools' ) );
		add_action( 'admin_post_buildwire_purge_log', array( __CLASS__, 'purge_log' ) );
		add_action( 'wp_ajax_buildwire_status', array( 'BuildWire_Clients', 'ajax_status' ) );
		add_action( 'wp_ajax_buildwire_seen_news', array( __CLASS__, 'ajax_seen_news' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'wizard_body_class' ) );
		add_filter( 'install_plugin_complete_actions', array( __CLASS__, 'install_actions' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( BUILDWIRE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		self::$hook = add_menu_page(
			__( 'BuildWire', 'buildwire' ),
			__( 'BuildWire', 'buildwire' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( BUILDWIRE_DIR . 'assets/menu-icon.svg' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WordPress menu icons take a base64 SVG data URI of a local asset.
			58
		);
		foreach ( self::core_tabs() as $tab => $item ) {
			self::$tab_hooks[ $tab ] = add_submenu_page( self::SLUG, $item[0] . ' ‹ ' . __( 'BuildWire', 'buildwire' ), $item[0], self::CAP, self::tab_page( $tab ), array( __CLASS__, 'render' ) );
		}
		self::$more_hook = add_submenu_page( self::SLUG, __( 'More plugins from the developer of BuildWire', 'buildwire' ), __( 'More plugins', 'buildwire' ), 'install_plugins', self::SLUG . '-more', array( __CLASS__, 'render_more_page' ) );
		self::$wizard_hook = add_submenu_page( self::SLUG, __( 'Set up BuildWire', 'buildwire' ), __( 'Set up', 'buildwire' ), self::CAP, self::SLUG . '-welcome', array( __CLASS__, 'render_wizard' ) );
		// The wizard is reached from the activation redirect and the Setup screen, not the menu.
		wp_add_inline_style( 'admin-menu', '#adminmenu a[href="admin.php?page=' . self::SLUG . '-welcome"]{display:none}' );
	}

	/**
	 * BuildWire's own screens: slug => [label, dashicon].
	 *
	 * @return array
	 */
	private static function core_tabs() {
		return array(
			'connect'  => array( __( 'Setup', 'buildwire' ), 'admin-links' ),
			'activity' => array( __( 'Activity', 'buildwire' ), 'backup' ),
			'logs'     => array( __( 'Logs', 'buildwire' ), 'chart-area' ),
			'tools'    => array( __( 'Tools', 'buildwire' ), 'admin-tools' ),
			'safety'   => array( __( 'Safety', 'buildwire' ), 'shield' ),
			'settings' => array( __( 'Settings', 'buildwire' ), 'admin-generic' ),
		);
	}

	/**
	 * Every tab in the header: BuildWire's own screens plus tabs that add-ons add with the
	 * buildwire_admin_tabs filter. Each item: label, icon, page, tag, tag_state, inplace, core.
	 *
	 * @return array
	 */
	public static function tabs() {
		$core = self::core_tabs();
		/**
		 * Filter the tabs in the BuildWire header. BuildWire's own tabs always stay; an add-on adds
		 * a tab for a submenu page it registers itself under the BuildWire menu (parent slug
		 * "buildwire"), and renders that page with BuildWire_Admin::render_header().
		 *
		 * @since 1.3.1
		 *
		 * @param array $tabs Slug => array( 0 => label, 1 => dashicon ) for BuildWire's tabs. Add
		 *                    tabs as slug => array( 'label' => string, 'icon' => dashicon name
		 *                    without the prefix, 'page' => your submenu page slug, 'tag' => optional
		 *                    short text after the label, 'tag_state' => ok|warn|off, 'inplace' =>
		 *                    true only if your page needs no scripts of its own, so BuildWire may
		 *                    switch to it without a page load ).
		 */
		$filtered = apply_filters( 'buildwire_admin_tabs', $core );
		$filtered = is_array( $filtered ) ? $filtered : $core;
		$out      = array();
		foreach ( $filtered as $slug => $item ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug || isset( $out[ $slug ] ) ) {
				continue;
			}
			if ( isset( $core[ $slug ] ) ) {
				$out[ $slug ] = self::tab_item( $slug, $core[ $slug ][0], $core[ $slug ][1], self::tab_page( $slug ), '', '', true, true );
				continue;
			}
			$item  = is_array( $item ) ? $item : array();
			$label = isset( $item['label'] ) ? (string) $item['label'] : ( isset( $item[0] ) ? (string) $item[0] : '' );
			$page  = isset( $item['page'] ) ? sanitize_key( (string) $item['page'] ) : '';
			if ( '' === trim( $label ) || '' === $page ) {
				continue;
			}
			$state        = isset( $item['tag_state'] ) && in_array( $item['tag_state'], array( 'ok', 'warn', 'off' ), true ) ? $item['tag_state'] : 'ok';
			$out[ $slug ] = self::tab_item(
				$slug,
				$label,
				isset( $item['icon'] ) ? sanitize_html_class( (string) $item['icon'] ) : ( isset( $item[1] ) ? sanitize_html_class( (string) $item[1] ) : 'admin-generic' ),
				$page,
				isset( $item['tag'] ) ? (string) $item['tag'] : '',
				$state,
				! empty( $item['inplace'] ),
				false
			);
		}
		foreach ( $core as $slug => $item ) {
			if ( ! isset( $out[ $slug ] ) ) {
				$out[ $slug ] = self::tab_item( $slug, $item[0], $item[1], self::tab_page( $slug ), '', '', true, true );
			}
		}
		return $out;
	}

	/**
	 * One normalised tab.
	 *
	 * @param string $slug      Tab slug.
	 * @param string $label     Label.
	 * @param string $icon      Dashicon name.
	 * @param string $page      Menu page slug.
	 * @param string $tag       Short text after the label.
	 * @param string $tag_state ok, warn or off.
	 * @param bool   $inplace   May switch without a page load.
	 * @param bool   $core      One of BuildWire's own screens.
	 * @return array
	 */
	private static function tab_item( $slug, $label, $icon, $page, $tag, $tag_state, $inplace, $core ) {
		return array(
			'slug'      => $slug,
			'label'     => $label,
			'icon'      => $icon,
			'page'      => $page,
			'tag'       => $tag,
			'tag_state' => $tag_state,
			'inplace'   => $inplace,
			'core'      => $core,
		);
	}

	/**
	 * Menu page slug of a tab. Setup keeps the top-level slug.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	private static function tab_page( $tab ) {
		return 'connect' === $tab ? self::SLUG : self::SLUG . '-' . $tab;
	}

	/**
	 * Tab of the current screen, from its menu page.
	 *
	 * @return string Empty when the screen is not a BuildWire tab.
	 */
	private static function screen_tab() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return '';
		}
		$tab = array_search( $screen->id, self::$tab_hooks, true );
		if ( false === $tab && self::$hook === $screen->id ) {
			$tab = 'connect';
		}
		return false === $tab ? '' : (string) $tab;
	}

	/**
	 * Full-screen class on the wizard screen.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function wizard_body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && self::$wizard_hook && self::$wizard_hook === $screen->id ? $classes . ' bw-wizard-body' : $classes;
	}

	/**
	 * Plugins screen link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( ! self::visible() ) {
			return $links;
		}
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Connect AI', 'buildwire' ) . '</a>' );
		return $links;
	}

	/**
	 * Is the current screen ours.
	 *
	 * @return bool
	 */
	private static function is_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( ( self::$hook && self::$hook === $screen->id ) || in_array( $screen->id, self::$tab_hooks, true ) );
	}

	/**
	 * Is the current screen the Plugins list.
	 *
	 * @return bool
	 */
	private static function is_plugins_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'plugins' === $screen->id;
	}

	/**
	 * Styles and script.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$addon_hooks = array();
		$pages       = array();
		foreach ( self::tabs() as $item ) {
			if ( ! $item['core'] ) {
				$addon_hooks[] = get_plugin_page_hookname( $item['page'], self::SLUG );
			}
			if ( $item['inplace'] ) {
				$pages[] = $item['page'];
			}
		}
		if ( $hook !== self::$hook && $hook !== self::$wizard_hook && $hook !== self::$more_hook && ! in_array( $hook, self::$tab_hooks, true ) && ! in_array( $hook, $addon_hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'buildwire-admin', BUILDWIRE_URL . 'assets/admin.css', array(), BUILDWIRE_VERSION . '.' . filemtime( BUILDWIRE_DIR . 'assets/admin.css' ) );
		BuildWire_Fonts::enqueue();
		if ( $hook !== self::$wizard_hook ) {
			// Screens switch in place, so the plugin details window must be ready on every one.
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
		wp_enqueue_script( 'buildwire-admin', BUILDWIRE_URL . 'assets/admin.js', array(), BUILDWIRE_VERSION . '.' . filemtime( BUILDWIRE_DIR . 'assets/admin.js' ), true );
		wp_localize_script(
			'buildwire-admin',
			'buildwireAdmin',
			array(
				'pages'   => $pages,
				'copied'  => __( 'Copied', 'buildwire' ),
				'copy'    => __( 'Copy', 'buildwire' ),
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'buildwire_status' ),
				'waiting' => __( 'Waiting for the first call from your AI app...', 'buildwire' ),
				/* translators: 1: client, 2: time, 3: tool. */
				'working' => __( 'It works: %1$s connected at %2$s and ran %3$s.', 'buildwire' ),
				'news'    => wp_create_nonce( 'buildwire_news' ),
				'tour'    => self::tour_steps(),
				'next'    => __( 'Next', 'buildwire' ),
				'back'    => __( 'Back', 'buildwire' ),
				'done'    => __( 'Done', 'buildwire' ),
				'skip'    => __( 'Skip tour', 'buildwire' ),
				/* translators: 1: step, 2: total. */
				'stepOf'  => __( 'Step %1$d of %2$d', 'buildwire' ),
			)
		);
	}

	/**
	 * Whether the "What's new" window should open by itself for this user.
	 *
	 * @return bool
	 */
	private static function news_due() {
		$version = (string) get_option( 'buildwire_whats_new', '' );
		return '' !== $version && current_user_can( 'manage_options' ) && get_user_meta( get_current_user_id(), 'buildwire_seen_news', true ) !== $version;
	}

	/**
	 * Remember that this user closed the "What's new" window.
	 */
	public static function ajax_seen_news() {
		check_ajax_referer( 'buildwire_news' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), 'buildwire_seen_news', (string) get_option( 'buildwire_whats_new', BUILDWIRE_VERSION ) );
		wp_send_json_success();
	}

	/**
	 * The "What's new in 1.3" window. Opens by itself once after the update; the header link
	 * opens it any time.
	 */
	private static function render_whats_new() {
		$items = array(
			array( 'admin-tools', __( '474 tools in 24 toolsets', 'buildwire' ), __( 'Beyond page building, your AI app can now manage posts, menus, media, comments, users, plugins, settings and site health.', 'buildwire' ) ),
			array( 'performance', __( 'Compact mode', 'buildwire' ), __( 'One tool per toolset instead of hundreds, so your AI app keeps more room for your conversation. Your apps keep the full list until you switch.', 'buildwire' ) ),
			array( 'shield', __( 'Safety screen', 'buildwire' ), __( 'Read-only mode in one click. Admin tools stay off until you allow them, and only Site admin keys can use them.', 'buildwire' ) ),
			array( 'chart-area', __( 'Logs and Tools screens', 'buildwire' ), __( 'See every request your AI apps make, and switch off any tool you do not want them to use.', 'buildwire' ) ),
			array( 'admin-links', __( 'Easier setup', 'buildwire' ), __( 'Ready-made steps for 16 AI apps, and a check that turns green when your app makes its first call.', 'buildwire' ) ),
			array( 'editor-textcolor', __( 'Theme fonts fixed', 'buildwire' ), __( 'On block themes, fonts added through BuildWire no longer hide the theme\'s own fonts.', 'buildwire' ) ),
		);
		echo '<div class="bw-modal" data-bw-news' . ( self::news_due() ? ' data-bw-news-auto' : '' ) . ' hidden><div class="bw-modal__box" role="dialog" aria-modal="true" aria-labelledby="bw-news-title" tabindex="-1">';
		echo '<button type="button" class="bw-modal__close" data-bw-news-close aria-label="' . esc_attr__( 'Close', 'buildwire' ) . '">&times;</button>';
		echo '<p class="bw-modal__kicker">' . esc_html( sprintf( /* translators: %s: version. */ __( 'BuildWire %s', 'buildwire' ), BUILDWIRE_VERSION ) ) . '</p>';
		echo '<h2 id="bw-news-title" class="bw-modal__title">' . esc_html__( "What's new: one plugin for your whole site", 'buildwire' ) . '</h2>';
		echo '<ul class="bw-news">';
		foreach ( $items as $item ) {
			echo '<li>' . wp_kses_post( self::icon( $item[0] ) ) . '<div><strong>' . esc_html( $item[1] ) . '</strong><span>' . esc_html( $item[2] ) . '</span></div></li>';
		}
		echo '</ul><div class="bw-modal__actions"><button type="button" class="bw-btn bw-btn--primary" data-bw-news-tour>' . esc_html__( 'Take the 1-minute tour', 'buildwire' ) . '</button><button type="button" class="bw-btn" data-bw-news-close>' . esc_html__( 'Got it', 'buildwire' ) . '</button></div>';
		echo '</div></div>';
	}

	/**
	 * Steps of the dashboard tour: target selector, title, text.
	 *
	 * @return array
	 */
	private static function tour_steps() {
		return array(
			array( '.bw-hero__status', __( 'Your status at a glance', 'buildwire' ), __( 'Which AI app connected last, the MCP Adapter, how many tools your apps see and how much room they take.', 'buildwire' ) ),
			array( '[data-bw-tab="connect"]', __( 'Setup', 'buildwire' ), __( 'Connect an AI app: copy your endpoint, create a key for each app and run the site check.', 'buildwire' ) ),
			array( '[data-bw-tab="activity"]', __( 'Activity', 'buildwire' ), __( 'Every change an AI app made to your pages, with one-click undo.', 'buildwire' ) ),
			array( '[data-bw-tab="logs"]', __( 'Logs', 'buildwire' ), __( 'Every request, which app sent it and whether it worked, for the last 24 hours, 7 days and 30 days.', 'buildwire' ) ),
			array( '[data-bw-tab="tools"]', __( 'Tools', 'buildwire' ), __( 'Choose compact or direct mode, and switch any tool or whole toolset off.', 'buildwire' ) ),
			array( '[data-bw-tab="safety"]', __( 'Safety', 'buildwire' ), __( 'Read-only mode, and the switch that allows admin tools for Site admin keys.', 'buildwire' ) ),
			array( '[data-bw-tab="settings"]', __( 'Settings', 'buildwire' ), __( 'How long undo snapshots and logs are kept, and other defaults.', 'buildwire' ) ),
			array( '[data-bw-tour-start]', __( 'Come back any time', 'buildwire' ), __( "Open this tour or the What's new window again from here.", 'buildwire' ) ),
		);
	}

	/**
	 * Plugins BuildWire works with: slug => array( main file, label, role ).
	 *
	 * @return array
	 */
	private static function companions() {
		return array(
			'mcp-adapter'    => array( 'mcp-adapter/mcp-adapter.php', 'MCP Adapter', 'required' ),
			'elementor'      => array( 'elementor/elementor.php', 'Elementor', 'builder' ),
			'kadence-blocks' => array( 'kadence-blocks/kadence-blocks.php', 'Kadence Blocks', 'builder' ),
			'generateblocks' => array( 'generateblocks/plugin.php', 'GenerateBlocks', 'builder' ),
		);
	}

	/**
	 * Install state of a plugin.
	 *
	 * @param string $file Main plugin file.
	 * @return string active, installed or missing.
	 */
	private static function plugin_state( $file ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( $file ) ) {
			return 'active';
		}
		return isset( get_plugins()[ $file ] ) ? 'installed' : 'missing';
	}

	/**
	 * Folder name of the plugin that loaded the MCP Adapter library, when it is not the adapter itself.
	 *
	 * @return string Empty when the standalone plugin is active or nothing is loaded.
	 */
	private static function adapter_host() {
		if ( ! BuildWire_Server::adapter_active() || 'active' === self::plugin_state( 'mcp-adapter/mcp-adapter.php' ) ) {
			return '';
		}
		try {
			$file = wp_normalize_path( (string) ( new ReflectionClass( '\\WP\\MCP\\Core\\McpAdapter' ) )->getFileName() );
		} catch ( ReflectionException $e ) {
			return '';
		}
		$base = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( 0 !== strpos( $file, $base ) ) {
			return '';
		}
		$folder = strtok( substr( $file, strlen( $base ) ), '/' );
		foreach ( self::companions() as $slug => $plugin ) {
			if ( $slug === $folder ) {
				return $plugin[1];
			}
		}
		return (string) $folder;
	}

	/**
	 * Install or activate button for a plugin, when the user may do it.
	 *
	 * @param string $slug    WordPress.org slug.
	 * @param string $label   Plugin name.
	 * @param string $variant Button variant class.
	 * @return string
	 */
	private static function plugin_button( $slug, $label, $variant = 'primary' ) {
		$all   = self::companions();
		$file  = $all[ $slug ][0];
		$state = self::plugin_state( $file );
		if ( 'mcp-adapter' === $slug && 'missing' === $state && current_user_can( 'install_plugins' ) ) {
			// The required adapter installs and activates in one click; optional builders use the core screen.
			$url  = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_setup_adapter' ), 'buildwire_setup_adapter' );
			$text = __( 'Install and activate MCP Adapter', 'buildwire' );
		} elseif ( 'installed' === $state && current_user_can( 'activate_plugin', $file ) ) {
			$url  = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_activate_plugin&plugin=' . $slug ), 'buildwire_activate_plugin' );
			/* translators: %s: plugin name. */
			$text = sprintf( __( 'Activate %s', 'buildwire' ), $label );
		} elseif ( 'missing' === $state && current_user_can( 'install_plugins' ) ) {
			$url  = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . $slug ), 'install-plugin_' . $slug );
			/* translators: %s: plugin name. */
			$text = sprintf( __( 'Install %s', 'buildwire' ), $label );
		} else {
			return '';
		}
		$class = 'wp' === $variant ? 'button button-primary' : 'bw-btn bw-btn--' . $variant;
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * May the current user see BuildWire notices and links outside BuildWire's own screens.
	 * An add-on can hide them, for example from administrators an agency does not want to
	 * see BuildWire.
	 *
	 * @return bool
	 */
	public static function visible() {
		/**
		 * Filter whether BuildWire notices, prompts and Plugins screen links show for a user.
		 *
		 * @param bool $visible Whether they show.
		 * @param int  $user_id Current user.
		 */
		return (bool) apply_filters( 'buildwire_admin_visible', true, get_current_user_id() );
	}

	/**
	 * Notice on the Plugins screen and BuildWire's own screen while the MCP Adapter is not active.
	 */
	public static function adapter_notice() {
		if ( BuildWire_Server::adapter_active() || ! current_user_can( 'activate_plugins' ) || ! self::visible() ) {
			return;
		}
		// Shown only where it is relevant: the Plugins screen and BuildWire's own screen.
		if ( ! self::is_screen() && ! self::is_plugins_screen() ) {
			return;
		}
		// The setup tab shows the same button as its first step.
		if ( self::is_screen() && 'connect' === self::current_tab() ) {
			return;
		}
		$installed = 'installed' === self::plugin_state( 'mcp-adapter/mcp-adapter.php' );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'BuildWire is switched off.', 'buildwire' ) . '</strong> ' . esc_html( $installed ? __( 'The MCP Adapter plugin is installed but not active, so AI clients can\'t connect.', 'buildwire' ) : __( 'It needs the free MCP Adapter plugin from WordPress.org before AI clients can connect.', 'buildwire' ) ) . '</p><p>' . wp_kses_post( self::plugin_button( 'mcp-adapter', 'MCP Adapter', self::is_screen() ? 'primary' : 'wp' ) ) . ( self::is_screen() ? '' : ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open BuildWire setup', 'buildwire' ) . '</a>' ) . '</p></div>';
	}

	/**
	 * One-time, dismissible welcome after activation, on the Plugins screen only.
	 */
	public static function welcome_notice() {
		if ( ! get_option( 'buildwire_onboarding' ) || ! current_user_can( self::CAP ) || ! self::visible() ) {
			return;
		}
		if ( ! self::is_plugins_screen() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_dismiss_welcome' ), 'buildwire_dismiss_welcome' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'BuildWire is installed.', 'buildwire' ) . '</strong> ' . esc_html__( 'Open the setup screen to connect your AI client.', 'buildwire' ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Start setup', 'buildwire' ) . '</a> <a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'buildwire' ) . '</a></p></div>';
	}

	/**
	 * After the 1.3 update: a short, dismissible note on other admin screens that links to the
	 * "What's new" window. Administrators only, until they open or dismiss it.
	 */
	public static function news_notice() {
		if ( ! self::news_due() || self::is_screen() || ! self::visible() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && self::$wizard_hook === $screen->id ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_dismiss_news' ), 'buildwire_dismiss_news' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html( sprintf( /* translators: %s: version. */ __( 'BuildWire %s is here.', 'buildwire' ), BUILDWIRE_VERSION ) ) . '</strong> ' . esc_html__( 'Your AI apps can now look after your whole site, with 474 tools, a Safety screen and request logs. Your existing connections keep working.', 'buildwire' ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) . '#bw-news' ) . '">' . esc_html__( "See what's new", 'buildwire' ) . '</a> <a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'buildwire' ) . '</a></p></div>';
	}

	/**
	 * Dismiss the "What's new" note for this user.
	 */
	public static function dismiss_news() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_dismiss_news' );
		update_user_meta( get_current_user_id(), 'buildwire_seen_news', (string) get_option( 'buildwire_whats_new', BUILDWIRE_VERSION ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * "What's new" link under the plugin description on the Plugins screen.
	 *
	 * @param array  $links Row links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( BUILDWIRE_FILE ) === $file && current_user_can( self::CAP ) ) {
			/* translators: %s: version. */
			$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) . '#bw-news' ) . '">' . esc_html( sprintf( __( "What's new in %s", 'buildwire' ), BUILDWIRE_VERSION ) ) . '</a>';
		}
		return $links;
	}

	/**
	 * Connection checks, cached for ten minutes.
	 *
	 * @return array Rows of state (ok, warn, fail), label and help.
	 */
	private static function site_checks() {
		$cached = get_transient( 'buildwire_site_check' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rows     = array();
		$endpoint = BuildWire_Server::endpoint();
		$https    = 0 === strpos( home_url(), 'https://' );
		$rows[]   = array( $https ? 'ok' : 'fail', __( 'HTTPS', 'buildwire' ), $https ? __( 'The site runs on HTTPS.', 'buildwire' ) : __( 'AI apps such as Claude.ai only connect to HTTPS sites. Turn on SSL with your host.', 'buildwire' ) );
		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$rows[]   = array( $pretty ? 'ok' : 'warn', __( 'Permalinks', 'buildwire' ), $pretty ? __( 'Pretty permalinks are on.', 'buildwire' ) : __( 'Plain permalinks can hide the sign-in addresses. Pick any other option under Settings, Permalinks.', 'buildwire' ) );
		$args     = array(
			'timeout'   => 8,
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		);
		// The namespace index lists BuildWire's REST routes without running the MCP sign-in check.
		$probe  = wp_remote_get( rest_url( 'buildwire' ), $args );
		$code   = is_wp_error( $probe ) ? 0 : (int) wp_remote_retrieve_response_code( $probe );
		$index  = is_wp_error( $probe ) ? null : json_decode( (string) wp_remote_retrieve_body( $probe ), true );
		$listed = is_array( $index ) && isset( $index['routes']['/buildwire/mcp'] );
		if ( 200 === $code && $listed ) {
			$rows[] = array( 'ok', __( 'MCP endpoint', 'buildwire' ), __( 'The endpoint answers, and AI apps can reach it.', 'buildwire' ) );
		} elseif ( 200 === $code || 404 === $code ) {
			$rows[] = array( 'fail', __( 'MCP endpoint', 'buildwire' ), __( 'The endpoint is missing. Check that the MCP Adapter is active and that a security plugin is not blocking the REST API.', 'buildwire' ) );
		} else {
			$rows[] = array( 'warn', __( 'MCP endpoint', 'buildwire' ), is_wp_error( $probe ) ? __( 'This server could not reach its own endpoint, so the check could not finish. Apps on the internet may still connect.', 'buildwire' ) : sprintf( /* translators: %d: HTTP status. */ __( 'The endpoint answered with HTTP %d. A firewall or security plugin may be in the way.', 'buildwire' ), $code ) );
		}
		$header = wp_remote_get( rest_url( 'buildwire/auth-check' ), array_merge( $args, array( 'headers' => array( 'Authorization' => 'Bearer buildwire-check' ) ) ) );
		$seen   = ! is_wp_error( $header ) && ! empty( json_decode( (string) wp_remote_retrieve_body( $header ), true )['authorization_header'] );
		if ( $seen ) {
			$rows[] = array( 'ok', __( 'Authorization header', 'buildwire' ), __( 'Your host passes the Authorization header to WordPress.', 'buildwire' ) );
		} else {
			$rows[] = array( 'warn', __( 'Authorization header', 'buildwire' ), __( 'Your host seems to strip the Authorization header. Connect with OAuth sign-in, or ask your host to pass the header through.', 'buildwire' ) );
		}
		if ( BuildWire_OAuth::enabled() ) {
			$meta = wp_remote_get( BuildWire_OAuth::resource_metadata_url(), $args );
			$json = is_wp_error( $meta ) ? null : json_decode( (string) wp_remote_retrieve_body( $meta ), true );
			$ok   = is_array( $json ) && isset( $json['resource'] ) && $json['resource'] === $endpoint;
			$rows[] = array( $ok ? 'ok' : 'warn', __( 'OAuth sign-in', 'buildwire' ), $ok ? __( 'Claude.ai can find this site\'s own sign-in screen.', 'buildwire' ) : __( 'The sign-in address did not answer. Re-save Settings, Permalinks, and clear any page cache for /.well-known/ addresses.', 'buildwire' ) );
		}
		if ( BuildWire_Clients::is_local() ) {
			$rows[] = array( 'warn', __( 'Public address', 'buildwire' ), __( 'This site is on a local address. Apps on your computer (Claude Code, Grok Build) can connect; cloud apps (Claude.ai, ChatGPT) need the site online or a tunnel with an https address.', 'buildwire' ) );
		}
		$core   = wp_remote_get( rest_url(), $args );
		$core_c = is_wp_error( $core ) ? 0 : (int) wp_remote_retrieve_response_code( $core );
		$rows[] = array( 200 === $core_c ? 'ok' : 'warn', __( 'WordPress REST API', 'buildwire' ), 200 === $core_c ? __( 'The REST API answers.', 'buildwire' ) : __( 'The REST API did not answer normally. A security plugin or firewall may block it; AI apps need it.', 'buildwire' ) );
		$php_ok = version_compare( PHP_VERSION, '8.1', '>=' );
		/* translators: %s: PHP version. */
		$rows[] = array( $php_ok ? 'ok' : 'warn', __( 'PHP version', 'buildwire' ), sprintf( $php_ok ? __( 'PHP %s.', 'buildwire' ) : __( 'PHP %s works, but 8.1 or newer is faster and still gets security fixes.', 'buildwire' ), PHP_VERSION ) );
		$late   = 0;
		foreach ( (array) _get_cron_array() as $time => $unused ) {
			if ( (int) $time < time() - 900 ) {
				++$late;
			}
		}
		$rows[] = array( $late > 3 ? 'warn' : 'ok', __( 'Scheduled tasks', 'buildwire' ), $late > 3 ? __( 'Several scheduled tasks are late, so WP-Cron may not be running. Log cleanup and undo expiry depend on it.', 'buildwire' ) : __( 'WP-Cron is running.', 'buildwire' ) );
		$caching = ( defined( 'WP_CACHE' ) && WP_CACHE ) || file_exists( WP_CONTENT_DIR . '/advanced-cache.php' );
		$rows[]  = array( $caching ? 'warn' : 'ok', __( 'Page cache', 'buildwire' ), $caching ? __( 'A page cache is active. Make sure it never caches /wp-json/ and /.well-known/ addresses, or sign-in can fail.', 'buildwire' ) : __( 'No page cache in front of the sign-in addresses.', 'buildwire' ) );
		set_transient( 'buildwire_site_check', $rows, 10 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Run the site check again.
	 */
	public static function recheck() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_recheck' );
		delete_transient( 'buildwire_site_check' );
		self::back( 'connect', 'rechecked' );
	}

	/**
	 * Most recently used key, when any key was used in the last day.
	 *
	 * @return array|null
	 */
	private static function live_key() {
		$best = null;
		foreach ( BuildWire_Auth::keys() as $key ) {
			if ( $key['last_used'] && ( ! $best || $key['last_used'] > $best['last_used'] ) ) {
				$best = $key;
			}
		}
		return $best && time() - (int) $best['last_used'] < DAY_IN_SECONDS ? $best : null;
	}

	/**
	 * Activate a companion plugin and come back to setup.
	 */
	public static function activate_companion() {
		check_admin_referer( 'buildwire_activate_plugin' );
		$slug = isset( $_GET['plugin'] ) ? sanitize_key( wp_unslash( $_GET['plugin'] ) ) : '';
		$all = self::companions();
		if ( ! isset( $all[ $slug ] ) || ! current_user_can( 'activate_plugin', $all[ $slug ][0] ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		$result = activate_plugin( $all[ $slug ][0] );
		// The site check result depends on active plugins, so run it fresh next time.
		delete_transient( 'buildwire_site_check' );
		self::back( 'connect', is_wp_error( $result ) ? 'plugin_error' : 'plugin_active' );
	}

	/**
	 * After installing a companion plugin, offer to activate it and return to setup.
	 *
	 * @param array  $actions     Links under the install result.
	 * @param object $api         Plugin API data.
	 * @param string $plugin_file Installed plugin file.
	 * @return array
	 */
	public static function install_actions( $actions, $api, $plugin_file ) {
		foreach ( self::companions() as $slug => $plugin ) {
			if ( $plugin[0] === $plugin_file && current_user_can( 'activate_plugin', $plugin_file ) ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_activate_plugin&plugin=' . $slug ), 'buildwire_activate_plugin' );
				$actions['activate_plugin'] = '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Activate and return to BuildWire setup', 'buildwire' ) . '</a>';
			}
		}
		return $actions;
	}

	/**
	 * Run the site check fresh after any plugin is switched on or off, since a security
	 * plugin or the MCP Adapter changes its result.
	 */
	public static function forget_site_check() {
		delete_transient( 'buildwire_site_check' );
	}

	/**
	 * Open the setup screen once after a single activation from wp-admin. Never on bulk or
	 * network activation, AJAX, REST, cron, or for users who cannot use the screen.
	 */
	public static function maybe_redirect() {
		if ( ! get_option( 'buildwire_activation_redirect' ) ) {
			return;
		}
		// Clear the flag first, so the screen opens at most once.
		delete_option( 'buildwire_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core flag for bulk activation; only read to skip the redirect.
		$bulk = isset( $_GET['activate-multi'] );
		if ( $bulk || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_network_admin() || headers_sent() || ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '-welcome' ) );
		exit;
	}

	/**
	 * Return from the adapter setup to the wizard when it started there.
	 *
	 * @param string $notice Notice code.
	 */
	private static function adapter_back( $notice ) {
		$ref = (string) wp_get_referer();
		if ( false !== strpos( $ref, 'page=' . self::SLUG . '-welcome' ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG . '-welcome', 'step' => 'adapter_ready' === $notice ? '2' : '1', '_bwnav' => wp_create_nonce( 'buildwire_nav' ) ), admin_url( 'admin.php' ) ) );
			exit;
		}
		self::back( 'connect', $notice );
	}

	/**
	 * Install the MCP Adapter from WordPress.org and activate it, after a click on the setup
	 * screen. Only this one plugin, only from WordPress.org, only for users who may install
	 * and activate plugins.
	 */
	public static function setup_adapter() {
		check_admin_referer( 'buildwire_setup_adapter' );
		$file = 'mcp-adapter/mcp-adapter.php';
		// The site check result depends on the adapter, so run it fresh next time.
		delete_transient( 'buildwire_site_check' );
		if ( BuildWire_Server::adapter_active() ) {
			self::adapter_back( 'adapter_ready' );
		}
		$state = self::plugin_state( $file );
		if ( 'installed' === $state ) {
			if ( ! current_user_can( 'activate_plugin', $file ) ) {
				self::adapter_back( 'adapter_no_permission' );
			}
			$active = activate_plugin( $file );
			self::adapter_back( is_wp_error( $active ) ? 'adapter_activate_failed' : 'adapter_ready' );
		}
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			self::adapter_back( 'adapter_no_permission' );
		}
		if ( ! wp_is_file_mod_allowed( 'buildwire_setup_adapter' ) ) {
			self::adapter_back( 'adapter_file_mods_off' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) {
			// The host needs FTP or SSH details: let the core install screen ask for them.
			wp_safe_redirect( wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=mcp-adapter' ), 'install-plugin_mcp-adapter' ) );
			exit;
		}
		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => 'mcp-adapter',
				'fields' => array( 'sections' => false ),
			)
		);
		if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
			self::adapter_back( 'adapter_install_failed' );
		}
		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) || ! $result ) {
			self::adapter_back( 'adapter_install_failed' );
		}
		wp_clean_plugins_cache();
		$active = activate_plugin( $file );
		self::adapter_back( is_wp_error( $active ) ? 'adapter_activate_failed' : 'adapter_ready' );
	}

	/**
	 * Dismiss the welcome notice.
	 */
	public static function dismiss_welcome() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_dismiss_welcome' );
		delete_option( 'buildwire_onboarding' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Settings registration.
	 */
	public static function register_settings() {
		register_setting(
			'buildwire_safety',
			BuildWire_Gate::SAFETY_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BuildWire_Gate', 'sanitize_safety' ),
				'default'           => array(),
			)
		);
		register_setting(
			'buildwire_settings',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Raw.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'allow_app_passwords' => empty( $input['allow_app_passwords'] ) ? 0 : 1,
			'allow_oauth'         => empty( $input['allow_oauth'] ) ? 0 : 1,
			'retention_days'      => max( 1, min( 365, isset( $input['retention_days'] ) ? (int) $input['retention_days'] : 30 ) ),
			'default_builder'     => isset( $input['default_builder'] ) && in_array( $input['default_builder'], array( 'auto', 'elementor', 'blocks' ), true ) ? $input['default_builder'] : 'auto',
			'elementor_format'    => isset( $input['elementor_format'] ) && in_array( $input['elementor_format'], array( 'auto', 'classic', 'atomic' ), true ) ? $input['elementor_format'] : 'auto',
			'log_days'            => max( 1, min( 365, isset( $input['log_days'] ) ? (int) $input['log_days'] : 30 ) ),
			'tool_mode'           => isset( $input['tool_mode'] ) && 'direct' === $input['tool_mode'] ? 'direct' : ( isset( $input['tool_mode'] ) ? 'compact' : self::settings()['tool_mode'] ),
			'ai_addon_hint'       => empty( $input['ai_addon_hint'] ) ? 0 : 1,
		);
	}

	/**
	 * Back to a tab with a notice code.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice code.
	 */
	private static function back( $tab, $notice ) {
		wp_safe_redirect( self::url( $tab, array( 'notice' => $notice ) ) );
		exit;
	}

	/**
	 * Admin screen URL. Tab, notice and page arguments carry a nonce, so the screen only reads
	 * them from links it made itself.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra arguments.
	 * @return string
	 */
	public static function url( $tab = 'connect', array $args = array() ) {
		$page = self::tab_page( $tab );
		if ( ! isset( self::core_tabs()[ $tab ] ) ) {
			$tabs = self::tabs();
			$page = isset( $tabs[ $tab ] ) ? $tabs[ $tab ]['page'] : self::SLUG;
		}
		return add_query_arg(
			array_merge(
				array(
					'page'   => $page,
					'tab'    => $tab,
					'_bwnav' => wp_create_nonce( 'buildwire_nav' ),
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Current tab: the submenu page, or the tab argument of an older link to the main page.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = self::screen_tab();
		if ( 'connect' === $tab || '' === $tab ) {
			$arg = sanitize_key( self::nav_arg( 'tab' ) );
			$tab = isset( self::core_tabs()[ $arg ] ) ? $arg : 'connect';
		}
		return '' === $tab ? 'connect' : $tab;
	}

	/**
	 * Read a navigation argument from a link this screen made.
	 *
	 * @param string $key Argument name.
	 * @return string Empty when missing or when the nonce does not verify.
	 */
	private static function nav_arg( $key ) {
		if ( ! isset( $_GET['_bwnav'], $_GET[ $key ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_bwnav'] ) ), 'buildwire_nav' ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
	}

	/**
	 * Create a key.
	 */
	public static function create_key() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_create_key' );
		$name    = isset( $_POST['key_name'] ) ? sanitize_text_field( wp_unslash( $_POST['key_name'] ) ) : '';
		$profile = isset( $_POST['key_profile'] ) ? sanitize_key( wp_unslash( $_POST['key_profile'] ) ) : 'draft';
		// A key always acts as the user who creates it, so nobody can hand out another user's rights.
		$user    = get_current_user_id();
		$pages   = isset( $_POST['key_pages'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['key_pages'] ) ) ) ) ) : array();
		if ( 'admin' === $profile ) {
			// Full access needs an administrator and a ticked warning, every time.
			if ( ! current_user_can( 'manage_options' ) || empty( $_POST['confirm_admin'] ) ) {
				if ( ! empty( $_POST['from_wizard'] ) ) {
					wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG . '-welcome', 'step' => '3', 'notice' => 'admin_confirm', '_bwnav' => wp_create_nonce( 'buildwire_nav' ) ), admin_url( 'admin.php' ) ) );
					exit;
				}
				self::back( 'connect', 'admin_confirm' );
			}
			$safety = BuildWire_Gate::safety();
			if ( empty( $safety['admin_tools'] ) ) {
				$safety['admin_tools'] = 1;
				update_option( BuildWire_Gate::SAFETY_OPTION, $safety );
				if ( ! isset( BuildWire_Auth::grantable_profiles()[ $profile ] ) ) {
					// An add-on does not let this user grant full access: leave the switch as it was.
					$safety['admin_tools'] = 0;
					update_option( BuildWire_Gate::SAFETY_OPTION, $safety );
				}
			}
		}
		$result  = isset( BuildWire_Auth::grantable_profiles()[ $profile ] ) ? BuildWire_Auth::create_key( $name, $user, $profile, $pages ) : new WP_Error( 'buildwire_bad_profile', '' );
		if ( is_wp_error( $result ) ) {
			self::back( 'connect', 'key_error' );
		}
		set_transient( 'buildwire_new_key_' . get_current_user_id(), $result['secret'], 10 * MINUTE_IN_SECONDS );
		if ( ! empty( $_POST['from_wizard'] ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG . '-welcome', 'step' => '3', '_bwnav' => wp_create_nonce( 'buildwire_nav' ) ), admin_url( 'admin.php' ) ) );
			exit;
		}
		self::back( 'connect', 'key_created' );
	}

	/**
	 * The "Site admin" choice on the key forms, with a warning and a box to tick. Choosing it turns
	 * on "Allow admin tools" on the Safety screen. Administrators only.
	 */
	private static function render_admin_choice( $checked = false ) {
		$all = BuildWire_Auth::profiles();
		if ( ! isset( $all['admin'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$on = ! empty( BuildWire_Gate::safety()['admin_tools'] );
		echo '<label class="bw-choice bw-choice--admin"><input type="radio" name="key_profile" value="admin"' . ( $checked ? ' checked' : ' data-bw-admin-pick' ) . ' /><span><strong>' . esc_html( $all['admin']['label'] ) . ' <span class="bw-tag bw-tag--danger">' . esc_html__( 'Full access', 'buildwire' ) . '</span></strong><em>' . esc_html__( 'Full access plus site administration: plugins, themes, users, settings and maintenance.', 'buildwire' ) . '</em></span></label>';
		echo '<div class="bw-caution" data-bw-admin-caution hidden><p><strong>' . esc_html__( 'Only for an AI app you fully trust.', 'buildwire' ) . '</strong></p><ul>';
		foreach ( array(
			__( 'It can install, update and delete plugins and themes, manage users, change settings and run database and file tools.', 'buildwire' ),
			__( 'Undo covers page changes only. Take a full backup before you start.', 'buildwire' ),
			__( 'Keep the key private. You can revoke it here at any time.', 'buildwire' ),
		) as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
		if ( ! $on ) {
			echo '<p class="bw-muted bw-small">' . esc_html__( 'This also turns on "Allow admin tools" on the Safety screen. You can turn it off there.', 'buildwire' ) . '</p>';
		}
		echo '<label class="bw-check"><input type="checkbox" name="confirm_admin" value="1" data-bw-admin-confirm /> ' . esc_html__( 'I understand the risk and want to give this app full site admin access.', 'buildwire' ) . '</label></div>';
	}

	/**
	 * "Edit" for one key in the Keys list: rename it and change its access. Lowering applies at
	 * once; Site admin needs the same warning and ticked box as a new key, and only shows when the
	 * key acts as an administrator. Levels an add-on does not allow for the key user are left out.
	 *
	 * @param array        $key  Key record.
	 * @param WP_User|bool $user Key user.
	 */
	private static function render_key_change( array $key, $user ) {
		$all     = BuildWire_Auth::profiles();
		$choices = BuildWire_Auth::change_choices( $key, true );
		echo '<details class="bw-keychange"><summary>' . esc_html__( 'Edit name or access', 'buildwire' ) . '</summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-form">';
		wp_nonce_field( 'buildwire_change_key_' . $key['id'] );
		echo '<input type="hidden" name="action" value="buildwire_change_key" /><input type="hidden" name="key" value="' . esc_attr( $key['id'] ) . '" />';
		echo '<label class="bw-field"><span>' . esc_html__( 'Name', 'buildwire' ) . '</span><input name="key_name" type="text" maxlength="80" value="' . esc_attr( $key['name'] ) . '" required /></label>';
		echo '<p class="bw-field__label"><strong>' . esc_html__( 'Access', 'buildwire' ) . '</strong></p><div class="bw-choices">';
		foreach ( $choices as $slug => $profile ) {
			if ( 'admin' === $slug ) {
				continue;
			}
			$now = $key['profile'] === $slug;
			echo '<label class="bw-choice"><input type="radio" name="key_profile" value="' . esc_attr( $slug ) . '"' . checked( $now, true, false ) . ' /><span><strong>' . esc_html( $profile['label'] ) . ( $now ? ' <span class="bw-tag">' . esc_html__( 'Now', 'buildwire' ) . '</span>' : '' ) . '</strong><em>' . esc_html( $profile['help'] ) . '</em></span></label>';
		}
		if ( isset( $choices['admin'] ) ) {
			self::render_admin_choice( 'admin' === $key['profile'] );
		} elseif ( isset( $all['admin'] ) && ! ( $user && user_can( $user, 'manage_options' ) ) ) {
			echo '<p class="bw-muted bw-small">' . esc_html__( 'Site admin is not offered: this key acts as a user who is not an administrator.', 'buildwire' ) . '</p>';
		}
		$base    = array_diff_key( $all, array( 'admin' => 1 ) );
		$limited = (bool) array_diff_key( $base, $choices ) || ! empty( $choices[ $key['profile'] ]['bw_locked'] );
		if ( $limited ) {
			echo '<p class="bw-muted bw-small">' . esc_html__( 'Some levels are hidden: an add-on limits what this key\'s user may have.', 'buildwire' ) . '</p>';
		}
		echo '</div><p class="bw-muted bw-small">' . esc_html__( 'The app gets the new level on its next request. It does not need to reconnect.', 'buildwire' ) . '</p>';
		echo '<button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save', 'buildwire' ) . '</button></form></details>';
	}

	/**
	 * Access choice for apps that sign in with OAuth (Claude.ai, ChatGPT, Le Chat): the level is
	 * picked on the sign-in screen, and Site admin is offered there only while "Allow admin
	 * tools" is on. Administrators can switch it on here, behind the same warning as the key form.
	 *
	 * @param string $back   Where to return: connect (Setup screen) or wizard.
	 * @param string $client App id, to return to the same app in the wizard.
	 */
	public static function render_oauth_access( $back = 'connect', $client = '' ) {
		$all = BuildWire_Auth::profiles();
		echo '<div class="bw-oauth-access"><p class="bw-oauth-access__h"><strong>' . esc_html__( 'Access for this app', 'buildwire' ) . '</strong></p>';
		echo '<p class="bw-muted">' . esc_html__( 'You choose it on the sign-in screen after you click Connect in the app: Read only, Build drafts, Edit live pages or Full access. Build drafts is a safe start.', 'buildwire' ) . '</p>';
		if ( ! isset( $all['admin'] ) || ! current_user_can( 'manage_options' ) ) {
			echo '</div>';
			return;
		}
		if ( ! empty( BuildWire_Gate::safety()['admin_tools'] ) ) {
			echo '<p class="bw-muted"><span class="bw-tag bw-tag--danger">' . esc_html( $all['admin']['label'] ) . '</span> ' . esc_html__( 'is offered on the sign-in screen too, because admin tools are on. Pick it only for an app you fully trust. Turn it off on the Safety screen.', 'buildwire' ) . '</p></div>';
			return;
		}
		echo '<details class="bw-oauth-access__admin"><summary>' . esc_html__( 'Allow Site admin on the sign-in screen', 'buildwire' ) . ' <span class="bw-tag bw-tag--danger">' . esc_html__( 'Full access', 'buildwire' ) . '</span></summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-caution">';
		wp_nonce_field( 'buildwire_allow_admin_signin' );
		echo '<input type="hidden" name="action" value="buildwire_allow_admin_signin" /><input type="hidden" name="back" value="' . esc_attr( 'wizard' === $back ? 'wizard' : 'connect' ) . '" /><input type="hidden" name="client" value="' . esc_attr( sanitize_key( $client ) ) . '" />';
		echo '<p><strong>' . esc_html__( 'Only for an AI app you fully trust.', 'buildwire' ) . '</strong></p><ul>';
		foreach ( array(
			__( 'With Site admin it can install, update and delete plugins and themes, manage users, change settings and run database and file tools.', 'buildwire' ),
			__( 'Undo covers page changes only. Take a full backup before you start.', 'buildwire' ),
			__( 'This turns on "Allow admin tools" on the Safety screen. You still pick the level for each app when it signs in, and you can revoke it under Keys.', 'buildwire' ),
		) as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul><label class="bw-check"><input type="checkbox" name="confirm_admin" value="1" required /> ' . esc_html__( 'I understand the risk and want Site admin offered when an AI app signs in.', 'buildwire' ) . '</label>';
		echo '<p><button type="submit" class="bw-btn bw-btn--ghost">' . esc_html__( 'Allow Site admin', 'buildwire' ) . '</button></p></form></details></div>';
	}

	/**
	 * Turn on "Allow admin tools" from the OAuth access box, after the warning was ticked.
	 */
	public static function allow_admin_signin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_allow_admin_signin' );
		$back   = isset( $_POST['back'] ) && 'wizard' === $_POST['back'] ? 'wizard' : 'connect';
		$client = isset( $_POST['client'] ) ? sanitize_key( wp_unslash( $_POST['client'] ) ) : '';
		$code   = 'admin_signin_on';
		if ( empty( $_POST['confirm_admin'] ) ) {
			$code = 'admin_signin_confirm';
		} else {
			$safety                = BuildWire_Gate::safety();
			$safety['admin_tools'] = 1;
			update_option( BuildWire_Gate::SAFETY_OPTION, $safety );
		}
		if ( 'wizard' === $back ) {
			wp_safe_redirect( add_query_arg( array_filter( array( 'page' => self::SLUG . '-welcome', 'step' => '3', 'client' => $client, 'notice' => $code, '_bwnav' => wp_create_nonce( 'buildwire_nav' ) ) ), admin_url( 'admin.php' ) ) );
			exit;
		}
		self::back( 'connect', $code );
	}

	/**
	 * Change the access level of a key from the Keys list.
	 */
	public static function change_key() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		$id = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		check_admin_referer( 'buildwire_change_key_' . $id );
		$profile = isset( $_POST['key_profile'] ) ? sanitize_key( wp_unslash( $_POST['key_profile'] ) ) : '';
		$name    = isset( $_POST['key_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key_name'] ) ) ) : '';
		$keys    = BuildWire_Auth::keys();
		if ( ! isset( $keys[ $id ] ) ) {
			self::back( 'connect', 'key_change_error' );
		}
		$renamed = '' !== $name && $name !== $keys[ $id ]['name'];
		$moved   = '' !== $profile && $profile !== $keys[ $id ]['profile'];
		if ( ! $renamed && ! $moved ) {
			self::back( 'connect', 'key_unchanged' );
		}
		if ( $moved && 'admin' === $profile ) {
			// Raising to full site access needs an administrator and a ticked warning, every time.
			if ( ! current_user_can( 'manage_options' ) || empty( $_POST['confirm_admin'] ) ) {
				self::back( 'connect', 'admin_confirm_change' );
			}
			$safety = BuildWire_Gate::safety();
			if ( empty( $safety['admin_tools'] ) ) {
				$safety['admin_tools'] = 1;
				update_option( BuildWire_Gate::SAFETY_OPTION, $safety );
			}
		}
		if ( $moved && is_wp_error( BuildWire_Auth::change_profile( $id, $profile ) ) ) {
			self::back( 'connect', 'key_change_error' );
		}
		if ( $renamed && is_wp_error( BuildWire_Auth::rename_key( $id, $name ) ) ) {
			self::back( 'connect', 'key_change_error' );
		}
		self::back( 'connect', $moved ? 'key_changed' : 'key_renamed' );
	}

	/**
	 * Revoke a key.
	 */
	public static function revoke_key() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_revoke_key' );
		$id = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';
		BuildWire_Auth::revoke_key( $id );
		self::back( 'connect', 'key_revoked' );
	}

	/**
	 * Remove a self-hosted font.
	 */
	public static function remove_font() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_remove_font' );
		$family = isset( $_GET['family'] ) ? sanitize_text_field( wp_unslash( $_GET['family'] ) ) : '';
		BuildWire_Fonts::remove( $family );
		self::back( 'settings', 'font_removed' );
	}

	/**
	 * Undo from the activity screen.
	 */
	public static function undo() {
		check_admin_referer( 'buildwire_undo' );
		$id = isset( $_GET['change'] ) ? absint( $_GET['change'] ) : 0;
		self::check_undo( $id );
		$result = BuildWire_History::undo( $id );
		self::remember_error( $result );
		self::back( 'activity', is_wp_error( $result ) ? 'undo_error' : 'undone' );
	}

	/**
	 * Redo from the activity screen: reverse the undo of a change.
	 */
	public static function redo() {
		check_admin_referer( 'buildwire_redo' );
		$id = isset( $_GET['change'] ) ? absint( $_GET['change'] ) : 0;
		self::check_undo( $id );
		$result = BuildWire_History::redo( $id );
		self::remember_error( $result );
		self::back( 'activity', is_wp_error( $result ) ? 'redo_error' : 'redone' );
	}

	/**
	 * Stop unless the current user may undo or redo this change.
	 *
	 * @param int $id Change id.
	 */
	private static function check_undo( $id ) {
		$change = BuildWire_History::get( $id );
		if ( ! $change || ( get_post( (int) $change['post_id'] ) && ! current_user_can( 'edit_post', (int) $change['post_id'] ) ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to undo this change.', 'buildwire' ) );
		}
	}

	/**
	 * Keep an undo or redo error's message for the next screen, for this user only.
	 *
	 * @param mixed $result Result.
	 */
	private static function remember_error( $result ) {
		if ( is_wp_error( $result ) ) {
			set_transient( 'buildwire_undo_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Animated mark as an image, so its own styles and animation stay intact.
	 *
	 * @return string
	 */
	private static function mark() {
		return '<img class="bw-hero__mark" src="' . esc_url( BUILDWIRE_URL . 'assets/icon-animated.svg?ver=' . BUILDWIRE_VERSION . '.' . filemtime( BUILDWIRE_DIR . 'assets/icon-animated.svg' ) ) . '" width="56" height="56" alt="" />';
	}

	/**
	 * Dashicon.
	 *
	 * @param string $name Dashicon name without the prefix.
	 * @return string
	 */
	private static function icon( $name ) {
		return '<span class="dashicons dashicons-' . esc_attr( $name ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Small status pill.
	 *
	 * @param string $label Label.
	 * @param string $state ok, warn or off.
	 * @return string
	 */
	private static function pill( $label, $state = 'ok' ) {
		return '<span class="bw-pill bw-pill--' . esc_attr( $state ) . '"><i aria-hidden="true"></i>' . esc_html( $label ) . '</span>';
	}

	/**
	 * "Open in Claude" and "Open in ChatGPT" links for an example prompt. Plain links: the prompt
	 * goes to the AI app only when the user clicks one, in a new tab; BuildWire sends nothing.
	 *
	 * @param string $prompt Prompt text.
	 * @return string
	 */
	private static function open_in( $prompt ) {
		$apps = array(
			array( 'C', 'Claude', 'https://claude.ai/new' ),
			array( 'G', 'ChatGPT', 'https://chatgpt.com/' ),
		);
		$out  = '<span class="bw-openin">';
		foreach ( $apps as $app ) {
			/* translators: %s: AI app name. */
			$label = sprintf( __( 'Open in %s (new tab)', 'buildwire' ), $app[1] );
			$out  .= '<a class="bw-openin__link" href="' . esc_url( add_query_arg( 'q', rawurlencode( $prompt ), $app[2] ) ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '"><span class="bw-openin__badge" aria-hidden="true">' . esc_html( $app[0] ) . '</span><span class="bw-openin__name">' . esc_html( $app[1] ) . '</span></a>';
		}
		return $out . '</span>';
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab = self::current_tab();
		BuildWire_Abilities::names();
		delete_option( 'buildwire_onboarding' );
		echo '<div class="wrap bw-app">';
		echo '<h1 class="screen-reader-text">' . esc_html__( 'BuildWire', 'buildwire' ) . '</h1>';
		self::render_header( $tab );
		self::notice();
		self::render_whats_new();
		BuildWire_Nudges::render_popup();
		if ( 'activity' === $tab ) {
			self::render_activity();
		} elseif ( 'logs' === $tab ) {
			self::render_logs();
		} elseif ( 'tools' === $tab ) {
			self::render_tools();
		} elseif ( 'safety' === $tab ) {
			self::render_safety();
		} elseif ( 'settings' === $tab ) {
			self::render_settings();
		} else {
			self::render_connect();
		}
		echo '<footer class="bw-foot">' . esc_html__( 'BuildWire is free and unlimited. No account, no tracking, no cloud relay.', 'buildwire' ) . '</footer>';
		echo '</div>';
	}

	/**
	 * The BuildWire header: logo, status chips and the tab bar. Add-ons call this at the top of
	 * their own page, inside <div class="wrap bw-app">, so their tab looks like the others.
	 *
	 * @param string $active Slug of the active tab.
	 */
	public static function render_header( $active = 'connect' ) {
		$active   = sanitize_key( (string) $active );
		$tabs     = self::tabs();
		$overview = BuildWire_Site::overview();
		$adapter  = BuildWire_Server::adapter_active();
		echo '<header class="bw-hero"><div class="bw-hero__top">';
		echo '<div class="bw-hero__brand">' . wp_kses_post( self::mark_with_badge( $active ) ) . '<div><p class="bw-hero__title">' . esc_html__( 'BuildWire', 'buildwire' ) . ' <span class="bw-version">v' . esc_html( BUILDWIRE_VERSION ) . '</span></p><p class="bw-hero__lede"><span class="bw-hero__lede-long">' . esc_html__( 'Run your whole WordPress site from Claude, ChatGPT and other AI apps: pages, posts, media, menus, SEO links, and site admin when you allow it. New pages start as drafts and page changes can be undone.', 'buildwire' ) . '</span><span class="bw-hero__lede-short">' . esc_html__( 'Run your whole WordPress site from your AI app. Drafts first, undo built in.', 'buildwire' ) . '</span></p></div></div>';
		echo '<div class="bw-hero__status">';
		$live_key = self::live_key();
		if ( $live_key ) {
			/* translators: 1: key name, 2: time ago. */
			echo '<span class="bw-pill bw-pill--live"><i aria-hidden="true"></i>' . esc_html( sprintf( __( 'Connected: %1$s, %2$s ago', 'buildwire' ), $live_key['name'], human_time_diff( (int) $live_key['last_used'] ) ) ) . '</span>';
		}
		$host = self::adapter_host();
		if ( $host ) {
			/* translators: %s: plugin name. */
			echo wp_kses_post( self::pill( sprintf( __( 'MCP Adapter via %s', 'buildwire' ), $host ), 'ok' ) );
		} else {
			echo wp_kses_post( self::pill( $adapter ? sprintf( /* translators: %s: version. */ __( 'MCP Adapter %s', 'buildwire' ), BuildWire_Server::adapter_version() ) : __( 'MCP Adapter missing', 'buildwire' ), $adapter ? 'ok' : 'warn' ) );
		}
		$clients = BuildWire_Log::active_clients( 7 );
		if ( ! $live_key || $clients > 1 ) {
			echo wp_kses_post( self::pill( sprintf( /* translators: %d: count. */ _n( '%d client connected', '%d clients connected', $clients, 'buildwire' ), $clients ), $clients ? 'live' : 'off' ) );
		}
		echo wp_kses_post( self::pill( sprintf( /* translators: 1: tool count, 2: token estimate. */ __( '%1$d tools · ~%2$s tokens', 'buildwire' ), count( BuildWire_Server::tool_names() ), number_format_i18n( BuildWire_Server::tool_tokens() ) ) ) );
		$safety = BuildWire_Gate::safety();
		if ( ! empty( $safety['read_only'] ) ) {
			echo wp_kses_post( self::pill( __( 'Read-only mode', 'buildwire' ), 'warn' ) );
		}
		if ( isset( $overview['builders']['elementor'] ) ) {
			echo wp_kses_post( self::pill( 'Elementor ' . $overview['builders']['elementor']['version'] . ( $overview['builders']['elementor']['atomic_elements'] ? ' · atomic' : '' ) ) );
		}
		foreach ( array( 'kadence_blocks' => 'Kadence Blocks', 'generateblocks' => 'GenerateBlocks' ) as $key => $label ) {
			if ( isset( $overview['builders'][ $key ] ) ) {
				echo wp_kses_post( self::pill( $label ) );
			}
		}
		echo wp_kses_post( self::pill( wp_is_block_theme() ? __( 'Block theme', 'buildwire' ) : __( 'Classic theme', 'buildwire' ), 'off' ) );
		/**
		 * Filter extra status chips in the BuildWire header, shown after BuildWire's own.
		 *
		 * @since 1.3.1
		 *
		 * @param array  $chips  List of array( 'label' => plain text, 'state' => ok|warn|off|live,
		 *                       'url' => optional link ).
		 * @param string $active Active tab slug.
		 */
		$chips = apply_filters( 'buildwire_admin_header_chips', array(), $active );
		foreach ( is_array( $chips ) ? array_slice( $chips, 0, 6 ) : array() as $chip ) {
			if ( ! is_array( $chip ) || ! isset( $chip['label'] ) || '' === trim( (string) $chip['label'] ) ) {
				continue;
			}
			$state = isset( $chip['state'] ) && in_array( $chip['state'], array( 'ok', 'warn', 'off', 'live' ), true ) ? $chip['state'] : 'ok';
			$pill  = self::pill( (string) $chip['label'], $state );
			if ( ! empty( $chip['url'] ) ) {
				$pill = '<a class="bw-pill-link" href="' . esc_url( (string) $chip['url'] ) . '">' . $pill . '</a>';
			}
			echo wp_kses_post( $pill );
		}
		echo '</div></div>';
		$news_label = __( "What's new", 'buildwire' );
		$tour_label = __( 'Take the tour', 'buildwire' );
		echo '<nav class="bw-tabs" aria-label="' . esc_attr__( 'BuildWire sections', 'buildwire' ) . '">';
		foreach ( $tabs as $slug => $item ) {
			$is  = $slug === $active;
			$tag = '' !== $item['tag'] ? '<span class="bw-tab__tag is-' . esc_attr( $item['tag_state'] ) . '">' . esc_html( $item['tag'] ) . '</span>' : '';
			echo '<a class="bw-tab' . ( $is ? ' is-active' : '' ) . '" data-bw-tab="' . esc_attr( $slug ) . '" data-bw-page="' . esc_attr( $item['page'] ) . '" href="' . esc_url( self::url( $slug ) ) . '"' . ( $is ? ' aria-current="page"' : '' ) . '>' . wp_kses_post( self::icon( $item['icon'] ) ) . esc_html( $item['label'] ) . wp_kses_post( $tag ) . '</a>';
		}
		echo '<span class="bw-tabs__extra">';
		echo '<button type="button" class="bw-pillbtn" data-bw-news-open title="' . esc_attr( $news_label ) . '" aria-label="' . esc_attr( $news_label ) . '">' . wp_kses_post( self::icon( 'megaphone' ) ) . '<span class="bw-pillbtn__text">' . esc_html( $news_label ) . '</span>' . ( self::news_due() ? '<i class="bw-pillbtn__dot" aria-hidden="true"></i>' : '' ) . '</button>';
		echo '<button type="button" class="bw-pillbtn" data-bw-tour-start title="' . esc_attr( $tour_label ) . '" aria-label="' . esc_attr( $tour_label ) . '">' . wp_kses_post( self::icon( 'controls-play' ) ) . '<span class="bw-pillbtn__text">' . esc_html( $tour_label ) . '</span></button>';
		echo '</span>';
		echo '</nav>';
		// The same two buttons in the header corner for narrow screens, where the tab row scrolls.
		echo '<span class="bw-hero__help">';
		echo '<button type="button" class="bw-pillbtn" data-bw-news-open title="' . esc_attr( $news_label ) . '" aria-label="' . esc_attr( $news_label ) . '">' . wp_kses_post( self::icon( 'megaphone' ) ) . ( self::news_due() ? '<i class="bw-pillbtn__dot" aria-hidden="true"></i>' : '' ) . '</button>';
		echo '<button type="button" class="bw-pillbtn" data-bw-tour-start title="' . esc_attr( $tour_label ) . '" aria-label="' . esc_attr( $tour_label ) . '">' . wp_kses_post( self::icon( 'controls-play' ) ) . '</button>';
		echo '</span></header>';
		/**
		 * Fires right after the BuildWire header on every BuildWire screen (and on add-on tabs that
		 * render the header), before the screen's own content.
		 *
		 * @since 1.3.1
		 *
		 * @param string $active Screen id: connect (Setup), activity, logs, tools, safety, settings,
		 *                       or an add-on tab slug.
		 */
		do_action( 'buildwire_admin_after_header', $active );
	}

	/**
	 * The animated mark, with an optional small badge from an add-on in its corner.
	 *
	 * @param string $active Active tab slug.
	 * @return string
	 */
	private static function mark_with_badge( $active ) {
		/**
		 * Filter a small badge image shown in the corner of the BuildWire logo in the header. The
		 * animated logo itself always stays.
		 *
		 * @since 1.3.1
		 *
		 * @param string $badge  Image URL (shown at 22 by 22 pixels), or an empty string for none.
		 * @param string $active Active tab slug.
		 */
		$badge = (string) apply_filters( 'buildwire_admin_logo_badge', '', $active );
		$badge = '' !== $badge ? esc_url( $badge ) : '';
		if ( '' === $badge ) {
			return self::mark();
		}
		return '<span class="bw-hero__markwrap">' . self::mark() . '<img class="bw-hero__badge" src="' . $badge . '" width="22" height="22" alt="" /></span>';
	}

	/**
	 * Notice from a redirect.
	 */
	private static function notice() {
		$code     = sanitize_key( self::nav_arg( 'notice' ) );
		$messages = array(
			'key_created'  => array( 'ok', __( 'Key created. Copy it now. It won\'t be shown again.', 'buildwire' ) ),
			'key_error'    => array( 'warn', __( 'The key couldn\'t be created. The key user must be able to edit pages.', 'buildwire' ) ),
			'admin_confirm' => array( 'warn', __( 'No key was created. To give full site admin access, tick the box that you understand the risk.', 'buildwire' ) ),
			'key_changed'  => array( 'ok', __( 'Access changed. The app gets the new level on its next request; it does not need to reconnect.', 'buildwire' ) ),
			'key_unchanged' => array( 'ok', __( 'Nothing changed: the name and access are the same as before.', 'buildwire' ) ),
			'key_renamed'  => array( 'ok', __( 'Key renamed. The app keeps working with the same key.', 'buildwire' ) ),
			'key_change_error' => array( 'warn', __( 'The access could not be changed. Site admin needs a key that acts as an administrator, and an add-on may limit the levels for that user.', 'buildwire' ) ),
			'admin_confirm_change' => array( 'warn', __( 'Nothing changed. To give full site admin access, tick the box that you understand the risk.', 'buildwire' ) ),
			'admin_signin_on' => array( 'ok', __( 'Site admin is now offered when an AI app signs in. Pick it on the sign-in screen only for an app you fully trust.', 'buildwire' ) ),
			'admin_signin_confirm' => array( 'warn', __( 'Nothing changed. To offer Site admin on the sign-in screen, tick the box that you understand the risk.', 'buildwire' ) ),
			'key_revoked'  => array( 'ok', __( 'Key revoked. Clients using it are disconnected.', 'buildwire' ) ),
			'undone'       => array( 'ok', __( 'Change undone. The undo is in the log too, so you can reverse it.', 'buildwire' ) ),
			'undo_error'   => array( 'warn', __( 'That change couldn\'t be undone. Its snapshot may have expired.', 'buildwire' ) ),
			'redone'       => array( 'ok', __( 'Change redone. The redo is in the log too, so you can undo it again.', 'buildwire' ) ),
			'redo_error'   => array( 'warn', __( 'That change couldn\'t be redone.', 'buildwire' ) ),
			'note_hidden'  => array( 'ok', __( 'Hidden. It won\'t show again for your account.', 'buildwire' ) ),
			'font_removed' => array( 'ok', __( 'Font removed. Pages that used it now show their fallback font.', 'buildwire' ) ),
			'plugin_active' => array( 'ok', __( 'Plugin activated. BuildWire picks it up straight away.', 'buildwire' ) ),
			'rechecked'     => array( 'ok', __( 'Site check ran again. Results are below.', 'buildwire' ) ),
			'tools_saved'   => array( 'ok', __( 'Tools saved. AI clients get the new list on their next connection.', 'buildwire' ) ),
			'log_purged'    => array( 'ok', __( 'Request log emptied.', 'buildwire' ) ),
			'plugin_error'  => array( 'warn', __( 'That plugin couldn\'t be activated. Open the Plugins screen to see why.', 'buildwire' ) ),
			'adapter_ready'           => array( 'ok', __( 'MCP Adapter is installed and active. Next, create a key or connect Claude.ai or ChatGPT.', 'buildwire' ) ),
			'adapter_install_failed'  => array( 'warn', __( 'WordPress could not download the MCP Adapter. Try again, or install it from Plugins, Add New.', 'buildwire' ) ),
			'adapter_activate_failed' => array( 'warn', __( 'The MCP Adapter was installed but could not be activated. Activate it on the Plugins screen.', 'buildwire' ) ),
			'adapter_file_mods_off'   => array( 'warn', __( 'This site does not allow installing plugins from the dashboard. Ask your host to install the MCP Adapter plugin.', 'buildwire' ) ),
			'adapter_no_permission'   => array( 'warn', __( 'Only a site administrator can install plugins. Ask them to install and activate the MCP Adapter plugin.', 'buildwire' ) ),
		);
		if ( in_array( $code, array( 'undo_error', 'redo_error' ), true ) ) {
			$reason = get_transient( 'buildwire_undo_error_' . get_current_user_id() );
			if ( is_string( $reason ) && '' !== $reason ) {
				delete_transient( 'buildwire_undo_error_' . get_current_user_id() );
				$messages[ $code ][1] = $reason;
			}
		}
		if ( isset( $messages[ $code ] ) ) {
			echo '<div class="bw-toast bw-toast--' . esc_attr( $messages[ $code ][0] ) . '" role="status">' . wp_kses_post( self::icon( 'ok' === $messages[ $code ][0] ? 'yes-alt' : 'warning' ) ) . esc_html( $messages[ $code ][1] ) . '</div>';
		}
	}

	/**
	 * Copyable code block.
	 *
	 * @param string $label Label.
	 * @param string $code  Code.
	 * @param string $id    Optional id.
	 */
	private static function code( $label, $code, $id = '' ) {
		echo '<div class="bw-code"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><div class="bw-code__head"><span class="bw-mono">' . esc_html( $label ) . '</span><button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></div><pre><code>' . esc_html( $code ) . '</code></pre></div>';
	}

	/**
	 * Opens one step of the connect guide. The caller closes it with two divs.
	 *
	 * @param int    $n     Step number.
	 * @param bool   $done  Finished.
	 * @param string $title Title.
	 * @param string $help  Help line.
	 */
	private static function step_open( $n, $done, $title, $help ) {
		echo '<div class="bw-step' . ( $done ? ' is-done' : '' ) . '"><span class="bw-step__n" aria-hidden="true">' . ( $done ? wp_kses_post( self::icon( 'yes' ) ) : esc_html( (string) $n ) ) . '</span><div class="bw-step__body"><h3>' . esc_html( $title ) . ( $done ? ' <span class="bw-tag bw-tag--ok">' . esc_html__( 'Done', 'buildwire' ) . '</span>' : '' ) . '</h3><p class="bw-muted">' . esc_html( $help ) . '</p>';
	}

	/**
	 * Connect tab.
	 */
	private static function render_connect() {
		$endpoint = BuildWire_Server::endpoint();
		$secret   = get_transient( 'buildwire_new_key_' . get_current_user_id() );
		if ( $secret ) {
			delete_transient( 'buildwire_new_key_' . get_current_user_id() );
		}
		$key_text  = $secret ? $secret : 'YOUR_BUILDWIRE_KEY';
		$keys      = BuildWire_Auth::keys();
		$has_key   = ! empty( $keys );
		$connected = (bool) array_filter( wp_list_pluck( $keys, 'last_used' ) );
		$built     = BuildWire_History::count() > 0;
		$adapter   = BuildWire_Server::adapter_active();
		$builders  = array();
		foreach ( self::companions() as $slug => $plugin ) {
			if ( 'builder' === $plugin[2] ) {
				$builders[ $slug ] = self::plugin_state( $plugin[0] );
			}
		}
		$done      = (int) $adapter + 1 + (int) $has_key + (int) $connected + (int) $built;

		echo '<div class="bw-grid">';
		echo '<div class="bw-col">';
		echo '<section class="bw-card bw-guide"><div class="bw-card__head"><div><h2>' . esc_html__( 'Connect an AI client', 'buildwire' ) . '</h2><p class="bw-muted">' . esc_html__( 'Five steps, about two minutes.', 'buildwire' ) . '</p></div><div class="bw-progress"><span class="bw-progress__bar" aria-hidden="true"><i style="width:' . esc_attr( (string) round( $done / 5 * 100 ) ) . '%"></i></span><span class="bw-mono">' . esc_html( sprintf( /* translators: %d: steps done. */ __( '%d of 5 done', 'buildwire' ), $done ) ) . '</span></div></div>';

		$host = self::adapter_host();
		if ( $host ) {
			/* translators: %s: plugin name, for example Elementor. */
			$help = sprintf( __( 'Working: %s ships its own copy of the MCP Adapter. Activate the standalone plugin too, so BuildWire keeps working if you switch that plugin off.', 'buildwire' ), $host );
		} elseif ( $adapter ) {
			/* translators: %s: version. */
			$help = sprintf( __( 'MCP Adapter %s is active. It is the official WordPress plugin that lets AI clients talk to your site.', 'buildwire' ), BuildWire_Server::adapter_version() );
		} else {
			$help = __( 'BuildWire needs the free, official MCP Adapter plugin from WordPress.org to talk to AI clients. One click installs and activates it.', 'buildwire' );
		}
		self::step_open( 1, $adapter, __( 'Install the MCP Adapter', 'buildwire' ), $help );
		if ( $host ) {
			echo '<div class="bw-actions">' . wp_kses_post( self::plugin_button( 'mcp-adapter', 'MCP Adapter', 'ghost' ) ) . '</div>';
		} elseif ( ! $adapter ) {
			$button = self::plugin_button( 'mcp-adapter', 'MCP Adapter' );
			echo '<div class="bw-actions">' . ( $button ? wp_kses_post( $button ) : '<p class="bw-warn">' . esc_html__( 'Ask a site administrator to install and activate the MCP Adapter plugin.', 'buildwire' ) . '</p>' ) . '</div>';
		}
		echo '</div></div>';

		self::step_open( 2, true, __( 'Pick your page builder', 'buildwire' ), __( 'The block editor works out of the box. Add Elementor, Kadence Blocks or GenerateBlocks if you build with them.', 'buildwire' ) );
		echo '<div class="bw-builders">';
		echo '<div class="bw-builder is-active"><strong>' . esc_html__( 'Block editor', 'buildwire' ) . '</strong><span class="bw-tag bw-tag--ok">' . esc_html__( 'Built in', 'buildwire' ) . '</span></div>';
		$labels = array(
			'active'    => array( 'ok', __( 'Active', 'buildwire' ) ),
			'installed' => array( 'draft', __( 'Installed, not active', 'buildwire' ) ),
			'missing'   => array( '', __( 'Not installed', 'buildwire' ) ),
		);
		foreach ( $builders as $slug => $state ) {
			$name = self::companions()[ $slug ][1];
			echo '<div class="bw-builder' . ( 'active' === $state ? ' is-active' : '' ) . '"><strong>' . esc_html( $name ) . '</strong><span class="bw-tag' . ( $labels[ $state ][0] ? ' bw-tag--' . esc_attr( $labels[ $state ][0] ) : '' ) . '">' . esc_html( $labels[ $state ][1] ) . '</span>' . ( 'active' === $state ? '' : wp_kses_post( self::plugin_button( $slug, $name, 'ghost' ) ) ) . '</div>';
		}
		echo '</div></div></div>';

		self::step_open( 3, $has_key && ! $secret, __( 'Create a connection key', 'buildwire' ), $has_key ? __( 'You have a key already. Create one more for each extra AI client.', 'buildwire' ) : __( 'One key per AI client. Pick how much it may do.', 'buildwire' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-form">';
		wp_nonce_field( 'buildwire_create_key' );
		echo '<input type="hidden" name="action" value="buildwire_create_key" />';
		echo '<label class="bw-field"><span>' . esc_html__( 'Name', 'buildwire' ) . '</span><input name="key_name" type="text" placeholder="' . esc_attr__( 'Claude on my laptop', 'buildwire' ) . '" required /></label>';
		echo '<fieldset class="bw-field"><legend>' . esc_html__( 'Permission', 'buildwire' ) . '</legend><div class="bw-choices">';
		foreach ( BuildWire_Auth::grantable_profiles() as $slug => $profile ) {
			if ( 'admin' === $slug ) {
				continue;
			}
			echo '<label class="bw-choice"><input type="radio" name="key_profile" value="' . esc_attr( $slug ) . '"' . checked( 'draft', $slug, false ) . ' /><span><strong>' . esc_html( $profile['label'] ) . ( 'draft' === $slug ? ' <span class="bw-tag bw-tag--accent">' . esc_html__( 'Recommended', 'buildwire' ) . '</span>' : '' ) . '</strong><em>' . esc_html( $profile['help'] ) . '</em></span></label>';
		}
		self::render_admin_choice();
		echo '</div></fieldset>';
		echo '<div class="bw-row"><label class="bw-field"><span>' . esc_html__( 'Limit to page ids (optional)', 'buildwire' ) . '</span><input name="key_pages" type="text" placeholder="12, 48" /></label></div>';
		echo '<button type="submit" class="bw-btn bw-btn--primary">' . wp_kses_post( self::icon( 'admin-network' ) ) . esc_html__( 'Create key', 'buildwire' ) . '</button>';
		echo '</form></div></div>';

		self::step_open( 4, $connected, __( 'Connect your AI client', 'buildwire' ), $secret ? __( 'Your key is filled in below. Copy it now: it won\'t be shown again.', 'buildwire' ) : ( $has_key ? __( 'Replace YOUR_BUILDWIRE_KEY with the key you saved when you created it.', 'buildwire' ) : __( 'Create a key first. It replaces YOUR_BUILDWIRE_KEY in these snippets.', 'buildwire' ) ) );
		if ( $secret ) {
			self::code( __( 'Your new key', 'buildwire' ), $secret );
		}
		BuildWire_Clients::render( $key_text );
		echo '<div class="bw-live" data-bw-live="1"><span class="bw-live__dot" aria-hidden="true"></span><span class="bw-live__text">' . esc_html__( 'Waiting for the first call from your AI app...', 'buildwire' ) . '</span></div>';
		echo '</div></div>';

		self::step_open( 5, $built, __( 'Try a first prompt', 'buildwire' ), __( 'Paste one into your AI client.', 'buildwire' ) );
		echo '<ul class="bw-prompts">';
		foreach ( array(
			__( 'Use buildwire to read my design tokens, then build a draft home page for my business and give me the share link.', 'buildwire' ),
			__( 'Use buildwire to build a draft services page with a hero, three service cards and a contact section. Inspect it and fix every warning.', 'buildwire' ),
			__( 'Use buildwire to make the hero on page [id] full width, with a 64px heading, and undo it if I say so.', 'buildwire' ),
			__( 'Use buildwire to write a draft blog post about [topic] with headings, a category, tags and an openly licensed featured image, then suggest internal links to my other pages.', 'buildwire' ),
		) as $prompt ) {
			echo '<li class="bw-code bw-prompt">' . wp_kses_post( self::icon( 'format-chat' ) ) . '<code>' . esc_html( $prompt ) . '</code>' . wp_kses_post( self::open_in( $prompt ) ) . '<button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></li>';
		}
		echo '</ul></div></div>';
		echo '</section>';
		echo '</div>';

		echo '<aside class="bw-col bw-col--side">';
		$server_error = get_option( 'buildwire_server_error' );
		$live         = BuildWire_Server::adapter_active() && ! $server_error;
		echo '<section class="bw-card"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'rest-api' ) ) . esc_html__( 'MCP endpoint', 'buildwire' ) . '</h2>' . wp_kses_post( self::pill( $live ? __( 'Live', 'buildwire' ) : __( 'Off', 'buildwire' ), $live ? 'ok' : 'warn' ) ) . '</div>';
		self::code( 'URL', $endpoint );
		if ( $server_error ) {
			echo '<p class="bw-warn">' . esc_html( $server_error ) . '</p>';
		}
		if ( ! BuildWire_Server::adapter_active() ) {
			echo '<p class="bw-warn">' . esc_html__( 'Off until the MCP Adapter is active. Step 1 has the button.', 'buildwire' ) . '</p>';
		}
		echo '</section>';

		$checks  = self::site_checks();
		$recheck = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_recheck' ), 'buildwire_recheck' );
		$issues  = count( array_filter( wp_list_pluck( $checks, 0 ), static function ( $state ) {
			return 'ok' !== $state;
		} ) );
		echo '<section class="bw-card"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'performance' ) ) . esc_html__( 'Site check', 'buildwire' ) . '</h2>' . wp_kses_post( self::pill( $issues ? sprintf( /* translators: %d: issues. */ _n( '%d to look at', '%d to look at', $issues, 'buildwire' ), $issues ) : __( 'All good', 'buildwire' ), $issues ? 'warn' : 'ok' ) ) . '</div><ul class="bw-checks">';
		foreach ( $checks as $row ) {
			echo '<li class="is-' . esc_attr( $row[0] ) . '">' . wp_kses_post( self::icon( 'ok' === $row[0] ? 'yes-alt' : ( 'warn' === $row[0] ? 'warning' : 'dismiss' ) ) ) . '<div><strong>' . esc_html( $row[1] ) . '</strong><span>' . esc_html( $row[2] ) . '</span></div></li>';
		}
		echo '</ul><a class="bw-btn bw-btn--ghost bw-recheck" href="' . esc_url( $recheck ) . '">' . esc_html__( 'Check again', 'buildwire' ) . '</a>';
		$report = array( 'BuildWire ' . BUILDWIRE_VERSION . ' site check for ' . home_url(), 'WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', MCP Adapter ' . ( BuildWire_Server::adapter_active() ? BuildWire_Server::adapter_version() : 'missing' ), 'MCP endpoint: ' . BuildWire_Server::endpoint(), '' );
		foreach ( $checks as $row ) {
			$report[] = strtoupper( $row[0] ) . ' - ' . $row[1] . ': ' . $row[2];
		}
		$report[] = '';
		$report[] = 'Please make sure /wp-json/buildwire/mcp and /.well-known/oauth-* are not blocked, cached or redirected, and that the Authorization header reaches PHP.';
		if ( version_compare( PHP_VERSION, '8.4', '<' ) ) {
			self::tip( 'compatwise', __( 'Your host will move this site to a newer PHP version. Check that your plugins and themes are ready with Compatwise.', 'buildwire' ) );
		}
		echo '<details class="bw-report"><summary>' . esc_html__( 'Copy a report for your host', 'buildwire' ) . '</summary>';
		self::code( __( 'Report', 'buildwire' ), implode( "\n", $report ) );
		echo '</details></section>';

		echo '<section class="bw-card"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'admin-network' ) ) . esc_html__( 'Keys', 'buildwire' ) . '</h2><span class="bw-count">' . esc_html( (string) count( $keys ) ) . '</span></div>';
		if ( ! $keys ) {
			echo '<p class="bw-muted">' . esc_html__( 'No keys yet. Create one to connect a client.', 'buildwire' ) . '</p>';
		} else {
			$profiles = BuildWire_Auth::profiles();
			echo '<ul class="bw-list">';
			foreach ( $keys as $key ) {
				$user   = get_userdata( $key['user_id'] );
				$revoke = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'buildwire_revoke_key',
							'key'    => $key['id'],
						),
						admin_url( 'admin-post.php' )
					),
					'buildwire_revoke_key'
				);
				$meta   = ( $user ? $user->user_login : '?' ) . ' · ' . ( $key['last_used'] ? sprintf( /* translators: %s: time. */ __( 'used %s ago', 'buildwire' ), human_time_diff( $key['last_used'] ) ) : __( 'never used', 'buildwire' ) );
				$label  = isset( $profiles[ $key['profile'] ] ) ? $profiles[ $key['profile'] ]['label'] : $key['profile'];
				echo '<li class="bw-keyrow"><span class="bw-avatar" aria-hidden="true">' . esc_html( strtoupper( substr( (string) $key['name'], 0, 1 ) ) ) . '</span><div><strong>' . esc_html( $key['name'] ) . '</strong><span class="bw-muted"><span class="bw-tag' . ( 'admin' === $key['profile'] ? ' bw-tag--danger' : '' ) . '">' . esc_html( $label ) . '</span> ' . esc_html( $meta ) . ( $key['pages'] ? ' · ' . esc_html__( 'pages', 'buildwire' ) . ' ' . esc_html( implode( ', ', $key['pages'] ) ) : '' ) . '</span></div><a class="bw-btn bw-btn--ghost bw-btn--danger" href="' . esc_url( $revoke ) . '">' . esc_html__( 'Revoke', 'buildwire' ) . '</a>';
				self::render_key_change( $key, $user );
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		echo '<section class="bw-card bw-whatsnew"><h2>' . wp_kses_post( self::icon( 'megaphone' ) ) . esc_html( sprintf( /* translators: %s: version. */ __( "What's new in %s", 'buildwire' ), BUILDWIRE_VERSION ) ) . '</h2><ul class="bw-ticks">';
		foreach ( array(
			array( 'admin-tools', __( '474 tools for your whole site', 'buildwire' ) ),
			array( 'performance', __( 'Compact mode keeps AI context small', 'buildwire' ) ),
			array( 'shield', __( 'Safety screen and read-only mode', 'buildwire' ) ),
			array( 'chart-area', __( 'Logs of every request', 'buildwire' ) ),
		) as $line ) {
			echo '<li>' . wp_kses_post( self::icon( $line[0] ) ) . esc_html( $line[1] ) . '</li>';
		}
		echo '</ul><p class="bw-whatsnew__actions"><button type="button" class="bw-link" data-bw-news-open>' . esc_html__( 'See everything new', 'buildwire' ) . '</button><button type="button" class="bw-link" data-bw-tour-start>' . esc_html__( 'Take the tour', 'buildwire' ) . '</button></p></section>';

		echo '<section class="bw-card bw-card--soft"><h2>' . wp_kses_post( self::icon( 'shield' ) ) . esc_html__( 'How BuildWire keeps you safe', 'buildwire' ) . '</h2><ul class="bw-ticks">';
		foreach ( array(
			array( 'edit-page', __( 'New pages are always drafts', 'buildwire' ) ),
			array( 'undo', __( 'Page changes have one-click undo', 'buildwire' ) ),
			array( 'lock', __( 'Keys carry their own permission', 'buildwire' ) ),
			array( 'dismiss', __( 'Raw HTML, shortcodes and scripts are blocked', 'buildwire' ) ),
		) as $line ) {
			echo '<li>' . wp_kses_post( self::icon( $line[0] ) ) . esc_html( $line[1] ) . '</li>';
		}
		echo '</ul></section>';
		self::render_addon_note();
		self::render_more_plugins();
		echo '</aside></div>';
	}

	/**
	 * Activity tab.
	 */
	private static function render_activity() {
		$paged = max( 1, absint( self::nav_arg( 'paged' ) ) );
		$per   = 30;
		$rows  = BuildWire_History::list_changes(
			array(
				'limit'  => $per,
				'offset' => ( $paged - 1 ) * $per,
			)
		);
		$total = BuildWire_History::count();
		$pages = count( array_unique( wp_list_pluck( BuildWire_History::list_changes( array( 'limit' => 200 ) ), 'post_id' ) ) );
		echo '<div class="bw-stats">';
		foreach ( array(
			array( __( 'Changes recorded', 'buildwire' ), number_format_i18n( $total ), 'chart-bar' ),
			array( __( 'Pages touched', 'buildwire' ), number_format_i18n( $pages ), 'admin-page' ),
			array( __( 'Undo window', 'buildwire' ), sprintf( /* translators: %d: days. */ _n( '%d day', '%d days', BuildWire_History::retention_days(), 'buildwire' ), BuildWire_History::retention_days() ), 'backup' ),
		) as $stat ) {
			echo '<div class="bw-stat">' . wp_kses_post( self::icon( $stat[2] ) ) . '<div><span class="bw-eyebrow">' . esc_html( $stat[0] ) . '</span><strong>' . esc_html( $stat[1] ) . '</strong></div></div>';
		}
		echo '</div>';
		echo '<section class="bw-card"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'backup' ) ) . esc_html__( 'Every AI change, newest first', 'buildwire' ) . '</h2><span class="bw-muted">' . esc_html__( 'Undo restores the page exactly as it was before that change.', 'buildwire' ) . '</span></div>';
		if ( ! $rows ) {
			echo '<div class="bw-empty">' . wp_kses_post( self::icon( 'backup' ) ) . '<p><strong>' . esc_html__( 'Your activity log starts here', 'buildwire' ) . '</strong></p><p class="bw-muted">' . esc_html__( 'Connect a client and ask it to build a draft. Each change shows up here with an undo button.', 'buildwire' ) . '</p></div></section>';
			return;
		}
		$core = array(
			'id'      => '#',
			'when'    => __( 'When', 'buildwire' ),
			'client'  => __( 'Client', 'buildwire' ),
			'change'  => __( 'Change', 'buildwire' ),
			'page'    => __( 'Page', 'buildwire' ),
			'actions' => '',
		);
		/**
		 * Filter the Activity table columns. Add columns as key => heading; fill them with the
		 * buildwire_activity_cell filter. BuildWire's own columns can be removed or reordered.
		 *
		 * @since 1.3.1
		 *
		 * @param array $columns Key => heading (plain text). Keys: id, when, client, change, page, actions.
		 */
		$columns = apply_filters( 'buildwire_activity_columns', $core );
		$columns = is_array( $columns ) && $columns ? $columns : $core;
		echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr>';
		foreach ( $columns as $key => $heading ) {
			echo 'actions' === $key ? '<th><span class="screen-reader-text">' . esc_html__( 'Actions', 'buildwire' ) . '</span></th>' : '<th>' . esc_html( (string) $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$post  = get_post( (int) $row['post_id'] );
			$page  = $post ? '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a><span class="bw-tag bw-tag--' . esc_attr( $post->post_status ) . '">' . esc_html( $post->post_status ) . '</span>' : '<span class="bw-muted">#' . esc_html( $row['post_id'] ) . '</span>';
			$cells = array(
				'id'      => array( 'bw-mono bw-muted', esc_html( $row['id'] ) ),
				'when'    => array( 'bw-nowrap', esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) ),
				'client'  => array( 'bw-nowrap', esc_html( $row['key_name'] ) ),
				'change'  => array( '', esc_html( $row['summary'] ) ),
				'page'    => array( '', $page ),
				'actions' => array( 'bw-right', implode( ' ', self::row_actions( $row ) ) ),
			);
			echo '<tr>';
			foreach ( $columns as $key => $heading ) {
				if ( isset( $cells[ $key ] ) ) {
					echo '<td' . ( '' !== $cells[ $key ][0] ? ' class="' . esc_attr( $cells[ $key ][0] ) . '"' : '' ) . '>' . wp_kses_post( $cells[ $key ][1] ) . '</td>';
					continue;
				}
				/**
				 * Filter the HTML of an add-on column cell in the Activity table.
				 *
				 * @since 1.3.1
				 *
				 * @param string $html   Cell HTML (passed through wp_kses_post).
				 * @param string $column Column key.
				 * @param array  $row    Change row: id, created_at, user_id, key_name, ability, post_id,
				 *                       summary, state, undo_of, undone_by, request_id.
				 */
				echo '<td>' . wp_kses_post( (string) apply_filters( 'buildwire_activity_cell', '', (string) $key, $row ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		$count = (int) ceil( $total / $per );
		if ( $count > 1 ) {
			echo '<div class="bw-pager">' . wp_kses_post(
				paginate_links(
					array(
						'base'      => self::url( 'activity', array( 'paged' => '%#%' ) ),
						'current'   => $paged,
						'total'     => $count,
						'prev_text' => __( 'Newer', 'buildwire' ),
						'next_text' => __( 'Older', 'buildwire' ),
					)
				)
			) . '</div>';
		}
		echo '</section>';
	}

	/**
	 * Undo, Redo or state for one Activity row.
	 *
	 * @param array $row Change row.
	 * @return string[] HTML snippets.
	 */
	private static function row_actions( array $row ) {
		$link = static function ( $action, $label, $class ) use ( $row ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => $action,
						'change' => (int) $row['id'],
					),
					admin_url( 'admin-post.php' )
				),
				$action
			);
			return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		};
		$actions = array();
		$is_undo = 'buildwire/undo' === (string) $row['ability'];
		if ( 'applied' === (string) $row['state'] ) {
			// An applied undo record is reversed with Redo; an applied redo record with Undo.
			if ( $is_undo && BuildWire_History::is_redoable( $row ) ) {
				$actions['redo'] = $link( 'buildwire_redo', __( 'Redo', 'buildwire' ), 'bw-btn bw-btn--ghost' );
			} else {
				$actions['undo'] = $link( 'buildwire_undo', __( 'Undo', 'buildwire' ), 'bw-btn bw-btn--ghost' );
			}
		} elseif ( $is_undo ) {
			$actions['state'] = '<span class="bw-tag bw-tag--muted">' . esc_html__( 'Reversed', 'buildwire' ) . '</span>';
		} else {
			$chain = BuildWire_History::chain( $row );
			if ( 1 === $chain['depth'] % 2 ) {
				$actions['state'] = '<span class="bw-tag bw-tag--muted">' . esc_html__( 'Undone', 'buildwire' ) . '</span>';
				$actions['redo']  = $link( 'buildwire_redo', __( 'Redo', 'buildwire' ), 'bw-link' );
			} else {
				$actions['state'] = '<span class="bw-tag bw-tag--muted">' . esc_html__( 'Redone', 'buildwire' ) . '</span>';
			}
		}
		/**
		 * Filter the actions in an Activity row. Each item is HTML (passed through wp_kses_post).
		 *
		 * @since 1.3.1
		 *
		 * @param array $actions Key => HTML. BuildWire's keys: undo, redo, state.
		 * @param array $row     Change row: id, created_at, user_id, key_name, ability, post_id,
		 *                       summary, state, undo_of, undone_by, request_id.
		 */
		$actions = apply_filters( 'buildwire_activity_row_actions', $actions, $row );
		return is_array( $actions ) ? array_map( 'strval', array_values( $actions ) ) : array();
	}

	/**
	 * First-run wizard: a focused, full-screen setup in four steps. Every screen can be skipped.
	 */
	public static function render_wizard() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		BuildWire_Abilities::names();
		$step    = max( 1, min( 4, (int) self::nav_arg( 'step' ) ) );
		$adapter = BuildWire_Server::adapter_active();
		$secret  = get_transient( 'buildwire_new_key_' . get_current_user_id() );
		if ( $secret && 3 === $step ) {
			delete_transient( 'buildwire_new_key_' . get_current_user_id() );
		}
		$skip  = admin_url( 'admin.php?page=' . self::SLUG );
		$goto  = static function ( $n ) {
			return add_query_arg(
				array(
					'page'   => self::SLUG . '-welcome',
					'step'   => $n,
					'_bwnav' => wp_create_nonce( 'buildwire_nav' ),
				),
				admin_url( 'admin.php' )
			);
		};
		$steps = array(
			1 => __( 'Ready', 'buildwire' ),
			2 => __( 'Your AI app', 'buildwire' ),
			3 => __( 'Connect', 'buildwire' ),
			4 => __( 'Check it works', 'buildwire' ),
		);
		echo '<div class="wrap bw-app bw-wizard"><header class="bw-wizard__top">' . wp_kses_post( self::mark() ) . '<strong>' . esc_html__( 'BuildWire', 'buildwire' ) . '</strong><ol class="bw-wizard__steps">';
		foreach ( $steps as $n => $label ) {
			$inner = '<span>' . esc_html( (string) $n ) . '</span>' . esc_html( $label );
			if ( $n < $step ) {
				// Steps already done stay clickable, so a click on Next by mistake is easy to undo.
				/* translators: %s: step name. */
				$inner = '<a href="' . esc_url( $goto( $n ) ) . '" title="' . esc_attr( sprintf( __( 'Back to: %s', 'buildwire' ), $label ) ) . '">' . $inner . '</a>';
			}
			echo '<li class="' . ( $n === $step ? 'is-current' : ( $n < $step ? 'is-done' : '' ) ) . '"' . ( $n === $step ? ' aria-current="step"' : '' ) . '>' . $inner . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		/* translators: 1: step, 2: total. */
		echo '</ol><a class="bw-wizard__skip" href="' . esc_url( $skip ) . '">' . esc_html__( 'Skip to dashboard', 'buildwire' ) . '</a></header><main class="bw-wizard__body"><p class="bw-eyebrow">' . ( $step > 1 ? '<a class="bw-wizard__back" href="' . esc_url( $goto( $step - 1 ) ) . '">' . esc_html__( 'Back', 'buildwire' ) . '</a>' : '' ) . esc_html( sprintf( __( 'Step %1$d of %2$d', 'buildwire' ), $step, 4 ) ) . '</p>';
		self::notice();

		if ( 1 === $step ) {
			echo '<h1>' . esc_html__( 'Let AI build and manage this site, safely.', 'buildwire' ) . '</h1><p class="bw-lede">' . esc_html__( 'Claude, ChatGPT, Grok Build and other AI apps will work on your site through BuildWire. New pages start as drafts, page changes can be undone, and each app gets only the access you give it.', 'buildwire' ) . '</p><ul class="bw-wizard__checks">';
			echo '<li class="' . ( $adapter ? 'is-ok' : 'is-warn' ) . '">' . wp_kses_post( self::icon( $adapter ? 'yes-alt' : 'warning' ) ) . '<span><strong>' . esc_html__( 'MCP Adapter', 'buildwire' ) . '</strong> ' . esc_html( $adapter ? __( 'Active. It lets AI apps talk to WordPress.', 'buildwire' ) : __( 'Needed. It is the official, free plugin from WordPress.org.', 'buildwire' ) ) . '</span></li>';
			$overview = BuildWire_Site::overview();
			$builder  = isset( $overview['builders']['elementor'] ) ? 'Elementor ' . $overview['builders']['elementor']['version'] : __( 'Block editor', 'buildwire' );
			echo '<li class="is-ok">' . wp_kses_post( self::icon( 'yes-alt' ) ) . '<span><strong>' . esc_html__( 'Page builder', 'buildwire' ) . '</strong> ' . esc_html( $builder ) . '</span></li>';
			/* translators: %d: tools. */
			echo '<li class="is-ok">' . wp_kses_post( self::icon( 'yes-alt' ) ) . '<span><strong>' . esc_html( sprintf( __( '%d tools ready', 'buildwire' ), count( BuildWire_Abilities::names() ) - count( BuildWire_Toolsets::names() ) ) ) . '</strong> ' . esc_html( empty( BuildWire_Gate::safety()['admin_tools'] ) ? __( 'Pages, design, content, media and more. Admin tools stay off until you turn them on.', 'buildwire' ) : __( 'Pages, design, content, media and site admin tools.', 'buildwire' ) ) . '</span></li></ul><div class="bw-wizard__actions">';
			if ( ! $adapter ) {
				$button = self::plugin_button( 'mcp-adapter', 'MCP Adapter' );
				echo $button ? wp_kses_post( $button ) : '<p class="bw-warn">' . esc_html__( 'Ask a site administrator to install the MCP Adapter plugin.', 'buildwire' ) . '</p>';
			} else {
				echo '<a class="bw-btn bw-btn--primary bw-btn--lg" href="' . esc_url( $goto( 2 ) ) . '">' . esc_html__( 'Start', 'buildwire' ) . '</a>';
			}
			echo '</div>';
		} elseif ( 2 === $step ) {
			echo '<h1>' . esc_html__( 'Which AI app will you use?', 'buildwire' ) . '</h1><p class="bw-lede">' . esc_html__( 'Apps marked "Paste a URL" sign in on your site, so you do not need a key. For the others, create a key on the next step.', 'buildwire' ) . '</p>';
			echo '<div class="bw-wizard__apps">';
			foreach ( BuildWire_Clients::all() as $id => $c ) {
				echo '<a class="bw-client-card" href="' . esc_url( add_query_arg( 'client', $id, $goto( 3 ) ) ) . '">' . wp_kses_post( BuildWire_Clients::mark( $id ) ) . '<strong>' . esc_html( $c[0] ) . '</strong><span class="bw-tag' . ( 'oauth' === $c[1] ? ' bw-tag--accent' : '' ) . '">' . esc_html( 'oauth' === $c[1] ? __( 'Paste a URL', 'buildwire' ) : __( 'Needs a key', 'buildwire' ) ) . '</span></a>';
			}
			echo '</div>';
		} elseif ( 3 === $step ) {
			$client = sanitize_key( self::nav_arg( 'client' ) );
			$client = '' !== $client ? $client : (string) get_transient( 'buildwire_wizard_client_' . get_current_user_id() );
			$all    = BuildWire_Clients::all( $secret ? $secret : 'YOUR_BUILDWIRE_KEY' );
			$c      = isset( $all[ $client ] ) ? $all[ $client ] : null;
			echo '<h1>' . esc_html( $c ? sprintf( /* translators: %s: app. */ __( 'Connect %s', 'buildwire' ), $c[0] ) : __( 'Connect your AI app', 'buildwire' ) ) . '</h1>';
			if ( $c && 'oauth' !== $c[1] && ! $secret ) {
				echo '<p class="bw-lede">' . esc_html__( 'Create a key for this app. Build drafts is a safe start: it can create and edit drafts but cannot touch live pages.', 'buildwire' ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-form bw-wizard__key">';
				wp_nonce_field( 'buildwire_create_key' );
				echo '<input type="hidden" name="action" value="buildwire_create_key" /><input type="hidden" name="from_wizard" value="1" /><input type="hidden" name="key_name" value="' . esc_attr( $c[0] ) . '" /><div class="bw-choices">';
				foreach ( BuildWire_Auth::grantable_profiles() as $slug => $profile ) {
					if ( 'admin' === $slug ) {
						continue;
					}
					echo '<label class="bw-choice"><input type="radio" name="key_profile" value="' . esc_attr( $slug ) . '"' . checked( 'draft', $slug, false ) . ' /><span><strong>' . esc_html( $profile['label'] ) . '</strong><em>' . esc_html( $profile['help'] ) . '</em></span></label>';
				}
				self::render_admin_choice();
				echo '</div><button type="submit" class="bw-btn bw-btn--primary bw-btn--lg">' . esc_html__( 'Create key', 'buildwire' ) . '</button></form>';
				set_transient( 'buildwire_wizard_client_' . get_current_user_id(), $client, HOUR_IN_SECONDS );
			} else {
				if ( ! $c ) {
					$client = (string) get_transient( 'buildwire_wizard_client_' . get_current_user_id() );
					$c      = isset( $all[ $client ] ) ? $all[ $client ] : reset( $all );
				}
				if ( $secret ) {
					echo '<p class="bw-warn">' . esc_html__( 'Copy your key now. It is shown only once.', 'buildwire' ) . '</p>';
					echo '<div class="bw-code"><div class="bw-code__head"><span class="bw-mono">' . esc_html__( 'Your key', 'buildwire' ) . '</span><button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></div><pre><code>' . esc_html( $secret ) . '</code></pre></div>';
				}
				echo '<ol class="bw-howto">';
				foreach ( $c[3] as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ol>';
				if ( 'oauth' === $c[1] && BuildWire_Clients::is_local() ) {
					echo '<p class="bw-warn">' . esc_html__( 'This site is on a local address. Cloud apps cannot reach it until it is online or behind a tunnel with an https address.', 'buildwire' ) . '</p>';
				}
				if ( 'oauth' === $c[1] ) {
					self::render_oauth_access( 'wizard', $client );
				}
				echo '<div class="bw-code"><div class="bw-code__head"><span class="bw-mono">' . esc_html( 'oauth' === $c[1] ? __( 'MCP address', 'buildwire' ) : __( 'Config', 'buildwire' ) ) . '</span><button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></div><pre><code>' . esc_html( $c[4] ) . '</code></pre></div>';
				echo '<div class="bw-wizard__actions"><a class="bw-btn bw-btn--primary bw-btn--lg" href="' . esc_url( $goto( 4 ) ) . '">' . esc_html__( 'I have added it', 'buildwire' ) . '</a><a class="bw-btn bw-btn--ghost" href="' . esc_url( $goto( 2 ) ) . '">' . esc_html__( 'Pick another app', 'buildwire' ) . '</a></div>';
			}
		} else {
			echo '<h1>' . esc_html__( 'Check that it works', 'buildwire' ) . '</h1><p class="bw-lede">' . esc_html__( 'Ask your AI app this. The box below turns green as soon as BuildWire gets its first call.', 'buildwire' ) . '</p>';
			$check = __( 'Use buildwire to read my site overview and tell me which page builder this site uses. Do not change anything.', 'buildwire' );
			echo '<div class="bw-code bw-prompt"><code>' . esc_html( $check ) . '</code>' . wp_kses_post( self::open_in( $check ) ) . '<button type="button" class="bw-btn bw-btn--ghost bw-copy">' . esc_html__( 'Copy', 'buildwire' ) . '</button></div>';
			echo '<div class="bw-live bw-live--big" data-bw-live="1" data-bw-since="' . esc_attr( (string) time() ) . '"><span class="bw-live__dot" aria-hidden="true"></span><span class="bw-live__text">' . esc_html__( 'Waiting for the first call from your AI app...', 'buildwire' ) . '</span></div>';
			echo '<div class="bw-wizard__actions"><a class="bw-btn bw-btn--primary bw-btn--lg" href="' . esc_url( $skip . '#bw-tour' ) . '">' . esc_html__( 'Go to the dashboard', 'buildwire' ) . '</a></div>';
		}
		echo '</main><footer class="bw-wizard__foot">' . esc_html__( 'Free and unlimited. No account, no tracking, no cloud relay.', 'buildwire' ) . '</footer></div>';
	}

	/**
	 * Save the Tools screen: tool mode and the on/off switches.
	 */
	public static function save_tools() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_save_tools' );
		BuildWire_Abilities::names();
		$on    = isset( $_POST['tools_on'] ) && is_array( $_POST['tools_on'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tools_on'] ) ) : array();
		$known = array_keys( BuildWire_Gate::all_meta() );
		$off   = array();
		foreach ( $known as $name ) {
			if ( 0 !== strpos( $name, 'buildwire/toolset-' ) && 'buildwire/get-started' !== $name && ! in_array( $name, $on, true ) ) {
				$off[] = $name;
			}
		}
		update_option( BuildWire_Gate::TOOLS_OPTION, $off, false );
		$settings              = self::settings();
		$settings['tool_mode'] = isset( $_POST['tool_mode'] ) && 'direct' === sanitize_key( wp_unslash( $_POST['tool_mode'] ) ) ? 'direct' : 'compact';
		update_option( self::OPTION, $settings );
		self::back( 'tools', 'tools_saved' );
	}

	/**
	 * Empty the request log.
	 */
	public static function purge_log() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_purge_log' );
		BuildWire_Log::purge();
		self::back( 'logs', 'log_purged' );
	}

	/**
	 * Logs tab.
	 */
	private static function render_logs() {
		$periods = array(
			'24h' => array( __( 'Last 24 hours', 'buildwire' ), 24 ),
			'7d'  => array( __( 'Last 7 days', 'buildwire' ), 168 ),
			'30d' => array( __( 'Last 30 days', 'buildwire' ), 720 ),
		);
		$period  = sanitize_key( self::nav_arg( 'period' ) );
		$period  = isset( $periods[ $period ] ) ? $period : '7d';
		$filter  = self::nav_arg( 'ok' );
		$filter  = in_array( $filter, array( '0', '1' ), true ) ? $filter : '';
		$stats   = BuildWire_Log::stats( $periods[ $period ][1] );
		$total   = BuildWire_Log::count();
		$example = 0 === $total;
		if ( $example ) {
			$stats = array(
				'requests' => 412,
				'success'  => 98.8,
				'avg_ms'   => 184,
				'tokens'   => 96400,
				'clients'  => 2,
				'top'      => array(
					array( 'ability' => 'buildwire/build-page', 'calls' => 64 ),
					array( 'ability' => 'buildwire/inspect-page', 'calls' => 51 ),
					array( 'ability' => 'buildwire/elementor-batch-update', 'calls' => 38 ),
				),
				'errors'   => array( array( 'error_code' => 'buildwire_profile', 'calls' => 5 ) ),
			);
		}
		echo '<div class="bw-switch bw-switch--links">';
		foreach ( $periods as $slug => $item ) {
			echo '<a class="bw-switch__btn' . ( $slug === $period ? ' is-active' : '' ) . '" href="' . esc_url( self::url( 'logs', array( 'period' => $slug ) ) ) . '">' . esc_html( $item[0] ) . '</a>';
		}
		echo '</div>';
		if ( $example ) {
			echo '<p class="bw-example-note"><span class="bw-tag bw-tag--accent">' . esc_html__( 'Example', 'buildwire' ) . '</span> ' . esc_html__( 'These are sample numbers so you can see what this screen shows. Connect an AI client and your real numbers replace them.', 'buildwire' ) . '</p>';
		}
		echo '<div class="bw-stats bw-stats--5' . ( $example ? ' is-example' : '' ) . '">';
		foreach ( array(
			array( __( 'Requests', 'buildwire' ), number_format_i18n( $stats['requests'] ), 'chart-bar' ),
			array( __( 'Success rate', 'buildwire' ), number_format_i18n( $stats['success'], 1 ) . '%', 'yes-alt' ),
			array( __( 'Average time', 'buildwire' ), number_format_i18n( $stats['avg_ms'] ) . ' ms', 'clock' ),
			array( __( 'Tokens returned (est.)', 'buildwire' ), number_format_i18n( $stats['tokens'] ), 'editor-code' ),
			array( __( 'Active clients', 'buildwire' ), number_format_i18n( $stats['clients'] ), 'groups' ),
		) as $stat ) {
			echo '<div class="bw-stat">' . wp_kses_post( self::icon( $stat[2] ) ) . '<div><span class="bw-eyebrow">' . esc_html( $stat[0] ) . '</span><strong>' . esc_html( $stat[1] ) . '</strong></div></div>';
		}
		echo '</div>';
		echo '<p class="bw-hint">' . esc_html__( 'Tokens are estimated from the size of the results, at about four bytes per token. They show how much context BuildWire returns, not what your AI provider bills.', 'buildwire' ) . '</p>';

		echo '<div class="bw-grid"><div class="bw-col">';
		echo '<section class="bw-card' . ( $example ? ' is-example' : '' ) . '"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'list-view' ) ) . esc_html__( 'Every request, newest first', 'buildwire' ) . '</h2><div class="bw-switch bw-switch--links bw-switch--small">';
		foreach ( array(
			''  => __( 'All', 'buildwire' ),
			'0' => __( 'Errors', 'buildwire' ),
		) as $value => $label ) {
			echo '<a class="bw-switch__btn' . ( (string) $value === $filter ? ' is-active' : '' ) . '" href="' . esc_url( self::url( 'logs', array( 'period' => $period, 'ok' => (string) $value ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div></div>';
		if ( $example ) {
			echo '<div class="bw-empty">' . wp_kses_post( self::icon( 'chart-area' ) ) . '<p><strong>' . esc_html__( 'No requests yet', 'buildwire' ) . '</strong></p><p class="bw-muted">' . esc_html__( 'Each tool call shows here with its client, time taken and result. Arguments and results are never stored.', 'buildwire' ) . '</p></div></section>';
		} else {
			$paged = max( 1, absint( self::nav_arg( 'paged' ) ) );
			$per   = 50;
			$rows  = BuildWire_Log::rows(
				array(
					'limit'  => $per,
					'offset' => ( $paged - 1 ) * $per,
					'ok'     => $filter,
				)
			);
			echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr><th>' . esc_html__( 'When', 'buildwire' ) . '</th><th>' . esc_html__( 'Client', 'buildwire' ) . '</th><th>' . esc_html__( 'Tool', 'buildwire' ) . '</th><th>' . esc_html__( 'Result', 'buildwire' ) . '</th><th class="bw-right">' . esc_html__( 'Time', 'buildwire' ) . '</th><th class="bw-right">' . esc_html__( 'Size', 'buildwire' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$when   = get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
				$result = $row['ok'] ? '<span class="bw-tag bw-tag--ok">' . esc_html__( 'OK', 'buildwire' ) . '</span>' : '<span class="bw-tag bw-tag--warn">' . esc_html( $row['error_code'] ) . '</span>';
				$tool   = str_replace( 'buildwire/', '', $row['ability'] ) . ( 'execute' !== $row['action'] ? ' · ' . $row['action'] : '' );
				echo '<tr><td class="bw-nowrap">' . esc_html( $when ) . '</td><td class="bw-nowrap">' . esc_html( $row['client'] ? $row['client'] : '-' ) . '</td><td class="bw-mono">' . esc_html( $tool ) . '</td><td>' . wp_kses_post( $result ) . '</td><td class="bw-right bw-mono bw-nowrap">' . esc_html( number_format_i18n( (int) $row['duration_ms'] ) ) . ' ms</td><td class="bw-right bw-mono bw-nowrap">' . esc_html( size_format( (int) $row['bytes_out'] ) ? size_format( (int) $row['bytes_out'] ) : '0 B' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			$count = (int) ceil( BuildWire_Log::count( $filter ) / $per );
			if ( $count > 1 ) {
				echo '<div class="bw-pager">' . wp_kses_post(
					paginate_links(
						array(
							'base'      => self::url( 'logs', array( 'period' => $period, 'ok' => $filter, 'paged' => '%#%' ) ),
							'current'   => $paged,
							'total'     => $count,
							'prev_text' => __( 'Newer', 'buildwire' ),
							'next_text' => __( 'Older', 'buildwire' ),
						)
					)
				) . '</div>';
			}
			echo '</section>';
		}
		echo '</div><aside class="bw-col bw-col--side">';
		self::render_addon_note();
		echo '<section class="bw-card' . ( $example ? ' is-example' : '' ) . '"><h2>' . wp_kses_post( self::icon( 'star-filled' ) ) . esc_html__( 'Most used tools', 'buildwire' ) . '</h2>';
		if ( $stats['top'] ) {
			echo '<ul class="bw-bars">';
			$max = max( 1, (int) $stats['top'][0]['calls'] );
			foreach ( $stats['top'] as $row ) {
				echo '<li><span class="bw-mono">' . esc_html( str_replace( 'buildwire/', '', $row['ability'] ) ) . '</span><span class="bw-bar"><i style="width:' . esc_attr( (string) round( (int) $row['calls'] / $max * 100 ) ) . '%"></i></span><strong>' . esc_html( number_format_i18n( (int) $row['calls'] ) ) . '</strong></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="bw-muted">' . esc_html__( 'Nothing in this period.', 'buildwire' ) . '</p>';
		}
		echo '</section>';
		echo '<section class="bw-card' . ( $example ? ' is-example' : '' ) . '"><h2>' . wp_kses_post( self::icon( 'warning' ) ) . esc_html__( 'Errors', 'buildwire' ) . '</h2>';
		if ( $stats['errors'] ) {
			echo '<ul class="bw-list bw-list--compact">';
			foreach ( $stats['errors'] as $row ) {
				echo '<li><span class="bw-mono">' . esc_html( $row['error_code'] ) . '</span><span class="bw-count">' . esc_html( number_format_i18n( (int) $row['calls'] ) ) . '</span></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="bw-muted">' . esc_html__( 'No errors in this period.', 'buildwire' ) . '</p>';
		}
		echo '</section>';
		$purge = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_purge_log' ), 'buildwire_purge_log' );
		/* translators: %d: days. */
		echo '<section class="bw-card bw-card--soft"><h2>' . wp_kses_post( self::icon( 'privacy' ) ) . esc_html__( 'What is kept', 'buildwire' ) . '</h2><p class="bw-muted">' . esc_html( sprintf( __( 'Tool name, client, time taken, result size and any error code, for %d days (change it in Settings), up to 50,000 rows. Never the arguments or results.', 'buildwire' ), BuildWire_Log::retention_days() ) ) . '</p>';
		if ( ! $example ) {
			echo '<a class="bw-btn bw-btn--ghost bw-btn--danger" href="' . esc_url( $purge ) . '">' . esc_html__( 'Empty the log', 'buildwire' ) . '</a>';
		}
		echo '</section>';
		self::render_more_plugins();
		echo '</aside></div>';
	}

	/**
	 * Tools tab.
	 */
	private static function render_tools() {
		$mode     = BuildWire_Server::mode();
		$risks    = BuildWire_Gate::risks();
		$safety   = BuildWire_Gate::safety();
		$sets     = BuildWire_Toolsets::all();
		$off      = BuildWire_Gate::tools_off();
		$profiles = BuildWire_Auth::profiles();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bw-tools-form">';
		wp_nonce_field( 'buildwire_save_tools' );
		echo '<input type="hidden" name="action" value="buildwire_save_tools" />';
		echo '<section class="bw-card"><div class="bw-card__head"><div><h2>' . wp_kses_post( self::icon( 'admin-tools' ) ) . esc_html__( 'How AI clients see your tools', 'buildwire' ) . '</h2><p class="bw-muted">' . esc_html__( 'Every tool is available in both modes. Compact sends far less to the AI client, so it keeps more room for your conversation.', 'buildwire' ) . '</p></div></div><div class="bw-choices bw-choices--two">';
		foreach ( array(
			'compact' => array( __( 'Compact', 'buildwire' ), __( 'One tool per group. The AI lists a group, reads one tool, then runs it.', 'buildwire' ) ),
			'direct'  => array( __( 'Direct', 'buildwire' ), __( 'Every tool on its own. Simple, but costs more context as the list grows.', 'buildwire' ) ),
		) as $slug => $item ) {
			/* translators: 1: tool count, 2: token estimate. */
			$size = sprintf( __( '%1$d tools · ~%2$s tokens', 'buildwire' ), count( BuildWire_Server::tool_names( $slug ) ), number_format_i18n( BuildWire_Server::tool_tokens( $slug ) ) );
			echo '<label class="bw-choice"><input type="radio" name="tool_mode" value="' . esc_attr( $slug ) . '"' . checked( $mode, $slug, false ) . ' /><span><strong>' . esc_html( $item[0] ) . ( 'compact' === $slug ? ' <span class="bw-tag bw-tag--accent">' . esc_html__( 'Recommended', 'buildwire' ) . '</span>' : '' ) . '</strong><em>' . esc_html( $item[1] ) . '</em><span class="bw-tag">' . esc_html( $size ) . '</span></span></label>';
		}
		echo '</div><p class="bw-hint">' . esc_html__( 'After changing the mode, start a new chat or reconnect the client so it loads the new list.', 'buildwire' ) . '</p></section>';

		echo '<div class="bw-tools-bar"><input type="search" class="bw-tools-search" placeholder="' . esc_attr__( 'Search tools', 'buildwire' ) . '" aria-label="' . esc_attr__( 'Search tools', 'buildwire' ) . '" /><select class="bw-tools-risk" aria-label="' . esc_attr__( 'Filter by risk', 'buildwire' ) . '"><option value="">' . esc_html__( 'Every risk', 'buildwire' ) . '</option>';
		foreach ( $risks as $slug => $risk ) {
			echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $risk['label'] ) . '</option>';
		}
		echo '</select><button type="button" class="bw-btn bw-btn--ghost" data-bw-sets="open">' . esc_html__( 'Expand all', 'buildwire' ) . '</button><button type="button" class="bw-btn bw-btn--ghost" data-bw-sets="close">' . esc_html__( 'Collapse all', 'buildwire' ) . '</button><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save tools', 'buildwire' ) . '</button></div>';

		/**
		 * Group toolsets under headings on the Tools screen, for example an add-on's own toolsets.
		 * Toolsets in no group are listed first, as before.
		 *
		 * @since 1.3.1
		 *
		 * @param array $groups Slug => array( 'label' => heading, 'description' => optional line,
		 *                      'badge' => optional short tag, 'sets' => toolset slugs in order ).
		 * @param array $sets   Every toolset: slug => array( label, description ).
		 */
		$groups  = apply_filters( 'buildwire_tools_groups', array(), $sets );
		$grouped = array();
		$plan    = array( array( null, array() ) );
		foreach ( is_array( $groups ) ? $groups : array() as $group ) {
			if ( ! is_array( $group ) || empty( $group['label'] ) || empty( $group['sets'] ) || ! is_array( $group['sets'] ) ) {
				continue;
			}
			$mine = array();
			foreach ( $group['sets'] as $set ) {
				$set = (string) $set;
				if ( isset( $sets[ $set ] ) && ! isset( $grouped[ $set ] ) ) {
					$grouped[ $set ] = true;
					$mine[]          = $set;
				}
			}
			if ( $mine ) {
				$plan[] = array( $group, $mine );
			}
		}
		foreach ( array_keys( $sets ) as $set ) {
			if ( ! isset( $grouped[ $set ] ) ) {
				$plan[0][1][] = $set;
			}
		}
		foreach ( $plan as $part ) {
			if ( $part[0] ) {
				echo '<div class="bw-tools-group"><h2>' . esc_html( (string) $part[0]['label'] ) . ( ! empty( $part[0]['badge'] ) ? ' <span class="bw-tag bw-tag--accent">' . esc_html( (string) $part[0]['badge'] ) . '</span>' : '' ) . '</h2>' . ( ! empty( $part[0]['description'] ) ? '<p class="bw-muted">' . esc_html( (string) $part[0]['description'] ) . '</p>' : '' ) . '</div>';
			}
			foreach ( $part[1] as $set ) {
				self::render_toolset( $set, $sets[ $set ], $off, $safety, $risks, $profiles );
			}
		}
		$native = BuildWire_Toolsets::elementor_native();
		if ( $native ) {
			echo '<section class="bw-card bw-card--soft"><h2>' . esc_html__( 'Elementor\'s own tools', 'buildwire' ) . ' <span class="bw-count">' . esc_html( (string) count( $native ) ) . '</span></h2><p class="bw-muted">' . esc_html__( 'Elementor registers these itself. In compact mode the Elementor toolset lists them too, behind BuildWire\'s key levels and read-only mode. Manage them in Elementor, MCP.', 'buildwire' ) . '</p></section>';
		}
		echo '<div class="bw-tools-bar bw-tools-bar--end"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save tools', 'buildwire' ) . '</button></div>';
		echo '</form>';
	}

	/**
	 * One toolset card on the Tools screen.
	 *
	 * @param string $set      Toolset slug.
	 * @param array  $info     Label and description.
	 * @param array  $off      Tools switched off.
	 * @param array  $safety   Safety settings.
	 * @param array  $risks    Risk levels.
	 * @param array  $profiles Key levels.
	 */
	private static function render_toolset( $set, $info, array $off, array $safety, array $risks, array $profiles ) {
		$members = BuildWire_Toolsets::members( $set, false );
		if ( ! $members ) {
			return;
		}
		$on = count( array_diff( $members, $off ) );
		echo '<section class="bw-card bw-toolset is-collapsed" data-set="' . esc_attr( $set ) . '"><div class="bw-card__head"><div><h2><button type="button" class="bw-toolset__toggle" aria-expanded="false" aria-controls="bw-set-' . esc_attr( $set ) . '"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>' . esc_html( $info[0] ) . '</button> <span class="bw-count">' . esc_html( sprintf( /* translators: 1: tools on, 2: tools in group. */ __( '%1$d / %2$d on', 'buildwire' ), $on, count( $members ) ) ) . '</span></h2><p class="bw-muted">' . esc_html( $info[1] ) . '</p></div><div class="bw-actions"><button type="button" class="bw-btn bw-btn--ghost bw-set-all" data-on="1">' . esc_html__( 'All on', 'buildwire' ) . '</button><button type="button" class="bw-btn bw-btn--ghost bw-set-all" data-on="0">' . esc_html__( 'All off', 'buildwire' ) . '</button></div></div><ul class="bw-tool-list" id="bw-set-' . esc_attr( $set ) . '">';
		foreach ( $members as $name ) {
			$ability = wp_get_ability( $name );
			$meta    = BuildWire_Gate::meta( $name );
			$locked  = 'buildwire/get-started' === $name;
			$note    = ( 'admin' === $meta['risk'] && empty( $safety['admin_tools'] ) ) ? __( 'Needs admin tools on (Safety)', 'buildwire' ) : '';
			echo '<li data-risk="' . esc_attr( $meta['risk'] ) . '" data-text="' . esc_attr( strtolower( $name . ' ' . ( $ability ? $ability->get_label() . ' ' . $ability->get_description() : '' ) ) ) . '"><label class="bw-toggle bw-toggle--row"><input type="checkbox" name="tools_on[]" value="' . esc_attr( $name ) . '"' . checked( ! in_array( $name, $off, true ), true, false ) . disabled( $locked, true, false ) . ' />' . ( $locked ? '<input type="hidden" name="tools_on[]" value="' . esc_attr( $name ) . '" />' : '' ) . '<span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html( $ability ? $ability->get_label() : $name ) . '</strong><em class="bw-mono">' . esc_html( $name ) . '</em></span></label><span class="bw-risk bw-risk--' . esc_attr( $meta['risk'] ) . '" title="' . esc_attr( sprintf( /* translators: %s: key permission level. */ __( 'Needs a "%s" key', 'buildwire' ), $profiles[ $risks[ $meta['risk'] ]['profile'] ]['label'] ) ) . '">' . esc_html( $risks[ $meta['risk'] ]['label'] ) . '</span>' . ( $note ? '<span class="bw-muted bw-small">' . esc_html( $note ) . '</span>' : '' ) . '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Safety tab.
	 */
	private static function render_safety() {
		$safety   = BuildWire_Gate::safety();
		$name     = BuildWire_Gate::SAFETY_OPTION;
		$profiles = BuildWire_Auth::profiles();
		echo '<div class="bw-grid"><div class="bw-col">';
		echo '<section class="bw-card"><h2>' . wp_kses_post( self::icon( 'shield' ) ) . esc_html__( 'What AI clients may do on this site', 'buildwire' ) . '</h2><form method="post" action="options.php" class="bw-form">';
		settings_fields( 'buildwire_safety' );
		echo '<label class="bw-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '[read_only]" value="1"' . checked( 1, (int) $safety['read_only'], false ) . ' /><span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Read-only mode', 'buildwire' ) . '</strong><em>' . esc_html__( 'Every client, with every key, can look but not change anything. Use it while you test, or when you are away.', 'buildwire' ) . '</em></span></label>';
		echo '<label class="bw-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '[admin_tools]" value="1"' . checked( 1, (int) $safety['admin_tools'], false ) . ' /><span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Allow admin tools', 'buildwire' ) . '</strong><em>' . esc_html__( 'Lets "Site admin" keys manage plugins, themes, users, settings, cron, cache, the database and files. Off by default. Only administrators can create those keys.', 'buildwire' ) . '</em></span></label>';
		echo '<button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save safety settings', 'buildwire' ) . '</button></form>';
		if ( username_exists( 'admin' ) ) {
			self::tip( 'smartusername', __( 'This site has a user named "admin", the first name bots guess. SmartUsername renames it safely and keeps its posts.', 'buildwire' ) );
		}
		echo '</section>';
		echo '<section class="bw-card"><h2>' . wp_kses_post( self::icon( 'lock' ) ) . esc_html__( 'Always on', 'buildwire' ) . '</h2><ul class="bw-ticks">';
		foreach ( array(
			array( 'edit-page', __( 'New pages are created as drafts', 'buildwire' ) ),
			array( 'undo', __( 'Page changes have one-click undo', 'buildwire' ) ),
			array( 'warning', __( 'Tools that cannot be undone ask the user first (confirm: true)', 'buildwire' ) ),
			array( 'dismiss', __( 'No raw SQL, no PHP file writes, no code execution', 'buildwire' ) ),
			array( 'wordpress', __( 'Plugins and themes install only from WordPress.org', 'buildwire' ) ),
			array( 'admin-network', __( 'Keys work only for BuildWire, never the rest of the REST API', 'buildwire' ) ),
		) as $line ) {
			echo '<li>' . wp_kses_post( self::icon( $line[0] ) ) . esc_html( $line[1] ) . '</li>';
		}
		echo '</ul></section></div>';
		echo '<aside class="bw-col bw-col--side"><section class="bw-card"><h2>' . wp_kses_post( self::icon( 'admin-network' ) ) . esc_html__( 'Key levels', 'buildwire' ) . '</h2><ul class="bw-levels">';
		foreach ( $profiles as $slug => $profile ) {
			$off = 'admin' === $slug && empty( $safety['admin_tools'] );
			echo '<li class="' . ( $off ? 'is-off' : '' ) . '"><strong>' . esc_html( $profile['label'] ) . ( $off ? ' <span class="bw-tag">' . esc_html__( 'Off', 'buildwire' ) . '</span>' : '' ) . '</strong><span class="bw-muted">' . esc_html( $profile['help'] ) . '</span></li>';
		}
		echo '</ul><p class="bw-hint">' . esc_html__( 'Each key also stays within its WordPress user\'s own permissions.', 'buildwire' ) . '</p></section>';
		self::render_more_plugins();
		echo '</aside></div>';
	}

	/**
	 * Settings tab.
	 */
	private static function render_settings() {
		$s    = self::settings();
		$name = self::OPTION;
		echo '<div class="bw-grid"><div class="bw-col">';
		echo '<section class="bw-card"><h2>' . wp_kses_post( self::icon( 'admin-settings' ) ) . esc_html__( 'Behaviour', 'buildwire' ) . '</h2><form method="post" action="options.php" class="bw-form">';
		settings_fields( 'buildwire_settings' );
		echo '<label class="bw-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '[allow_app_passwords]" value="1"' . checked( 1, (int) $s['allow_app_passwords'], false ) . ' /><span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Allow connections without a BuildWire key', 'buildwire' ) . '</strong><em>' . esc_html__( 'Application Passwords, WP-CLI and other MCP servers can use BuildWire with the full rights of their user.', 'buildwire' ) . '</em></span></label>';
		echo '<label class="bw-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '[allow_oauth]" value="1"' . checked( 1, (int) $s['allow_oauth'], false ) . ' /><span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Allow sign-in with OAuth', 'buildwire' ) . '</strong><em>' . esc_html__( 'Claude.ai and other apps connect with just the endpoint URL. You approve each one on a BuildWire screen, and it gets its own key.', 'buildwire' ) . '</em></span></label>';
		if ( ! BuildWire_Nudges::pro_active() ) {
			echo '<label class="bw-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '[ai_addon_hint]" value="1"' . checked( 1, (int) $s['ai_addon_hint'], false ) . ' /><span class="bw-toggle__ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Let AI apps mention BuildWire Pro', 'buildwire' ) . '</strong><em>' . esc_html__( 'When you ask your AI app for something BuildWire has no tool for, such as WooCommerce or forms, it can tell you the separate add-on covers it. It never mentions it otherwise.', 'buildwire' ) . '</em></span></label>';
		} else {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '[ai_addon_hint]" value="' . esc_attr( $s['ai_addon_hint'] ) . '" />';
		}
		echo '<label class="bw-field"><span>' . esc_html__( 'Keep undo snapshots for (days)', 'buildwire' ) . '</span><input type="number" min="1" max="365" name="' . esc_attr( $name ) . '[retention_days]" value="' . esc_attr( $s['retention_days'] ) . '" class="bw-narrow" /></label>';
		echo '<label class="bw-field"><span>' . esc_html__( 'Keep the request log for (days)', 'buildwire' ) . '</span><input type="number" min="1" max="365" name="' . esc_attr( $name ) . '[log_days]" value="' . esc_attr( $s['log_days'] ) . '" class="bw-narrow" /></label>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[tool_mode]" value="' . esc_attr( $s['tool_mode'] ) . '" />';
		echo '<label class="bw-field"><span>' . esc_html__( 'New pages are built with', 'buildwire' ) . '</span><select name="' . esc_attr( $name ) . '[default_builder]">';
		foreach ( array(
			'auto'      => __( 'Auto: Elementor when active, otherwise blocks (posts always use the block editor)', 'buildwire' ),
			'elementor' => __( 'Elementor', 'buildwire' ),
			'blocks'    => __( 'Block editor', 'buildwire' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $s['default_builder'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label class="bw-field"><span>' . esc_html__( 'Elementor output', 'buildwire' ) . '</span><select name="' . esc_attr( $name ) . '[elementor_format]">';
		foreach ( array(
			'auto'    => __( 'Auto: atomic elements when the site has them on', 'buildwire' ),
			'classic' => __( 'Classic flexbox containers and widgets', 'buildwire' ),
			'atomic'  => __( 'Atomic elements (editor v4)', 'buildwire' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $s['elementor_format'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save settings', 'buildwire' ) . '</button>';
		echo '</form></section>';
		echo '</div>';

		$fonts = BuildWire_Fonts::all();
		echo '<aside class="bw-col bw-col--side">';
		self::render_addon_note();
		echo '<section class="bw-card"><div class="bw-card__head"><h2>' . wp_kses_post( self::icon( 'editor-textcolor' ) ) . esc_html__( 'Self-hosted fonts', 'buildwire' ) . '</h2><span class="bw-count">' . esc_html( (string) count( $fonts ) ) . '</span></div>';
		echo '<p class="bw-muted">' . esc_html__( 'Downloaded once from Google Fonts and served from your uploads folder. Visitors never connect to Google.', 'buildwire' ) . '</p>';
		if ( ! $fonts ) {
			echo '<p class="bw-muted">' . esc_html__( 'None yet. Your AI client adds them with add-font.', 'buildwire' ) . '</p>';
		} else {
			echo '<ul class="bw-list">';
			foreach ( $fonts as $family => $font ) {
				$url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'buildwire_remove_font',
							'family' => rawurlencode( $family ),
						),
						admin_url( 'admin-post.php' )
					),
					'buildwire_remove_font'
				);
				echo '<li><div><strong style="font-family:&quot;' . esc_attr( $family ) . '&quot;">' . esc_html( $family ) . '</strong><span class="bw-muted">' . esc_html( implode( ', ', (array) $font['weights'] ) . ( ! empty( $font['italic'] ) ? ' + italic' : '' ) ) . '</span></div><a class="bw-btn bw-btn--ghost bw-btn--danger" href="' . esc_url( $url ) . '">' . esc_html__( 'Remove', 'buildwire' ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '</section>';
		self::render_more_plugins();
		echo '</aside></div>';
	}

	/**
	 * BuildWire Pro card in the side column of Setup, Activity and Settings. It never shows when
	 * the add-on is active, and "Hide" removes it for good for this user. Nothing is fetched or tracked.
	 */
	private static function render_addon_note() {
		$active = defined( 'BWP_VERSION' ) || in_array( 'buildwire-pro/buildwire-pro.php', (array) get_option( 'active_plugins', array() ), true );
		/**
		 * Filter whether the BuildWire Pro card shows on BuildWire's screens.
		 *
		 * @since 1.3.1
		 *
		 * @param bool $show True unless the add-on is active or the user hid the card.
		 */
		$show = (bool) apply_filters( 'buildwire_show_addon_note', ! $active && current_user_can( 'install_plugins' ) && ! get_user_meta( get_current_user_id(), 'buildwire_hide_addon_note', true ) );
		if ( ! $show ) {
			return;
		}
		$benefits = array(
			array( 'undo', __( 'Undo a whole AI session in one click', 'buildwire' ) ),
			array( 'backup', __( 'Backup before risky changes, daily limits per key', 'buildwire' ) ),
			array( 'cart', __( 'WooCommerce, forms, CRM, courses and memberships', 'buildwire' ) ),
			array( 'shield', __( 'Security scan against WordPress.org checksums', 'buildwire' ) ),
			array( 'groups', __( 'Client approval, reports and white label', 'buildwire' ) ),
		);
		$found = class_exists( 'BuildWire_Nudges' ) ? array_keys( BuildWire_Nudges::context() ) : array();
		$hide  = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_hide_addon_note' ), 'buildwire_hide_addon_note' );
		echo '<section class="bw-card bw-pro-card"><div class="bw-pro-card__head"><span class="bw-pro-card__mark" aria-hidden="true">PRO</span><h2>' . esc_html__( 'BuildWire Pro', 'buildwire' ) . '</h2><span class="bw-tag">' . esc_html__( 'Add-on', 'buildwire' ) . '</span></div>';
		if ( $found ) {
			/* translators: %s: plugin names, e.g. WooCommerce, WPForms. */
			echo '<p class="bw-pro-card__fit">' . esc_html( sprintf( __( 'Works with %s on this site.', 'buildwire' ), implode( ', ', $found ) ) ) . '</p>';
		}
		echo '<ul class="bw-pro-card__list">';
		foreach ( $benefits as $item ) {
			echo '<li><span class="dashicons dashicons-' . esc_attr( $item[0] ) . '" aria-hidden="true"></span>' . esc_html( $item[1] ) . '</li>';
		}
		echo '</ul><a class="bw-btn bw-btn--primary bw-pro-card__cta" href="' . esc_url( class_exists( 'BuildWire_Nudges' ) ? BuildWire_Nudges::PRO_URL : 'https://buildwire.in/pro/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See BuildWire Pro', 'buildwire' ) . '</a>';
		echo '<p class="bw-pro-card__foot"><span>' . esc_html__( 'Separate paid plugin. BuildWire stays free and unlimited.', 'buildwire' ) . '</span><a href="' . esc_url( $hide ) . '">' . esc_html__( 'Hide', 'buildwire' ) . '</a></p></section>';
	}

	/**
	 * Hide the add-on note for this user, for good.
	 */
	public static function hide_addon_note() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_hide_addon_note' );
		update_user_meta( get_current_user_id(), 'buildwire_hide_addon_note', 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url( 'settings' ) );
		exit;
	}

	/**
	 * "More free plugins" card at the bottom of Settings: the author's other plugins on
	 * WordPress.org. Icons ship with BuildWire, nothing is fetched, nothing is tracked, and
	 * "Hide" removes the card for this user.
	 */
	private static function render_more_plugins() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), 'buildwire_hide_more', true ) ) {
			$show = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_hide_more&show=1' ), 'buildwire_hide_more' );
			echo '<p class="bw-more-hidden"><a href="' . esc_url( $show ) . '">' . wp_kses_post( self::icon( 'plus-alt2' ) ) . esc_html__( 'Show more plugins from the developer of BuildWire', 'buildwire' ) . '</a></p>';
			return;
		}
		$plugins = self::more_plugins();
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=buildwire_hide_more' ), 'buildwire_hide_more' );
		echo '<section class="bw-card bw-more"><div class="bw-more__head"><h2>' . wp_kses_post( self::icon( 'admin-plugins' ) ) . esc_html__( 'More free plugins from the developer of BuildWire', 'buildwire' ) . '</h2><a class="bw-more__hide" href="' . esc_url( $hide ) . '">' . esc_html__( 'Hide', 'buildwire' ) . '</a></div><ul class="bw-more__list">';
		foreach ( $plugins as $slug => $p ) {
			$state = self::plugin_state( $p[3] );
			$info  = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=772&height=650' );
			echo '<li><img src="' . esc_url( BUILDWIRE_URL . 'assets/more/' . $slug . '.png' ) . '" alt="" width="44" height="44" loading="lazy" /><div><p class="bw-more__q">' . esc_html( $p[1] ) . '</p><p class="bw-more__a"><strong>' . esc_html( $p[0] ) . '</strong> ' . esc_html( $p[2] ) . '</p>';
			if ( 'active' === $state ) {
				echo '<span class="bw-tag bw-tag--ok">' . esc_html__( 'Active', 'buildwire' ) . '</span>';
			} elseif ( 'installed' === $state ) {
				echo '<span class="bw-tag">' . esc_html__( 'Installed', 'buildwire' ) . '</span>';
			} else {
				echo '<a class="bw-btn bw-btn--ghost thickbox open-plugin-details-modal" href="' . esc_url( $info ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: plugin name. */ __( 'More details about %s', 'buildwire' ), $p[0] ) ) . '">' . esc_html__( 'See details', 'buildwire' ) . '</a>';
			}
			echo '</div></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * A one-line suggestion of one of the developer's plugins, shown only where it solves a
	 * problem the screen just found, never when that plugin is installed or the user hid
	 * these suggestions.
	 *
	 * @param string $slug Plugin slug.
	 * @param string $text Why it helps here.
	 */
	private static function tip( $slug, $text ) {
		$plugins = self::more_plugins();
		if ( ! isset( $plugins[ $slug ] ) || ! current_user_can( 'install_plugins' ) || get_user_meta( get_current_user_id(), 'buildwire_hide_more', true ) || 'missing' !== self::plugin_state( $plugins[ $slug ][3] ) ) {
			return;
		}
		$info = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=772&height=650' );
		echo '<p class="bw-tip"><img src="' . esc_url( BUILDWIRE_URL . 'assets/more/' . $slug . '.png' ) . '" alt="" width="24" height="24" /><span>' . esc_html( $text ) . ' <a class="thickbox open-plugin-details-modal" href="' . esc_url( $info ) . '">' . esc_html( sprintf( /* translators: %s: plugin name. */ __( 'See %s', 'buildwire' ), $plugins[ $slug ][0] ) ) . '</a></span></p>';
	}

	/**
	 * The developer's other free plugins on WordPress.org: slug => name, question, answer, file, longer text.
	 *
	 * @return array
	 */
	private static function more_plugins() {
		return array(
			'compatwise'    => array( 'Compatwise', __( 'Will your plugins break on the next PHP update?', 'buildwire' ), __( 'Find out before your host upgrades PHP. One click checks every plugin and theme.', 'buildwire' ), 'compatwise/compatwise.php', __( 'Hosts move sites to newer PHP versions on their own schedule. Compatwise checks every plugin and theme against PHP 8.4, 8.5 and 8.6 and the latest WordPress, and flags closed, abandoned and outdated plugins, so you can fix things before your site breaks.', 'buildwire' ) ),
			'smartusername' => array( 'SmartUsername', __( 'Is "admin" still your login name?', 'buildwire' ), __( 'Change any username safely, including admin, and hide login names from bots.', 'buildwire' ), 'smartusername/smartusername.php', __( 'Bots guess "admin" and read login names from author pages. SmartUsername renames any user in place, keeps their posts attached, logs every rename and hides login names from the front of your site.', 'buildwire' ) ),
		);
	}

	/**
	 * More plugins page: the developer's other free plugins, with WordPress's own details window.
	 */
	public static function render_more_page() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}
		echo '<div class="wrap bw-app bw-morepage"><h1 class="bw-morepage__title">' . esc_html__( 'More plugins from the developer of BuildWire', 'buildwire' ) . '</h1><p class="bw-muted">' . esc_html__( 'Free on WordPress.org, built with the same care: no account, no tracking.', 'buildwire' ) . '</p><div class="bw-morepage__grid">';
		foreach ( self::more_plugins() as $slug => $p ) {
			$state = self::plugin_state( $p[3] );
			$info  = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=772&height=650' );
			echo '<section class="bw-card bw-morepage__item"><img src="' . esc_url( BUILDWIRE_URL . 'assets/more/' . $slug . '.png' ) . '" alt="" width="64" height="64" /><div><h2>' . esc_html( $p[0] ) . '</h2><p class="bw-more__q">' . esc_html( $p[1] ) . '</p><p class="bw-muted">' . esc_html( $p[4] ) . '</p>';
			if ( 'active' === $state ) {
				echo '<span class="bw-tag bw-tag--ok">' . esc_html__( 'Active', 'buildwire' ) . '</span>';
			} elseif ( 'installed' === $state ) {
				echo '<span class="bw-tag">' . esc_html__( 'Installed', 'buildwire' ) . '</span>';
			} else {
				echo '<a class="bw-btn bw-btn--primary thickbox open-plugin-details-modal" href="' . esc_url( $info ) . '">' . esc_html__( 'See details and install', 'buildwire' ) . '</a>';
			}
			echo '</div></section>';
		}
		echo '</div></div>';
	}

	/**
	 * Hide or show again the "More free plugins" card for this user.
	 */
	public static function hide_more() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildwire' ) );
		}
		check_admin_referer( 'buildwire_hide_more' );
		if ( isset( $_GET['show'] ) ) {
			delete_user_meta( get_current_user_id(), 'buildwire_hide_more' );
		} else {
			update_user_meta( get_current_user_id(), 'buildwire_hide_more', 1 );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
