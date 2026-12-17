# BuildWire for developers

BuildWire's tools are WordPress abilities (`buildwire/*`) served on its own MCP Adapter server at `/wp-json/mcp/buildwire`. This page lists every action and filter BuildWire offers to add-ons, with parameters and a short example. All of them are free to use; none of them is tied to a particular add-on.

Rules that hold for every hook:

* Hooks that decide access can only make BuildWire stricter. A permission filter can refuse a call, never allow one that BuildWire refused; key level filters can lower a level, never raise it.
* Text you return is escaped by BuildWire before it is printed. HTML hooks run through `wp_kses_post()`.
* Hooks marked "since 1.3.1" exist from BuildWire 1.3.1. Check with `defined( 'BUILDWIRE_VERSION' ) && version_compare( BUILDWIRE_VERSION, '1.3.1', '>=' )` if your add-on supports older versions.

## Change history

Every page change made through `BuildWire_Site::change()` (and every undo or redo) is stored in `{$wpdb->prefix}buildwire_changes` with a snapshot of the page before the change.

### `buildwire_allow_change` (filter, since 1.3.1)

Refuse a change before anything is written. Runs at the start of `BuildWire_Site::change()` and of `BuildWire_History::undo()` (so also for redo).

| Parameter | Type | Description |
|---|---|---|
| `$allowed` | `true\|WP_Error` | Return a `WP_Error` to refuse. Its message reaches the AI client (or the Activity screen for undo and redo). |
| `$context` | `array` | `ability`, `post_id` (0 when a post is about to be created), `summary`, `user_id`, `key_id` (empty without a BuildWire key), `profile` (key level), `request_id`, `undo_of` (change id an undo reverses, else 0). |

When the change comes from a tool call, the refusal is written to the request log with its error code, like any failed call.

```php
add_filter( 'buildwire_allow_change', function ( $allowed, $context ) {
	if ( true === $allowed && $context['post_id'] && get_post_meta( $context['post_id'], '_my_locked', true ) ) {
		return new WP_Error( 'my_locked', 'This page is locked. Ask the site owner to unlock it first.', array( 'status' => 403 ) );
	}
	return $allowed;
}, 10, 2 );
```

### `buildwire_before_change` (action, since 1.3.1)

Fires after `buildwire_allow_change` allowed the change and before it is written. Same `$context` as above.

```php
add_action( 'buildwire_before_change', function ( $context ) {
	if ( 'buildwire/delete-post' === $context['ability'] ) {
		my_backup_post( $context['post_id'] );
	}
} );
```

### `buildwire_change_recorded` (action, since 1.3.1)

Fires right after a change (or an undo or redo record) is stored.

| Parameter | Type | Description |
|---|---|---|
| `$change_id` | `int` | Change id. |
| `$ability` | `string` | Ability name, for example `buildwire/build-page`, or `buildwire/undo` for undo and redo records. |
| `$context` | `array` | The stored row without the snapshot: `id`, `created_at` (UTC), `user_id`, `key_id`, `key_name`, `ability`, `post_id`, `summary`, `state`, `undo_of`, `request_id`. |

```php
add_action( 'buildwire_change_recorded', function ( $change_id, $ability, $context ) {
	my_trail_add( $context['request_id'], $change_id );
}, 10, 3 );
```

### `buildwire_request_id` (filter, since 1.3.1)

The id stored in the `request_id` column. Default: `mcp:<Mcp-Session-Id header>` for MCP calls in a session, otherwise `req:<uuid>`, new for every PHP request. The value is the client's own claim: use it to group changes, and use `key_id` and `user_id` for access decisions. Returned values are limited to 100 characters of `A-Z a-z 0-9 . _ : -`.

```php
add_filter( 'buildwire_request_id', function ( $id ) {
	return defined( 'MY_JOB_ID' ) ? 'job:' . MY_JOB_ID : $id;
} );
```

Read the current value with `BuildWire_History::request_id()`. List the changes of one session with `BuildWire_History::list_changes( array( 'request_id' => $id ) )`.

### `buildwire_snapshot_meta_keys` (filter)

Post meta keys captured in every snapshot and restored on undo.

| Parameter | Type | Description |
|---|---|---|
| `$keys` | `string[]` | Meta keys. |

```php
add_filter( 'buildwire_snapshot_meta_keys', function ( $keys ) {
	$keys[] = '_my_layout_settings';
	return $keys;
} );
```

### Database: `request_id` column (since 1.3.1, database version 3)

The changes table gained `request_id varchar(100) NOT NULL DEFAULT ''` and an index on it. The upgrade runs once through `dbDelta()` when BuildWire loads after the update (`buildwire_db_version` goes from 2 to 3). Rows made before the update keep an empty `request_id`. If the column cannot be added (for example a database user without ALTER rights), BuildWire keeps recording changes without it and tries the upgrade again on the next request. `BuildWire_History::list_changes()` and the `activity-log` tool return `request_id`.

### Undo and redo from PHP

* `BuildWire_History::undo( $change_id )`: restores the page to its state before the change and records the undo.
* `BuildWire_History::redo( $change_id )` (since 1.3.1): accepts the undone change id or the id of its undo record, follows the undo chain and reverses the record now in effect. Returns the same shape as `undo()`, or a `buildwire_redo_unavailable` error when the change is not undone.
* `BuildWire_History::is_redoable( $row )` (since 1.3.1): true for an applied undo record of an ordinary change (reversing it is a redo). An applied undo of an undo record is a redo record, and reversing it is an undo.
* `BuildWire_History::chain( $row )` (since 1.3.1): the applied record at the end of a change's undo chain and the number of steps to it (odd means the change is undone now).

## Permissions

### `buildwire_ability_permission` (filter, since 1.3.1)

Runs in every `buildwire/*` ability's permission callback after BuildWire's own checks passed. It can only refuse: return a `WP_Error`. Any other return value keeps the call allowed. Refusals are logged and their reason reaches the AI client.

| Parameter | Type | Description |
|---|---|---|
| `$allowed` | `true` | Always `true` here. |
| `$name` | `string` | Ability name. |
| `$args` | `array` | Tool input. |

```php
add_filter( 'buildwire_ability_permission', function ( $allowed, $name, $args ) {
	if ( 'buildwire/publish-page' === $name && my_is_freeze_window() ) {
		return new WP_Error( 'my_freeze', 'Publishing is paused until Monday.', array( 'status' => 403 ) );
	}
	return $allowed;
}, 10, 3 );
```

### Getting the real refusal reason (since 1.3.1)

`WP_Ability::execute()` replaces a permission error with a generic `ability_invalid_permissions` error. BuildWire's own MCP paths (direct mode through the MCP Adapter, and the compact toolset tools) already pass the real reason to the AI client. When your add-on runs an ability from PHP:

* `BuildWire_Abilities::run( $name, $input )` checks the permission first and returns the real `WP_Error` when the call is refused, then executes the ability.
* `BuildWire_Abilities::last_refusal( $name )` returns the last permission `WP_Error` of a BuildWire ability in this request, or `null`.

```php
$result = BuildWire_Abilities::run( 'buildwire/update-page', array( 'post_id' => 12, 'title' => 'About us' ) );
if ( is_wp_error( $result ) ) {
	return $result; // For example "This key cannot run this tool. It needs the "Edit live pages" permission level."
}
```

### `buildwire_grantable_profiles` (filter, since 1.3.1)

Key levels the current user may choose, on the Setup screen and the wizard (`admin`) and on the OAuth sign-in screen (`oauth`). It can only remove levels. The Setup screen's key form refuses a level that is not offered.

| Parameter | Type | Description |
|---|---|---|
| `$profiles` | `array` | Slug => `array( label, help, rank )`. Slugs: `read`, `draft`, `edit`, `publisher`, `admin`. |
| `$user_id` | `int` | Current user. |
| `$context` | `string` | `admin` or `oauth`. |

```php
add_filter( 'buildwire_grantable_profiles', function ( $profiles, $user_id ) {
	if ( ! user_can( $user_id, 'publish_pages' ) ) {
		unset( $profiles['publisher'], $profiles['admin'] );
	}
	return $profiles;
}, 10, 2 );
```

### `buildwire_oauth_key_profile` (filter, since 1.3.1)

The key level an OAuth sign-in gets, just before its key is created in the token request. Return a lower level to cap it; a higher or unknown level is ignored.

| Parameter | Type | Description |
|---|---|---|
| `$profile` | `string` | Level the user chose. |
| `$user_id` | `int` | User who approved the app. |
| `$client_id` | `string` | OAuth client id of the app. |

```php
add_filter( 'buildwire_oauth_key_profile', function ( $profile, $user_id ) {
	return user_can( $user_id, 'manage_options' ) ? $profile : 'draft';
}, 10, 2 );
```

### `buildwire_oauth_brand` (filter, since 1.3.1)

Name and icon on the OAuth sign-in and error screens (header icon, "through ...", "Secured by ..."). The site name is always shown as well.

| Parameter | Type | Description |
|---|---|---|
| `$brand` | `array` | `name` (plain text, default `BuildWire`) and `icon` (image URL shown at 48 by 48 pixels). Empty values fall back to the defaults. |

```php
add_filter( 'buildwire_oauth_brand', function ( $brand ) {
	return array( 'name' => 'Acme Studio', 'icon' => plugins_url( 'logo.svg', __FILE__ ) );
} );
```

## Request log

One row per tool call in `{$wpdb->prefix}buildwire_log`: ability, client, outcome, error code, time and size. Arguments and results are never stored.

### `buildwire_log_refusal` (action, since 1.3.1)

Fire it from your own permission wrapper so refusals appear on the Logs screen next to BuildWire's own. Logged once per request, ability and error code. Safe to fire when BuildWire is not active (nothing happens). The same is available as `BuildWire_Log::refused( $ability, $error )`.

| Parameter | Type | Description |
|---|---|---|
| `$ability` | `string` | Ability name. |
| `$error` | `WP_Error\|string` | The refusal, or its error code. |

```php
$refusal = new WP_Error( 'my_limit', 'Daily limit reached.', array( 'status' => 429 ) );
do_action( 'buildwire_log_refusal', $name, $refusal );
return $refusal;
```

### `buildwire_call_logged` (action, since 1.3.1)

Fires after each log row is written.

| Parameter | Type | Description |
|---|---|---|
| `$entry` | `array` | `ability`, `action` (execute, discover or info), `ok`, `error_code`, `duration_ms`, `bytes_out`, `key_id`, `client`, `toolset`, `request_id`. |

```php
add_action( 'buildwire_call_logged', function ( $entry ) {
	if ( $entry['ok'] && $entry['key_id'] ) {
		my_count_call( $entry['key_id'] );
	}
} );
```

## Tools and the MCP server

### `buildwire_register_abilities` (action)

Fires after BuildWire registers its abilities, inside `wp_abilities_api_init`, so add-ons can register more. Use `BuildWire_Abilities::add()` to register a tool with BuildWire's gate (key levels, read-only mode, the Tools switches and logging):

```php
add_action( 'buildwire_register_abilities', function () {
	BuildWire_Abilities::add(
		'my-report',                       // Becomes buildwire/my-report.
		'My report',
		'Describe what the tool does for the AI client.',
		array( 'type' => 'object', 'properties' => array() ),
		'my_report_execute',
		static function () { return true; }, // BuildWire's gate runs first.
		array( 'readonly' => true ),
		array( 'toolset' => 'site', 'risk' => 'read' )
	);
} );
```

### `buildwire_toolsets` (filter)

| Parameter | Type | Description |
|---|---|---|
| `$sets` | `array` | Toolset slug => `array( label, description )`. |

### `buildwire_mcp_tools` (filter)

| Parameter | Type | Description |
|---|---|---|
| `$tools` | `string[]` | Ability names listed as tools on the BuildWire MCP server. |

### `buildwire_blocked_blocks`, `buildwire_elementor_blocked_widgets`, `buildwire_elementor_element_types` (filters)

| Filter | Parameter | Description |
|---|---|---|
| `buildwire_blocked_blocks` | `string[] $blocked` | Block names BuildWire refuses to write (raw HTML, scripts). |
| `buildwire_elementor_blocked_widgets` | `string[] $blocked` | Elementor widgets BuildWire refuses to write. |
| `buildwire_elementor_element_types` | `string[] $types` | Elementor element types accepted in layouts. |

### `buildwire_clients` (filter)

| Parameter | Type | Description |
|---|---|---|
| `$clients` | `array` | AI apps on the Setup screen and in the wizard: slug => `array( name, kind, where, steps, config, link )`. |

## Admin screens

BuildWire's screens are `connect` (Setup, page `buildwire`), `activity`, `logs`, `tools`, `safety` and `settings` (pages `buildwire-<screen>`). Links between them switch in place without a page load; the `buildwire:screen` event fires on `document` after each switch, so scripts can set up the new screen again.

### `buildwire_admin_tabs` (filter, since 1.3.1)

Add a tab to the BuildWire header for a page your add-on registers under the BuildWire menu (`add_submenu_page( 'buildwire', ... )`). BuildWire's own tabs always stay. BuildWire loads its admin styles on your page too.

| Parameter | Type | Description |
|---|---|---|
| `$tabs` | `array` | BuildWire's tabs as slug => `array( label, dashicon )`. Add yours as slug => `array( 'label' => ..., 'icon' => dashicon name without the prefix, 'page' => your submenu slug, 'tag' => optional short text, 'tag_state' => ok\|warn\|off, 'inplace' => true only if your page needs no scripts or styles of its own )`. |

`BuildWire_Admin::tabs()` returns the normalised list; `BuildWire_Admin::url( $slug )` links to any tab.

```php
add_filter( 'buildwire_admin_tabs', function ( $tabs ) {
	$tabs['reports'] = array( 'label' => 'Reports', 'icon' => 'chart-bar', 'page' => 'my-reports', 'tag' => 'New' );
	return $tabs;
} );

function my_reports_page() {
	echo '<div class="wrap bw-app">';
	BuildWire_Admin::render_header( 'reports' ); // Logo, chips and tabs, with Reports active.
	echo '<section class="bw-card"><h2>Reports</h2></section>';
	echo '</div>';
}
```

### `buildwire_admin_after_header` (action, since 1.3.1)

Fires right after the header on every BuildWire screen, and on add-on tabs that call `render_header()`.

| Parameter | Type | Description |
|---|---|---|
| `$screen` | `string` | `connect`, `activity`, `logs`, `tools`, `safety`, `settings` or an add-on tab slug. |

```php
add_action( 'buildwire_admin_after_header', function ( $screen ) {
	if ( 'activity' === $screen ) {
		echo '<p class="bw-muted">Changes from scheduled jobs are listed as "WP-CLI".</p>';
	}
} );
```

### `buildwire_admin_header_chips` (filter, since 1.3.1)

Extra status chips after BuildWire's own in the header (at most 6).

| Parameter | Type | Description |
|---|---|---|
| `$chips` | `array` | List of `array( 'label' => plain text, 'state' => ok\|warn\|off\|live, 'url' => optional link )`. |
| `$screen` | `string` | Active tab slug. |

```php
add_filter( 'buildwire_admin_header_chips', function ( $chips ) {
	$chips[] = array( 'label' => 'Backups: on', 'state' => 'ok', 'url' => admin_url( 'admin.php?page=my-backups' ) );
	return $chips;
} );
```

### `buildwire_admin_logo_badge` (filter, since 1.3.1)

A small image in the corner of the BuildWire logo in the header. The animated logo itself always stays.

| Parameter | Type | Description |
|---|---|---|
| `$badge` | `string` | Image URL (shown at 22 by 22 pixels), or an empty string for none. |
| `$screen` | `string` | Active tab slug. |

### `buildwire_tools_groups` (filter, since 1.3.1)

Group toolsets under headings on the Tools screen. Toolsets in no group are listed first.

| Parameter | Type | Description |
|---|---|---|
| `$groups` | `array` | Slug => `array( 'label' => heading, 'description' => optional, 'badge' => optional short tag, 'sets' => toolset slugs in order )`. |
| `$sets` | `array` | Every toolset: slug => `array( label, description )`. |

```php
add_filter( 'buildwire_tools_groups', function ( $groups, $sets ) {
	$groups['mine'] = array(
		'label' => 'My add-on',
		'badge' => 'Add-on',
		'sets'  => array_values( array_filter( array_keys( $sets ), function ( $s ) { return 0 === strpos( $s, 'my-' ); } ) ),
	);
	return $groups;
}, 10, 2 );
```

### `buildwire_activity_columns` and `buildwire_activity_cell` (filters, since 1.3.1)

| Filter | Parameters | Description |
|---|---|---|
| `buildwire_activity_columns` | `array $columns` | Key => heading. BuildWire's keys: `id`, `when`, `client`, `change`, `page`, `actions`. Add keys, or remove and reorder BuildWire's. |
| `buildwire_activity_cell` | `string $html, string $column, array $row` | HTML for an add-on column (through `wp_kses_post()`). `$row`: `id`, `created_at`, `user_id`, `key_name`, `ability`, `post_id`, `summary`, `state`, `undo_of`, `undone_by`, `request_id`. |

```php
add_filter( 'buildwire_activity_columns', function ( $columns ) {
	return array_slice( $columns, 0, 3, true ) + array( 'session' => 'Session' ) + array_slice( $columns, 3, null, true );
} );
add_filter( 'buildwire_activity_cell', function ( $html, $column, $row ) {
	return 'session' === $column ? esc_html( substr( $row['request_id'], 0, 12 ) ) : $html;
}, 10, 3 );
```

### `buildwire_activity_row_actions` (filter, since 1.3.1)

| Parameter | Type | Description |
|---|---|---|
| `$actions` | `array` | Key => HTML (through `wp_kses_post()`). BuildWire's keys: `undo`, `redo`, `state`. |
| `$row` | `array` | The change row, as above. |

```php
add_filter( 'buildwire_activity_row_actions', function ( $actions, $row ) {
	$actions['details'] = '<a class="bw-link" href="' . esc_url( admin_url( 'admin.php?page=my-change&id=' . (int) $row['id'] ) ) . '">Details</a>';
	return $actions;
}, 10, 2 );
```

### `buildwire_show_addon_note` (filter, since 1.3.1)

Whether the one-line BuildWire Pro note shows on the Settings screen. Default: true unless BuildWire Pro is active, the user cannot install plugins, or the user chose "Don't show again".

| Parameter | Type | Description |
|---|---|---|
| `$show` | `bool` | Show the note. |

```php
add_filter( 'buildwire_show_addon_note', '__return_false' );
```
