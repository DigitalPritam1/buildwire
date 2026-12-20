# Changelog

All notable changes to BuildWire. Releases are published on [WordPress.org](https://wordpress.org/plugins/buildwire/).

## 1.3.1
* New: Redo on the Activity screen. An undone change shows Redo, which puts it back; the redo is recorded too, so it can be undone again.
* New: "Open in Claude" and "Open in ChatGPT" links next to the example prompts. They are plain links that open the app in a new tab with the prompt filled in; nothing is sent by BuildWire.
* New: each change in the history records the MCP session (or request) it came from (`request_id` column, database version 3). Existing history keeps working; older rows have an empty value.
* New: documented hooks for add-ons, listed in [DEVELOPERS.md](DEVELOPERS.md).
* New: `BuildWire_Abilities::run()` and `BuildWire_Abilities::last_refusal()` give add-ons the real reason a tool was refused.
* New: one dismissible line on the Settings screen about the separate BuildWire Pro add-on, hidden when the add-on is active.
* Fixed: HTML parsing no longer switches on or clears libxml's error list (crashed PHP 7.4 WebAssembly builds such as WordPress Playground).
* Changed: an undo or redo refused by an add-on shows the add-on's reason on the Activity screen.

## 1.3.0
* New: 440 new tools, 474 in all, in 24 toolsets: blocks, Elementor, design audits and fixes, media, fonts, content, taxonomies, comments, menus, widgets, search, users, settings, admin screens, plugins, themes, updates, cron, cache, health, database and files.
* New: compact tool mode. AI apps see one tool per toolset and reach every tool through discover, info and execute, which keeps their context small. Sites updating from 1.2 stay in direct mode until you switch.
* New: Site admin key level, the "Allow admin tools" switch (off by default) and read-only mode on the new Safety screen.
* New: Tools screen to switch any tool or toolset off, with its risk level and the context size it costs.
* New: request log with numbers for the last 24 hours, 7 days and 30 days. Arguments and results are never stored.
* New: four-step first-run setup with 16 AI apps, ready-made config for each, and a check that turns green on your app's first call.
* New: a What's new window after the update, a What's new card on the Setup screen, and an 8-step tour of the BuildWire screens (open it any time from the header).
* New: Claude Desktop extension. Download it from BuildWire, Setup, Claude Desktop, double-click to install and paste a key. It runs on your computer, so it works with local sites too, and it talks only to your site.
* New: a More plugins page and a sidebar card with the developer's other free plugins (Compatwise, SmartUsername), plus a short tip only where one of them solves a problem BuildWire found (an older PHP version, a user named admin). Hide them any time; nothing is tracked.
* New: five more site checks (local address, REST API, PHP, scheduled tasks, page cache) and a report to copy for your host.
* Changed: the admin menu and screens are called BuildWire again, with one submenu item per screen: Setup, Activity, Logs, Tools, Safety and Settings.
* Fixed: on block themes, fonts added with add-font replaced the theme's own font presets in theme.json, so pages that use the theme's fonts fell back to the browser default font. The theme's fonts are kept now and BuildWire's fonts are added next to them.
* Security: destructive tools need confirm: true; admin tools are limited to WordPress.org installs, structured database actions and allowed folders.

## 1.2.0
* Changed: new light blue look for the admin screens, the sign-in screen and the plugin icon.
* Changed: BuildWire installs and activates without waiting for the MCP Adapter. Its setup screen installs and activates the adapter from WordPress.org in one click, so a fresh install takes 6 steps instead of 15.
* New: after a single activation from wp-admin, BuildWire opens its setup screen once. Bulk, network and command-line activations are left alone.
* Changed: clear messages when the adapter cannot be installed, for example when the host does not allow installing plugins.

## 1.1.6
* Fixed: blocks-update-text and blocks-batch-text refused text edits on pages made with build-page, because the section styles build-page writes were counted as new inline CSS. Text edits are now checked only for problems they add.
* Fixed: publish-page and the edit tools no longer work on a page in the trash, which could publish it with a "__trashed" slug. Undo still restores a trashed page.
* Tested with WordPress 7.2.

## 1.1.5
* Changed: the plugin name now reads "BuildWire – AI Page Builder MCP Server for Elementor & Block Editor".

## 1.1.4
* Security: block markup with inline style attributes, the style attribute or custom colour attributes is refused; colours and sizes come from presets or from build-page sections. GenerateBlocks styles are limited to a fixed list of validated fields.
* Security: HTML in Elementor settings can no longer carry inline style attributes.
* Security: Elementor elements sent by a client cannot bring their own style objects; atomic elements are styled with the same fixed list of named fields, and styles already on the page are kept only when sent back unchanged.
* Security: settings and block attributes that look like CSS or script (braces, url(), expression(), @import, javascript:) are refused.
* Changed: OAuth app requests are read from the request body and address, and the sign-in decision only after its nonce check.
* Changed: admin notices appear only on the Plugins screen and on BuildWire's own screen.
* Changed: the plugin is published by Pritam Sonone.
* Security: block markup is checked with WordPress's own HTML tag processor; text edits can change visible text only.
* Security: Elementor values that end up in generated CSS must be plain values; custom units and nested custom attributes are refused or removed, and widgets that fetch remote content or run code are not written.
* Security: a BuildWire key signs in to BuildWire routes only, and always acts as the user who created it.
* Security: a key limited to some pages can read, list and see the activity of those pages only.
* Changed: signing in again with the same app replaces its earlier key instead of adding another.
* Security: undo cannot publish a page the key could not publish itself.
* Changed: OAuth token and client registration moved to REST routes; the sign-in screen fetches an app's details only for a signed-in editor.
* Changed: Google Fonts rules are built from checked values; section gradients are stored as values, not CSS.
* Changed: images from other websites are no longer placed on pages; use media library or Openverse images.
* Changed: uninstall also removes BuildWire transients, and works on every site of a network.

## 1.1.3
* Removed: read-reference. BuildWire no longer reads pages or stylesheets from other websites.
* Removed: set-page-css. The AI client can no longer add CSS to a page; pages use native widget and block settings only.
* Changed: upload-media imports Openverse images by id, with the licence recorded automatically, and images already on your site. Other URLs are refused.
* Removed: the option to put a key in the connector URL. Apps that cannot send headers connect with OAuth sign-in.
* Changed: Elementor atomic element updates take named style values (padding, colours, font size and so on) instead of free-form CSS.
* Changed: section gradients take named values (type, angle, colours) instead of CSS text.
* Security: block markup with style tags, scripts or event handlers is refused, and free-form CSS attributes from block plugins are removed. HTML in Elementor settings is cleaned with wp_kses_post.
* Security: admin screen links carry a nonce, and the shared preview token is read as a registered query variable.
* Docs: the privacy section lists every outside service.

## 1.1.1
* Improved: a Read only key now lists only the tools it can run, instead of all 36.
* Docs: connection steps for ChatGPT, Claude.ai, Claude Code, Claude Desktop, Cursor, Windsurf and VS Code, with a guide for each.

## 1.1.0
* New: write-post tool for blog posts and articles in the block editor, with categories, tags, excerpt, featured image and Rank Math or Yoast SEO fields.
* Fix: posts built with build-page now use the block editor by default instead of Elementor.
* New: site check on the setup page (HTTPS, permalinks, endpoint, Authorization header, sign-in addresses) and a live Connected status.
* New: OAuth sign-in for Claude.ai and other MCP apps, with a BuildWire consent screen. Each approval becomes a revocable key. Works on sites installed in a subfolder.
* New: five-step setup screen that checks the MCP Adapter, shows which page builders are active, and installs or activates them in one click.
* New: welcome notice after activation, and a notice on every admin screen while the MCP Adapter is not active.
* New: light admin design, new icon and menu icon.
* New: warnings on every write for unknown Elementor settings, fonts the site cannot load, values Elementor ignores, broken in-page links, block theme template problems and edits made outside BuildWire.
* New: inspect-page, share-preview, read-reference, set-page-css, add-font, search-images, elementor-batch-update and blocks-batch-text.
* New: section presets for header, footer, numbered services, process steps and logos, a split FAQ layout, and exact padding, width, gap, type sizes, colours and fonts per section.
* New: design-tokens reports Elementor and theme layout defaults.
* Improved: widget schemas now include style, hover and responsive controls.
* Improved: element updates return only what changed; get-page can return one element.
* Improved: build-page stops with a clear message when Elementor is requested but not active, instead of falling back.
* Improved: new Elementor pages on block themes use the Canvas template.
* Fixed: an FAQ setting the nested accordion does not use.

## 1.0.0
* First release: 27 abilities for Elementor (classic and atomic) and the block editor (core, Kadence Blocks, GenerateBlocks), design tokens, media, draft-first publishing, undo, activity log and per-key permissions on the official MCP Adapter.
