=== BuildWire – AI Page Builder MCP Server for Elementor & Block Editor ===
Contributors: digitalpritam, readymadewp
Tags: mcp, ai, elementor, page builder, block editor
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free MCP server: Claude, ChatGPT and other AI apps build Elementor and block pages and manage your site. 474 tools, drafts first, undo.

== Description ==

**BuildWire** is a free WordPress MCP server (Model Context Protocol) and AI page builder. It connects Claude, ChatGPT, Grok Build (formerly Cursor) and any other MCP client or AI agent to your WordPress site so they can build and edit real pages in the builder you already use: **Elementor** (classic containers or the new atomic editor) or the **block editor** (core blocks, **Kadence Blocks** or **GenerateBlocks**).

Watch the two-minute demo:

https://www.youtube.com/watch?v=PKTHJ5fCPEE

Watch the two-minute demo:

https://www.youtube.com/watch?v=PKTHJ5fCPEE

[Try BuildWire in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/DigitalPritam1/buildwire/main/.wordpress-org/blueprints/blueprint.json): a temporary WordPress site in your browser with BuildWire from WordPress.org, the MCP Adapter and a sample page built by BuildWire. Source code: [github.com/DigitalPritam1/buildwire](https://github.com/DigitalPritam1/buildwire).

Every page an AI builds is a normal, fully editable page made of native containers, widgets and blocks. No HTML widgets, no shortcodes, no lock-in. Open it in Elementor or the block editor and keep editing by hand.

BuildWire is built on the official WordPress **Abilities API** (WordPress 6.9+) and the official **MCP Adapter** plugin, so it uses the same secure, standard connection layer WordPress itself ships.

= Free and unlimited =

* No action limits, no credits, no account, no cloud relay, no API key to buy. Your site talks to your AI client directly.
* No BuildWire server, no licence check and no tracking. A few tools contact outside services only when your AI client calls them; every one is listed under Privacy and external services.

= 474 tools in 24 toolsets =

BuildWire 1.3.0 is an all-in-one WordPress MCP server. Page building stays its core, and AI apps can now look after the whole site:

* **Pages and page building:** pages (15), blocks (90, including 30 core block helpers, patterns, synced patterns, site editor templates, global styles and navigation), Elementor (70, including widget helpers, templates, the site kit, revisions and page settings), design audits and fixes (26), media (15) and fonts (8).
* **Content:** posts and custom post types (35), categories and tags (12), comments (12), menus (12), widgets (11) and search with internal links (11).
* **Site administration (Site admin keys only):** users and roles (18), settings (15), plugins (12), themes (10), updates (10), cron (16), cache (8), health (18), database (18) and files (20).
* **Compact mode:** an AI app sees one tool per toolset (about 2,500 tokens instead of about 39,000) and drills in with discover, info and execute. Switch to direct mode on the Tools screen if your app prefers a flat list.
* Elementor 4.4+ registers its own abilities; BuildWire lists them in its Elementor toolset behind the same key levels.

= What your AI can do =

* **Write blog posts in the normal editor**: write-post turns the AI's text into plain paragraph, heading, list, quote, code, image and table blocks in the block editor, never a page builder. It sets the excerpt, categories, tags, featured image and the SEO title, description and focus keyword in Rank Math or Yoast.
* **Build a page from sections**: header, hero (centred or split with image), features, numbered services, process steps, pricing, FAQ (stacked or split), testimonials, stats, logos, gallery, image with text, call to action, contact, footer. One call returns a styled, responsive draft. Each section takes exact padding, width, gap, type sizes, letter-spacing, colours, fonts, gradient backgrounds and button style when you need to match a design.
* **Edit precisely**: change one Elementor element by id, or one block by path. Insert, move and remove elements and blocks. Change text inside a block without breaking it.
* **Batch edits**: apply up to 100 element or text changes in one call and one undo step, with short responses that list only what changed.
* **Warnings instead of silent failures**: every write reports settings Elementor will not use, fonts the site cannot load, values Elementor ignores, links to anchors that do not exist, template problems on block themes, and edits made outside BuildWire since its last change.
* **Check its own work**: inspect-page renders the page on the server and reports headings, links, images, fonts and warnings. share-preview creates a time-limited link so the AI client's own browser can screenshot and measure a draft without logging in.
* **Fonts**: add-font downloads a Google Fonts family once and serves it from your site, registered in Elementor and the block editor. Visitors never connect to Google.
* **Licensed images**: search-images finds openly licensed photos on Openverse, and upload-media imports one by its Openverse id, recording the creator, licence and source on the attachment.
* **Complete widget schemas**: every Elementor control, including style, hover and responsive controls, with defaults and options.
* **Match your brand**: BuildWire reads your colours and fonts from the Elementor kit, theme.json, Kadence and GeneratePress, and uses them in every layout. Elementor colours stay linked to your kit globals. It also reports the layout defaults that change spacing: Elementor widget gap, container padding and width, theme content width and block gap.
* **Use your media library**: search your images and use them with alt text, or import openly licensed images from Openverse. BuildWire does not copy images, text or styles from other websites.
* **Manage pages**: list pages, read any page in its builder format, update title, slug, template and featured image, duplicate a page as a draft.

= Safe by design =

* **Draft first**: every new page is a draft. Publishing is a separate tool the AI only uses after you approve the preview link.
* **One-click undo for page changes**: BuildWire snapshots the page before every content change (pages, posts, templates, global styles, the Elementor kit). Undo from the activity log in wp-admin, or ask the AI to undo. Undo is recorded too, so it can be reversed.
* **Activity log**: every AI change, which key made it, and what changed.
* **Per-key permissions**: give each AI client its own key with a profile: Read only, Build drafts, Edit live pages, Full access, or Site admin. Optionally limit a key to specific pages.
* **Admin tools are off by default**: plugins, themes, users, settings, cron, cache, health, database and files need a Site admin key, an administrator, and the "Allow admin tools" switch on the Safety screen.
* **Read-only mode**: one switch lets every AI app look but not change anything.
* **Confirm before anything that cannot be undone**: destructive tools refuse to run without confirm: true, so the AI has to show you the change first.
* **Guard rails for admin tools**: plugins and themes install only from WordPress.org; no raw SQL; files are read and written only inside allowed folders, and PHP files are never written; secrets, keys and licences in options are never shown; nobody can be made an administrator through BuildWire.
* **Request log**: every tool call with its app, time and result (never the arguments or results), with 24-hour, 7-day and 30-day numbers.
* **Tools screen**: switch any tool or whole toolset off.
* **No raw code**: HTML, shortcode and code widgets or blocks, inline CSS, custom CSS, scripts and event handlers are refused, so a prompt cannot add code to your pages. Styling comes from your theme presets or from a fixed list of checked values.
* **Validated output**: Elementor atomic elements are checked with Elementor's own prop parser before saving, and block markup matches what the block editor itself saves, so pages open without "invalid block" warnings.

= Works with =

* Elementor 3.x and 4.x (Free is enough; Pro widgets work when Pro is installed)
* Elementor atomic editor (v4) elements: div block, flexbox, heading, paragraph, button, image
* Block editor with core blocks, Kadence Blocks 3.x, GenerateBlocks 2.x
* Block themes and classic themes, including Kadence, GeneratePress, Astra, Hello Elementor
* ChatGPT (custom MCP server), Claude.ai custom connectors, Claude Code, Claude Desktop, Grok Build, Windsurf, VS Code, and other MCP clients

= Quick start =

1. Install and activate BuildWire. A short setup opens: one click installs the free **MCP Adapter** from WordPress.org, you pick your AI app from 16, get its exact config, and the last step turns green when your app makes its first call.
2. **Claude.ai or ChatGPT:** paste your MCP endpoint as a custom connector (see Connect your AI app below). Sign in to your site, pick a permission and click Allow.
3. **Claude Code, Grok Build and others:** create a key in BuildWire > Setup and copy the ready-made command, for example:
   `claude mcp add --transport http buildwire https://your-site.com/wp-json/buildwire/mcp --header "Authorization: Bearer YOUR_KEY"`
4. The setup page turns green as each step completes, and its site check tests HTTPS, permalinks, the endpoint, the Authorization header and the sign-in addresses.
5. Ask: "Use BuildWire to read my design tokens, then build a draft home page for my bakery and give me the preview link."

= Connect your AI app =

Your MCP endpoint is `https://your-site.com/wp-json/buildwire/mcp`. BuildWire > Setup shows it with copy buttons.

* **ChatGPT:** open Plugins, Add, Add custom MCP server. Paste the endpoint, keep Authentication on OAuth, then sign in to your site and click Allow.
* **Claude.ai:** Settings, Connectors, Add custom connector. Paste the endpoint, click Connect, sign in and click Allow.
* **Claude Code:** `claude mcp add --transport http buildwire https://your-site.com/wp-json/buildwire/mcp --header "Authorization: Bearer YOUR_KEY"`
* **Claude Desktop, Grok Build and Windsurf:** add a server to the app's JSON config that runs `npx mcp-remote` with the endpoint and an `Authorization: Bearer YOUR_KEY` header. BuildWire > Setup gives the exact JSON.
* **VS Code and other clients:** add an HTTP MCP server with the endpoint and the same Authorization header.

Each app gets its own key, so you can see its changes in the activity log and revoke it on its own. A Read only key only lists the tools that read.

= Tools (abilities) =

get-started, site-overview, design-tokens, list-pages, get-page, inspect-page, share-preview, list-media, search-images, upload-media, add-font, write-post, build-page, add-sections, duplicate-page, update-page, publish-page, undo, activity-log, elementor-list-widgets, elementor-widget-schema, elementor-set-layout, elementor-update-element, elementor-batch-update, elementor-insert-element, elementor-remove-element, elementor-move-element, blocks-list-types, blocks-set-content, blocks-update-text, blocks-batch-text, blocks-replace-block, blocks-insert-block, blocks-remove-block.

Version 1.3.0 adds 440 more tools across 24 toolsets; BuildWire > Tools lists every one with its risk level and an on/off switch.

All tools are registered as WordPress abilities in the `buildwire/` namespace, so other MCP servers and Abilities API clients can use them too.

= Privacy and external services =

BuildWire never phones home, has no licence check and does no tracking. It contacts other services only when your AI client calls one of these tools:

* **upload-media** with an Openverse id asks the Openverse API (api.openverse.org) for that image's licence record, then downloads the openly licensed image file from the address Openverse gives, which is the image's original host (for example Flickr or Wikimedia Commons). With a URL, it only accepts images already on your own site; other websites are refused. WordPress sends its standard request headers with the download, which include your site's address.
* **add-font** downloads the requested family from Google Fonts (fonts.googleapis.com and fonts.gstatic.com) once, then serves the files from your own site. No visitor data is sent. Google Fonts terms: https://developers.google.com/fonts/terms, privacy: https://policies.google.com/privacy
* **search-images** sends the search words to Openverse (api.openverse.org), the openly licensed media search run by WordPress.org. Terms: https://docs.openverse.org/terms_of_service.html, privacy: https://wordpress.org/about/privacy/
* **Admin tools** (only with a Site admin key and admin tools switched on): search-wporg-plugins, install-plugin, rollback-plugin, search-wporg-themes and install-theme call the WordPress.org API (api.wordpress.org) and download from downloads.wordpress.org; check-updates, update-plugin, update-theme, update-core and update-translations use WordPress's own update checks; verify-plugin-checksums downloads that plugin's checksum file from downloads.wordpress.org. loopback-test, rest-api-status, wp-cron-status, page-cache-detect and the site check request your own site only. WordPress.org privacy: https://wordpress.org/about/privacy/
* **Claude Desktop extension** (optional download from BuildWire, Setup): a small Node.js bridge that runs on your computer inside Claude Desktop and sends requests only to the site address you enter, with your BuildWire key. It contacts no other service.
* **Open in Claude / Open in ChatGPT** links next to the example prompts are plain links. Only when you click one does your browser open claude.ai or chatgpt.com in a new tab with that example prompt filled in; BuildWire itself sends nothing. Anthropic privacy: https://www.anthropic.com/legal/privacy, OpenAI privacy: https://openai.com/policies/privacy-policy/
* **OAuth sign-in**: when an app identifies itself with a client metadata URL (Claude.ai and ChatGPT do), BuildWire fetches that public document from the address the app gives, at most once a day per app and only after a signed-in editor opens the sign-in screen, to read the app's name and return addresses. The request carries no data about your site or users. Anthropic privacy: https://www.anthropic.com/legal/privacy, OpenAI privacy: https://openai.com/policies/privacy-policy/

BuildWire stores connection key hashes, settings, page snapshots, font files and image credits on your own site. Shared preview links expire and are not indexed. Uninstalling removes BuildWire's data; pages you built stay.

= BuildWire Pro (separate paid add-on) =

BuildWire is complete on its own: every tool, screen and setting described here is free, with no limits and no account. BuildWire Pro is a separate, paid plugin from the same developer that adds more tools on the same connection, such as WooCommerce, forms and CRM, LMS and membership sites, client reports and approval, session undo, backups before risky actions and a security scan. It is not sold or unlocked through this plugin, and nothing in BuildWire is disabled or held back for it. This plugin contains no licensing or payment code and never contacts a licence server; BuildWire Pro handles its own licence and updates through Freemius once you install it. Details: https://buildwire.in/pro/

Where you will see it: a small BuildWire Pro card on the Setup, Logs and Settings screens ("Hide" removes it), and, after you have used BuildWire for a while, at most one short note on the Dashboard and one window on BuildWire's own screens, each shown once and dismissible. Only administrators see them, never more than one a day, and none of them appear once the add-on is active. Your AI app is also told, in one line of its instructions, that the add-on covers WooCommerce, forms, courses, client reports, session undo and backups, so it can mention it when you ask for one of those; it never mentions it otherwise. Turn that off with "Let AI apps mention BuildWire Pro" in Settings. None of this sends anything anywhere.

= For developers =

BuildWire has documented actions and filters for add-ons: change history (buildwire_change_recorded, buildwire_allow_change, buildwire_before_change), permissions (buildwire_ability_permission, buildwire_grantable_profiles, buildwire_oauth_key_profile, buildwire_oauth_brand), the request log (buildwire_log_refusal, buildwire_call_logged) and the admin screens (tabs, header chips, Tools groups, Activity columns and row actions). The full list with parameters and examples: https://github.com/DigitalPritam1/buildwire/blob/main/DEVELOPERS.md

= More free plugins from the same developer =

* [Compatwise](https://wordpress.org/plugins/compatwise/): check whether your plugins and themes will work on the next PHP and WordPress versions before your host upgrades.
* [SmartUsername](https://wordpress.org/plugins/smartusername/): change any username safely, including admin, and hide login names from bots.

== Installation ==

1. In wp-admin go to Plugins > Add New, search for BuildWire, then click Install Now and Activate. The BuildWire setup screen opens.
2. Click "Install and activate MCP Adapter". BuildWire installs the free, official MCP Adapter plugin from WordPress.org and activates it.
3. Connect your AI app: paste the MCP endpoint into Claude.ai or ChatGPT, or create a key for Claude Code, Grok Build and other clients.

Requirements: WordPress 6.9 or newer (for the Abilities API), PHP 7.4 or newer, the MCP Adapter plugin (installed from the setup screen), and HTTPS for remote AI clients.

== Frequently Asked Questions ==

= Why does BuildWire need the MCP Adapter? =

The MCP Adapter is the official WordPress plugin that lets AI clients talk to a site over MCP. BuildWire adds its page-building tools on top of it. BuildWire's setup screen installs and activates the adapter from WordPress.org in one click; until it is active, BuildWire stays switched off and changes nothing.

= Can I install the MCP Adapter myself? =

Yes. Install and activate "MCP Adapter" from Plugins > Add New, and BuildWire uses it straight away. If your host does not allow installing plugins from the dashboard, ask them to install it.

= How do I connect Claude.ai? =

Paste your MCP endpoint into Claude.ai under Settings, Connectors, Add custom connector, and click Connect. BuildWire is its own OAuth sign-in server: you sign in to your site, pick what Claude may do and click Allow, and BuildWire creates a key for it that you can revoke under Keys.

= How do I connect ChatGPT? =

In ChatGPT open Plugins, Add, Add custom MCP server. Enter a name and your MCP endpoint, keep Authentication on OAuth and continue. Sign in to your site, pick a permission and click Allow. BuildWire creates a key named after ChatGPT that you can revoke under Keys. ChatGPT also asks you to approve each action unless you choose Always allow.

= Is my site data sent to a third-party server? =

No. BuildWire has no cloud relay and no account. Your AI app talks straight to your own site, keys are stored hashed in your own database, and the OAuth sign-in runs on your own site. Nothing about your site passes through a BuildWire server, because there isn't one.

= My host strips the Authorization header. What can I do? =

The site check on BuildWire > Setup tests this for you. If the header is stripped, connect with OAuth sign-in, which does not need it, or ask your host to pass the header through to PHP.

= Does it write blog posts in the normal editor? =

Yes. For articles the AI uses write-post, which writes normal paragraphs, headings, lists and images in the standard block editor, and fills in the excerpt, categories, tags and your SEO plugin's title and description. Posts never go to Elementor unless you ask for it.

= Can I connect more than one site or more than one AI app? =

Yes. Install BuildWire on each site and add each one as its own connector. On one site, give each AI app its own key or sign-in, so you can see and revoke each one separately.

= Do I need to know how to code? =

No. You connect once, then ask in plain words. Every page starts as a draft with a preview link, and every change can be undone from the Activity screen.

= Is BuildWire really free? Are there limits? =

Yes. There is no limit on pages, edits or AI actions, and no account.

= Which AI clients work? =

Any client that speaks the Model Context Protocol over HTTP: ChatGPT, Claude.ai custom connectors, Claude Code, Claude Desktop (through mcp-remote), Grok Build, Windsurf, VS Code and other AI agents.

= Does it work without Elementor? =

Yes. Without Elementor, BuildWire builds with the block editor. If Kadence Blocks or GenerateBlocks is active, it can use them for layout.

= Can the AI break my live site? =

New pages are drafts. Keys with the Build drafts profile cannot touch published pages or publish anything. Page and content changes can be undone in one click from BuildWire > Activity. Site administration (plugins, users, settings, database, files) is off until you turn it on for Site admin keys, and anything that cannot be undone asks for confirmation first. Read-only mode stops every change at once.

= How long are undo snapshots kept? =

30 days by default. Change it under BuildWire > Settings (1 to 365 days).

= Does it support Elementor's new atomic editor? =

Yes. On sites with atomic elements enabled, new pages use div blocks, flexboxes and atomic widgets, with styles converted by Elementor's own CSS converter. You can force classic containers in Settings or per call.

= Can I use Application Passwords instead of keys? =

Yes, by default. Keys are recommended because they carry a permission profile. You can switch off key-less connections under Settings.

= Why does a write return warnings? =

An AI client can save settings that look valid but do nothing, such as a font your site cannot load or a setting name Elementor does not know. BuildWire reports these right away, so they are fixed in the same session instead of in the next review round.

= Can my AI client see what the page looks like? =

inspect-page reports the rendered structure, fonts and problems. For pixel checks, share-preview gives a temporary link that your client's browser tool can open without logging in.

= I use a block theme with Elementor. Why Canvas? =

Block themes have no PHP header or footer, so Elementor's "Header and Footer" template shows a fallback header there, and the default template narrows content to the theme width. On block themes BuildWire uses Elementor Canvas for new Elementor pages and tells the client to build the header and footer as sections.

= Does it support Elementor Pro widgets, WooCommerce or Theme Builder templates? =

Elementor Pro widgets that are installed on your site can be written with the raw Elementor tools. WooCommerce and Theme Builder templates are not covered by BuildWire; the separate BuildWire Pro add-on has tools for WooCommerce.

= Can I give an AI app full admin access? =

Yes, if you trust it fully. When you create a key on the Setup screen or in the setup wizard, choose "Site admin", read the warning and tick the box. That key can then manage plugins, themes, users, settings, the database and files, and BuildWire turns on "Allow admin tools" on the Safety screen for you. Undo covers page changes only, so take a full backup first. You can revoke the key or turn admin tools off at any time.

= Will BuildWire ask me for a review? =

Once, after about two weeks and ten changes by your AI apps, an administrator sees a short note with "Leave a review", "Maybe later" (asks again in 30 days) and "I already did". Nothing is tracked.

== Screenshots ==

1. Four-step setup with your MCP endpoint, keys and a What's new card. The header shows the last connected app, the tool count and its context size.
2. 16 AI apps with ready-made steps, including a one-click Claude Desktop extension.
3. What's new in 1.3.0, with a guided tour of every screen.
4. Tools: 474 tools in 24 toolsets, compact or direct mode, and an on/off switch for every tool.
5. Safety: read-only mode, the admin tools switch (off by default) and the key levels.
6. Logs: every request with its app, result and speed, for 24 hours, 7 days or 30 days.
7. Claude.ai and ChatGPT sign in on your own site: pick what the app may do, then Allow or Deny.
8. Activity log with one-click Undo for every AI change, and Redo for anything undone.
9. A blog post written with write-post in the normal block editor, with excerpt and featured image.
10. A landing page built with BuildWire, open in the Elementor editor.
11. A full landing page built with one build-page call, using native blocks.
12. Example prompts on the Setup screen, each with Copy and plain Open in Claude and Open in ChatGPT links.
13. Site admin keys on the Setup screen: full access only after a clear warning and a ticked box.

Sample photos in screenshots 9, 10 and 11 are openly licensed images from Openverse, imported with upload-media: Sourdough loaf by muffinn, Walnut Bread by grongar, Sourdough Loaf by Key West Wedding Photography, Croissant by danxoneil and Pastry display by 6SN7 (CC BY 2.0); Pig's Ear cinnamon bun by avlxyz (CC BY-SA 2.0). Sources: https://openverse.org

== Changelog ==

= 1.3.1 =
* New: Redo on the Activity screen. An undone change shows Redo, which puts it back; the redo is recorded too, so it can be undone again.
* New: "Open in Claude" and "Open in ChatGPT" links next to the example prompts. They are plain links that open the app in a new tab with the prompt filled in; nothing is sent by BuildWire.
* New: each change in the history now records the MCP session (or request) it came from, so changes from one conversation can be grouped. Existing history keeps working; older rows simply have no session.
* New: documented hooks for add-ons: before and after every change (with a way to refuse one), a permission filter that can only refuse, key levels on the sign-in screen and for OAuth keys, the sign-in screen name and icon, refused-call logging, and admin screen extension points (tabs, header chips, a logo badge, Tools groups, Activity columns and row actions). See "For developers" in the description.
* New: add-ons that run a BuildWire tool from PHP can get the real reason when it is refused, instead of WordPress's generic permission error.
* New: "Site admin" on the Setup screen and in the setup wizard. Picking it shows what full access allows and needs a ticked box; creating the key turns on "Allow admin tools" on the Safety screen. Administrators only.
* New: a short review request for administrators after about two weeks and ten changes, with Maybe later and I already did.
* New: a BuildWire Pro card on the Setup, Logs and Settings screens, and later one Dashboard note and one window about the separate add-on. Each is dismissible, at most one prompt a day, administrators only, and none show when the add-on is active.
* New: "Let AI apps mention BuildWire Pro" in Settings (on by default). When you ask your AI app for something BuildWire has no tool for, such as WooCommerce, it can say the add-on covers it. It never mentions it otherwise.
* Fixed: HTML parsing in inspect-page, design audits and write-post no longer switches on or clears libxml's error list, which crashed some PHP 7.4 WebAssembly builds (such as WordPress Playground). Results are unchanged.
* Changed: Cursor is now listed as Grok Build, its new name. Search still finds it by "cursor", and existing setups keep working.
* Changed: an undo or redo refused by an add-on shows the add-on's reason on the Activity screen.
* New: Claude.ai, ChatGPT and Le Chat (apps that sign in instead of using a key) show an Access box on the Setup screen and in the setup wizard. An administrator can allow Site admin on the sign-in screen there, after the same warning and ticked box.
* New: the sign-in screen tells an administrator why Site admin is not offered and where to allow it.
* New: Edit name or access on each key in the Keys list. Rename a key, or raise or lower a connected app's level without reconnecting it; the new level applies on its next request. Site admin needs the same warning and ticked box, and is offered only for keys that act as an administrator. Add-ons can limit the levels per key through buildwire_grantable_profiles (context change, key as 4th argument).
* New: the setup wizard has a Back link, and steps you have done are clickable, so a click on Next by mistake is easy to undo. Messages now show inside the wizard.
* New: filters for add-ons to hide BuildWire notices from chosen administrators (buildwire_admin_visible) and to rename the server AI apps see (buildwire_server_name). The sign-in resource name follows the sign-in screen name.

= 1.3.0 =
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

= 1.2.0 =
* Changed: new light blue look for the admin screens, the sign-in screen and the plugin icon.
* Changed: BuildWire installs and activates without waiting for the MCP Adapter. Its setup screen installs and activates the adapter from WordPress.org in one click, so a fresh install takes 6 steps instead of 15.
* New: after a single activation from wp-admin, BuildWire opens its setup screen once. Bulk, network and command-line activations are left alone.
* Changed: clear messages when the adapter cannot be installed, for example when the host does not allow installing plugins.

= 1.1.6 =
* Fixed: blocks-update-text and blocks-batch-text refused text edits on pages made with build-page, because the section styles build-page writes were counted as new inline CSS. Text edits are now checked only for problems they add.
* Fixed: publish-page and the edit tools no longer work on a page in the trash, which could publish it with a "__trashed" slug. Undo still restores a trashed page.
* Tested with WordPress 7.2.

= 1.1.5 =
* Changed: the plugin name now reads "BuildWire – AI Page Builder MCP Server for Elementor & Block Editor".

= 1.1.4 =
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

= 1.1.3 =
* Removed: read-reference. BuildWire no longer reads pages or stylesheets from other websites.
* Removed: set-page-css. The AI client can no longer add CSS to a page; pages use native widget and block settings only.
* Changed: upload-media imports Openverse images by id, with the licence recorded automatically, and images already on your site. Other URLs are refused.
* Removed: the option to put a key in the connector URL. Apps that cannot send headers connect with OAuth sign-in.
* Changed: Elementor atomic element updates take named style values (padding, colours, font size and so on) instead of free-form CSS.
* Changed: section gradients take named values (type, angle, colours) instead of CSS text.
* Security: block markup with style tags, scripts or event handlers is refused, and free-form CSS attributes from block plugins are removed. HTML in Elementor settings is cleaned with wp_kses_post.
* Security: admin screen links carry a nonce, and the shared preview token is read as a registered query variable.
* Docs: the privacy section lists every outside service.

= 1.1.1 =
* Improved: a Read only key now lists only the tools it can run, instead of all 36.
* Docs: connection steps for ChatGPT, Claude.ai, Claude Code, Claude Desktop, Cursor, Windsurf and VS Code, with a guide for each.

= 1.1.0 =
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

= 1.0.0 =
* First release: 27 abilities for Elementor (classic and atomic) and the block editor (core, Kadence Blocks, GenerateBlocks), design tokens, media, draft-first publishing, undo, activity log and per-key permissions on the official MCP Adapter.

== Upgrade Notice ==

= 1.3.1 =
Redo on the Activity screen, Site admin keys from the Setup screen with a clear warning, Open in Claude and ChatGPT links, session ids in the change history (added automatically, old history kept) and documented hooks for add-ons.

= 1.3.0 =
474 tools in 24 toolsets, compact tool mode, Safety and Tools screens, a new setup, and a fix for theme fonts disappearing on block themes after add-font. Admin tools stay off until you turn them on.

= 1.2.0 =
New look. Simpler setup: one click installs the MCP Adapter, and the setup screen opens after activation.

= 1.1.6 =
Text edits work again on pages built with build-page; trashed pages can no longer be published by mistake.

= 1.1.5 =
Name change only; no functional changes.

= 1.1.4 =
No inline CSS in block markup or Elementor HTML; quieter admin notices.

= 1.1.3 =
Removes read-reference, set-page-css, free-form element CSS and the key in the URL; upload-media accepts Openverse ids and your own site's images only.

= 1.1.1 =
Read only keys see only read tools. ChatGPT connection guide.

= 1.1.0 =
Warnings, page inspection, shareable previews, fonts, page CSS and batch edits.

= 1.0.0 =
First release.
