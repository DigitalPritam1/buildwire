# Contributing to BuildWire

Thanks for helping. BuildWire is a free plugin on [WordPress.org](https://wordpress.org/plugins/buildwire/), and this repository is the plugin itself.

## Questions and support

Ask usage questions in the [WordPress.org support forum](https://wordpress.org/support/plugin/buildwire/). Use GitHub issues for confirmed bugs and feature ideas.

## Reporting a bug

Open an issue with:

- WordPress, PHP, BuildWire and MCP Adapter versions
- The page builder (Elementor version, block editor, Kadence Blocks or GenerateBlocks) and the theme
- The AI client (Claude.ai, ChatGPT, Claude Code, Cursor and so on)
- The tool that failed, what you asked for, what happened and what you expected
- Any warning BuildWire returned

Never paste connection keys, passwords or private page content.

## Pull requests

1. Fork the repository and create a branch from `main`.
2. Keep each pull request to one change, and explain why it is needed.
3. Follow the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/). Escape output, sanitise input, check capabilities and nonces.
4. Keep the WordPress.org rules in mind: no calls to outside services unless a tool needs one and it is listed in `readme.txt`, no tracking, no admin notices outside the Plugins screen and BuildWire's own screen.
5. BuildWire never writes raw HTML, CSS or scripts into pages. New tools must keep that promise.
6. Test on a clean site. WordPress Playground is the quickest way:

```bash
npx @wp-playground/cli@latest server --mount=.:/wordpress/wp-content/plugins/buildwire --login --blueprint=.github/dev-blueprint.json
```

7. Run [Plugin Check](https://wordpress.org/plugins/plugin-check/) and fix every error before you open the pull request.

By contributing you agree that your work is licensed under GPLv2 or later.
