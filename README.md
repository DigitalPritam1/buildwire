<div align="center">

<img src="assets/icon-animated.svg" alt="BuildWire logo" width="140" height="140">

<h1>BuildWire</h1>

<p><b>The free AI page builder MCP server for Elementor and the block editor.</b><br>
Claude, ChatGPT, Cursor and any MCP client build and edit real WordPress pages.<br>
Drafts first. One-click undo. No account, no cloud relay, no limits.</p>

<p>
<a href="https://wordpress.org/plugins/buildwire/"><img src="https://img.shields.io/wordpress/plugin/v/buildwire?style=flat-square&label=WordPress.org&color=92003b" alt="WordPress.org version"></a>
<a href="https://wordpress.org/plugins/buildwire/"><img src="https://img.shields.io/wordpress/plugin/installs/buildwire?style=flat-square&color=92003b" alt="Active installs"></a>
<a href="https://wordpress.org/plugins/buildwire/#reviews"><img src="https://img.shields.io/wordpress/plugin/stars/buildwire?style=flat-square&color=92003b" alt="Rating"></a>
<a href="https://wordpress.org/plugins/buildwire/"><img src="https://img.shields.io/wordpress/plugin/tested/buildwire?style=flat-square&color=1e1b24" alt="Tested up to"></a>
<a href="https://wordpress.org/plugins/buildwire/"><img src="https://img.shields.io/wordpress/plugin/required-php/buildwire?style=flat-square&color=1e1b24" alt="Required PHP"></a>
<a href="LICENSE"><img src="https://img.shields.io/badge/license-GPLv2%2B-1e1b24?style=flat-square" alt="GPLv2 or later"></a>
</p>

<p>
<a href="https://wordpress.org/plugins/buildwire/"><b>Install from WordPress.org</b></a>
&nbsp;·&nbsp;
<a href="https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/DigitalPritam1/buildwire/main/.wordpress-org/blueprints/blueprint.json"><b>Try it live in Playground</b></a>
&nbsp;·&nbsp;
<a href="#quick-start"><b>Quick start</b></a>
&nbsp;·&nbsp;
<a href="#all-34-tools"><b>All 34 tools</b></a>
&nbsp;·&nbsp;
<a href="https://wordpress.org/support/plugin/buildwire/"><b>Support</b></a>
</p>

</div>

<a href="https://wordpress.org/plugins/buildwire/"><img src=".github/assets/hero.png" alt="BuildWire: build WordPress pages with AI prompts. Free MCP server for Claude, ChatGPT, Cursor and AI agents." width="100%"></a>

---

## Try it in 30 seconds

[![Open BuildWire in WordPress Playground](https://img.shields.io/badge/Open%20in-WordPress%20Playground-92003b?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/DigitalPritam1/buildwire/main/.wordpress-org/blueprints/blueprint.json)

A temporary WordPress site opens in your browser. BuildWire is installed from [WordPress.org](https://wordpress.org/plugins/buildwire/) with the MCP Adapter, you are signed in on the BuildWire setup screen, and a sample page built by BuildWire is waiting under Pages. Nothing to install, nothing saved.

## Why BuildWire

<table>
<tr>
<td width="33%" valign="top">

**Real pages, not HTML blobs**<br>
Native Elementor containers and widgets, or core, Kadence and GenerateBlocks blocks. Open the page and keep editing by hand.

</td>
<td width="33%" valign="top">

**Drafts first, undo always**<br>
Every new page is a draft with a preview link. Every change is snapshotted and can be undone in one click.

</td>
<td width="33%" valign="top">

**Free and unlimited**<br>
No credits, no account, no API key to buy, no BuildWire server. Your AI client talks to your own site.

</td>
</tr>
<tr>
<td valign="top">

**Works with your AI app**<br>
Claude.ai, ChatGPT, Claude Code, Claude Desktop, Cursor, Windsurf, VS Code and any MCP client over HTTP.

</td>
<td valign="top">

**Safe by design**<br>
Per-key permissions, OAuth sign-in on your own site, no raw HTML, CSS or scripts, validated output.

</td>
<td valign="top">

**Built on WordPress standards**<br>
The official Abilities API (WordPress 6.9+) and the official MCP Adapter plugin. No custom protocol.

</td>
</tr>
</table>

## How it works

<img src=".github/assets/how-it-works.png" alt="AI clients connect over HTTPS with OAuth or a key to the MCP Adapter on your WordPress site. BuildWire's 34 abilities build native pages as drafts with snapshots for undo." width="100%">

You connect once. Then you ask in plain words, for example *"Read my design tokens, then build a draft home page for my bakery and give me the preview link."* The AI client calls BuildWire's tools; BuildWire checks every value, saves a snapshot, writes a draft and reports any warnings back, so the AI fixes problems in the same session.

## See what it builds

One `build-page` call produced this whole page: header, hero, stats, features, image with text, process, gallery, testimonials, pricing, FAQ, call to action and footer. Every section is a native block, so it opens cleanly in the block editor. These screenshots are the real output on a clean WordPress 7.2 site, not mock-ups.

<table>
<tr>
<td width="68%" valign="top" align="center"><b>Desktop, block editor</b><br><br><img src=".github/assets/long-blocks-desktop.jpg" alt="Full-length landing page for a bakery built by BuildWire with native blocks, desktop view"></td>
<td width="32%" valign="top" align="center"><b>Mobile, same page</b><br><br><img src=".github/assets/long-blocks-mobile.jpg" alt="The same landing page on a phone, fully responsive"></td>
</tr>
</table>

<details>
<summary><b>Same sections built with Elementor (atomic editor)</b></summary>
<br>

The same request with `"builder": "elementor"`. On sites with Elementor's atomic editor, BuildWire writes flexboxes and atomic widgets; on classic Elementor it writes containers and widgets. Colours stay linked to your kit globals.

<img src=".github/assets/long-elementor-desktop.jpg" alt="Landing page built by BuildWire with Elementor atomic elements">

<img src=".github/assets/screenshot-elementor.jpg" alt="The BuildWire page open in the Elementor editor, fully editable">

</details>

## A tour of the plugin

<table>
<tr>
<td width="50%" valign="top">

**Five-step setup with a live site check**<br>
MCP Adapter, page builder, key, client connection and first prompt. The site check tests HTTPS, permalinks, the endpoint, the Authorization header and the sign-in addresses.

</td>
<td width="50%" valign="top">

**Sign in with OAuth, on your own site**<br>
Claude.ai and ChatGPT open BuildWire's consent screen on your site. Pick what the app may do, then Allow. Each approval becomes a key you can revoke.

</td>
</tr>
<tr>
<td><img src=".github/assets/screenshot-setup.jpg" alt="BuildWire setup screen with five steps, MCP endpoint, site check and keys"></td>
<td><img src=".github/assets/screenshot-oauth.jpg" alt="BuildWire OAuth consent screen with four permission levels"></td>
</tr>
<tr>
<td width="50%" valign="top">

**Activity log with one-click undo**<br>
Every AI change, which client made it and on which page. Undo restores the page exactly as it was, and undo is logged too.

</td>
<td width="50%" valign="top">

**Blog posts in the normal editor**<br>
`write-post` turns the AI's text into plain paragraph, heading, list, quote and image blocks, with excerpt, categories, tags, featured image and Rank Math or Yoast fields.

</td>
</tr>
<tr>
<td><img src=".github/assets/screenshot-activity.jpg" alt="BuildWire activity log listing every AI change with an Undo button"></td>
<td><img src=".github/assets/screenshot-write-post.jpg" alt="A blog post written with write-post, open in the block editor"></td>
</tr>
</table>

<details>
<summary><b>Settings screen</b></summary>
<br>
<img src=".github/assets/screenshot-settings.jpg" alt="BuildWire settings: OAuth sign-in, undo window, default builder">
</details>

## Quick start

**Requirements:** WordPress 6.9 or newer, PHP 7.4 or newer, the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin (BuildWire installs it for you), and HTTPS for remote AI clients.

1. In wp-admin go to **Plugins > Add New**, search for **BuildWire**, click **Install Now** and **Activate**. The BuildWire setup screen opens.
2. Click **Install and activate MCP Adapter**. One click installs the free, official adapter from WordPress.org.
3. Connect your AI app (below), then try a first prompt:

   > Use BuildWire to read my design tokens, then build a draft home page for my business and give me the preview link.

Your MCP endpoint is `https://your-site.com/wp-json/buildwire/mcp`. BuildWire > Setup shows it with copy buttons.

<details>
<summary><b>Claude.ai</b></summary>
<br>

Settings, Connectors, **Add custom connector**. Paste your MCP endpoint and click Connect. Sign in to your site, pick a permission and click **Allow**.

</details>

<details>
<summary><b>ChatGPT</b></summary>
<br>

Open Plugins, Add, **Add custom MCP server**. Paste the endpoint, keep Authentication on OAuth, then sign in to your site and click **Allow**.

</details>

<details>
<summary><b>Claude Code</b></summary>
<br>

Create a key under BuildWire > Setup, then run:

```bash
claude mcp add --transport http buildwire https://your-site.com/wp-json/buildwire/mcp --header "Authorization: Bearer YOUR_KEY"
```

</details>

<details>
<summary><b>Claude Desktop, Cursor and Windsurf</b></summary>
<br>

Add this to the app's MCP config. BuildWire > Setup gives you the exact JSON with your endpoint filled in.

```json
{
  "mcpServers": {
    "buildwire": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://your-site.com/wp-json/buildwire/mcp", "--header", "Authorization:${BUILDWIRE_AUTH}"],
      "env": { "BUILDWIRE_AUTH": "Bearer YOUR_KEY" }
    }
  }
}
```

</details>

<details>
<summary><b>VS Code and other MCP clients</b></summary>
<br>

Add an HTTP MCP server with the endpoint and the header `Authorization: Bearer YOUR_KEY`.

</details>

Give each app its own key, so you can see its changes in the activity log and revoke it on its own.

## All 34 tools

Every tool is a WordPress ability in the `buildwire/` namespace, so other MCP servers and Abilities API clients can use them too. A Read only key only sees the tools that read.

| Group | Tools |
| --- | --- |
| **Start and read** | `get-started` `site-overview` `design-tokens` `list-pages` `get-page` `inspect-page` `share-preview` `activity-log` |
| **Build and write** | `build-page` `add-sections` `write-post` `duplicate-page` `update-page` `publish-page` `undo` |
| **Media and fonts** | `list-media` `search-images` `upload-media` `add-font` |
| **Elementor** | `elementor-list-widgets` `elementor-widget-schema` `elementor-set-layout` `elementor-update-element` `elementor-batch-update` `elementor-insert-element` `elementor-remove-element` `elementor-move-element` |
| **Block editor** | `blocks-list-types` `blocks-set-content` `blocks-update-text` `blocks-batch-text` `blocks-replace-block` `blocks-insert-block` `blocks-remove-block` |

**16 section types for `build-page` and `add-sections`:** header, hero (centred or split with image), features, image with text, text, process steps, numbered services, stats, logos, gallery, testimonials, pricing, FAQ (stacked or split), call to action, contact, footer. Each takes exact padding, width, gap, type sizes, colours, fonts, gradient backgrounds and button style when you need to match a design.

## Safe by design

| | |
| --- | --- |
| **Draft first** | New pages are drafts. Publishing is a separate tool the AI uses only after you approve the preview. |
| **One-click undo** | A snapshot before every change. Undo from the activity log or ask the AI. Kept 30 days by default (1 to 365). |
| **Per-key permissions** | Read only, Build drafts, Edit live pages or Full access. Optionally limit a key to specific pages. |
| **No raw code** | HTML, shortcode and code widgets or blocks, inline CSS, custom CSS, scripts and event handlers are refused. |
| **Validated output** | Elementor atomic elements pass Elementor's own prop parser. Block markup matches what the editor saves, so no "invalid block" warnings. |
| **Warnings, not silent failures** | Every write reports settings Elementor ignores, fonts the site cannot load, broken anchors, template problems and edits made outside BuildWire. |

## Works with

| Page builders | Themes | AI clients |
| --- | --- | --- |
| Elementor 3.x and 4.x (Free is enough), including the atomic editor | Block themes and classic themes | Claude.ai custom connectors, Claude Code, Claude Desktop |
| Block editor with core blocks | Kadence, GeneratePress, Astra, Hello Elementor | ChatGPT custom MCP servers |
| Kadence Blocks 3.x, GenerateBlocks 2.x | Twenty Twenty-Five and other default themes | Cursor, Windsurf, VS Code, any MCP client over HTTP |

## Privacy

BuildWire never phones home, has no licence check and does no tracking. It contacts other services only when your AI client calls a tool that needs one:

- `search-images` and `upload-media` use [Openverse](https://openverse.org/), the openly licensed media library run by WordPress.org. The licence, creator and source are saved on the image.
- `add-font` downloads a Google Fonts family once and serves it from your own site. Visitors never connect to Google.
- OAuth sign-in reads an AI app's public client metadata document, at most once a day per app, only after a signed-in editor opens the sign-in screen.

Full details are in the [Privacy and external services](https://wordpress.org/plugins/buildwire/#description) section on WordPress.org.

## FAQ

<details>
<summary><b>Is it really free? Are there limits?</b></summary>
<br>
Yes, and no. There is no limit on pages, edits or AI actions, and no account.
</details>

<details>
<summary><b>Can the AI break my live site?</b></summary>
<br>
New pages are drafts. Keys with the Build drafts profile cannot touch published pages or publish anything. Every change can be undone in one click from BuildWire > Activity.
</details>

<details>
<summary><b>Does it work without Elementor?</b></summary>
<br>
Yes. Without Elementor, BuildWire builds with the block editor. If Kadence Blocks or GenerateBlocks is active, it can use them for layout.
</details>

<details>
<summary><b>My host strips the Authorization header. What can I do?</b></summary>
<br>
The site check on BuildWire > Setup tests this. Connect with OAuth sign-in, which does not need the header, or ask your host to pass it through to PHP.
</details>

<details>
<summary><b>Can my AI client see what the page looks like?</b></summary>
<br>
<code>inspect-page</code> reports the rendered headings, links, images, fonts and warnings. For pixel checks, <code>share-preview</code> gives a time-limited link the client's browser can open without logging in.
</details>

More answers in the [FAQ on WordPress.org](https://wordpress.org/plugins/buildwire/#faq).

## Development

This repository is the plugin itself: the files in the root are what ships to WordPress.org.

```text
buildwire.php            Plugin bootstrap and constants
includes/                Abilities, MCP server, OAuth, Elementor and block writers, history
includes/emitters/       Block emitters for core, Kadence Blocks and GenerateBlocks
assets/                  Admin CSS and JS, icons
languages/               Translation template
uninstall.php            Removes BuildWire data; pages you built stay
.wordpress-org/          Playground blueprint
.github/                 README images and GitHub templates (not shipped)
```

Run it locally with [WordPress Playground](https://wordpress.github.io/wordpress-playground/) (Node 22 or newer):

```bash
npx @wp-playground/cli@latest server --mount=.:/wordpress/wp-content/plugins/buildwire --login --blueprint=.github/dev-blueprint.json
```

Contributions are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first, and report security issues privately as described in [SECURITY.md](SECURITY.md).

## Changelog

See the [changelog](CHANGELOG.md) or the [Development tab on WordPress.org](https://wordpress.org/plugins/buildwire/#developers).

## Licence

GPLv2 or later. See [LICENSE](LICENSE).

Sample photos in the screenshots come from Openverse and were imported with BuildWire's own `upload-media` tool: [Sourdough loaf](https://www.flickr.com/photos/26445715@N00/8742390414) by muffinn, [Walnut Bread](https://www.flickr.com/photos/70757891@N00/5625343231) by grongar, [Sourdough Loaf](https://www.flickr.com/photos/58003213@N00/51393975509) by Key West Wedding Photography, [Croissant](https://www.flickr.com/photos/36521980095@N01/14912664000) by danxoneil and [Pastry display](https://www.flickr.com/photos/47800690@N03/4672522083) by 6SN7, all [CC BY 2.0](https://creativecommons.org/licenses/by/2.0/); [Pig's Ear cinnamon bun](https://www.flickr.com/photos/10559879@N00/2476031058) by avlxyz, [CC BY-SA 2.0](https://creativecommons.org/licenses/by-sa/2.0/).

Made by [Pritam Sonone](https://profiles.wordpress.org/digitalpritam/). If BuildWire saves you time, a [review on WordPress.org](https://wordpress.org/support/plugin/buildwire/reviews/#new-post) helps other people find it.
