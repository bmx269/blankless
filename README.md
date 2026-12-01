# Blankless

Never start with a blank slate again. Every new post, page or custom post type opens with the block pattern you pick. Patterns saved in the Site Editor take priority over patterns in code.

![How Blankless works: build a pattern, pick it per post type, and Add New starts from it](.wordpress-org/screenshot-1.png)

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/blankless/main/.wordpress-org/blueprints/blueprint.json)** to test the plugin in your browser, with nothing to install. The demo sets a sample pattern as the default for Posts, so *Posts → Add New* opens with it.

- **WordPress.org:** [wordpress.org/plugins/blankless](https://wordpress.org/plugins/blankless/)
- **Requires:** WordPress 6.5+, PHP 8.0+
- **License:** GPLv2 or later
- **Author:** [Trent Stromkins](https://github.com/bmx269)

## Getting started

1. **Build a pattern.** Create one in the Site Editor (**Appearance → Editor → Patterns**), or use one that your theme or a plugin registers in code.
2. **Pick it for a post type.** Go to **Appearance → Blankless** and choose a pattern from the dropdown next to each post type. It lists the site's patterns by name and slug, and the Status column confirms it was found.
3. **Add New starts from it.** New posts of that type open with the pattern's blocks already in place.

Leave a post type blank to keep the normal empty editor. Only new posts that start out empty are filled, so existing content is never changed. The settings screen's **Help** tab repeats these steps.

## Features

- Settings page under **Appearance → Blankless**, listing every public post type
- Works with patterns saved in the Site Editor and patterns registered in code by themes and plugins
- Patterns saved in the Site Editor take priority over patterns in code
- Status column shows where each pattern was found, with an **Edit** link for Site Editor patterns
- A pattern dropdown per post type, grouped into Site Editor and code patterns with name and slug (hidden theme patterns and block-specific patterns like Query Loop layouts are left out; WP-CLI and abilities still accept them)
- Warns about slugs that match no pattern, Saved Patterns waiting to be linked, and post types that also define a block template
- WP-CLI command (`wp blankless`) and a `blankless_default_content` filter for developers
- Abilities API support (WordPress 6.9+): AI assistants and MCP clients can read and set defaults
- Removes its option when the plugin is deleted, on every site in a multisite network

## Installation

1. In **Plugins → Add New Plugin**, search for "Blankless" and install it. You can also download it from [WordPress.org](https://wordpress.org/plugins/blankless/), copy the `blankless` folder into `wp-content/plugins/`, or upload the zip via **Plugins → Add New Plugin → Upload Plugin**.
2. Activate the plugin from the **Plugins** screen.
3. Follow **Getting started** above.

## Slugs

For a pattern **saved in the Site Editor**, use its slug, for example `staff-profile`.

For a pattern **registered in code**, use either:

- the full registered name, e.g. `mytheme/staff-profile`, or
- the part after the slash, e.g. `staff-profile`

If no pattern matches the configured slug, the editor opens with its default blank state.

## How it works

The plugin hooks `default_content` and looks up the pattern content in this order:

1. The published database pattern (`wp_block` post) linked by ID when the settings were saved
2. File-registered pattern matched by full registered name
3. File-registered pattern matched by the slug portion of the name

The pattern is only applied when the new post's content is empty, so content passed in another way (for example the `content` query arg) is kept. Core then hands the markup to the block editor as unsaved initial edits.

The markup then passes through the `blankless_default_content` filter (`string $markup, WP_Post $post, ?array $pattern`). It runs for every new empty post, including post types with no default, so code can supply or change starting content. Return `''` to leave the post empty.

Because the new post isn't empty, core's "Choose a pattern" starter-pattern modal doesn't open for post types that have a default. Post types without one keep core's behaviour.

## WP-CLI

```bash
wp blankless list                         # each post type's default and status
wp blankless patterns                     # patterns offered in the dropdown
wp blankless set page mytheme/staff-profile
wp blankless clear post
```

`set` saves through the same sanitizer as the settings screen, so Saved Patterns are linked by ID.

## Abilities API

On WordPress 6.9+ the plugin registers an ability category, `blankless`, and three abilities ([`includes/abilities.php`](includes/abilities.php)):

| Ability | Annotations | REST method | Does |
| --- | --- | --- | --- |
| `blankless/get-defaults` | readonly | `GET` | Each public post type with its slug, status (`not-set`, `saved`, `code`, `not-found`), linked pattern ID and title, any pending Saved Pattern, and whether the post type has a block template |
| `blankless/list-patterns` | readonly | `GET` | The patterns the settings dropdown offers, with slug, title and source (`saved` or `code`) |
| `blankless/set-default` | idempotent | `POST` | Sets or clears (empty `slug`) one post type's default. Saves through `sanitize_settings()`, like the settings screen |

All three require `manage_options`. On WordPress 7.2+ that is declared with `required_capabilities`, which core checks and lists in discovery (`?has_required_capabilities=true`). On 6.9–7.1 a `permission_callback` checks the same capability. The abilities are `public` and `show_in_rest`, so they appear under `/wp-json/wp-abilities/v1/` and in MCP adapters. On 7.2+ the setting is also registered with `show_in_abilities`, so `core/settings-get` can read the raw option.

```bash
curl -u admin:APP_PASSWORD -X POST https://example.com/wp-json/wp-abilities/v1/abilities/blankless/set-default/run \
  -H 'Content-Type: application/json' -d '{"input":{"post_type":"page","slug":"staff-profile"}}'
```

## Development

Main plugin file: [`blankless.php`](blankless.php)

Option key: `blankless` (associative array, `post_type => [ 'slug' => string, 'pattern_id' => int ]`; `pattern_id` is the Saved Pattern linked at save time, or 0)

Try it locally with WordPress Playground:

```bash
npx @wp-playground/cli@latest server --auto-mount
```

Run the integration tests in a disposable WordPress install with Blankless active (CI runs them on WordPress 6.5, 6.9, latest and nightly, on SQLite):

```bash
wp eval-file tests/run.php
```

Build the distributable package (everything not listed in `.distignore`):

```bash
./build.sh   # build/blankless/ and build/blankless.zip
```

CI runs those tests, then builds the package and runs [Plugin Check](https://wordpress.org/plugins/plugin-check/) against it on every push and pull request to `main`.

## Releasing

Publishing a GitHub release deploys to WordPress.org. The release tag (`1.2.0` or `v1.2.0`) must match the plugin header Version and the readme Stable tag, or the workflow stops. The built zip is attached to the release.

Changes to `readme.txt` or `.wordpress-org/` alone are pushed to WordPress.org on merge to `main`, once the `WPORG_SVN_READY` repository variable is `true`.

Deploys need the `SVN_USERNAME` and `SVN_PASSWORD` repository secrets. `./deploy.sh <svn-checkout>` is a manual fallback.

## Support & Contribute

- **Support:** [WordPress.org support forum](https://wordpress.org/support/plugin/blankless/)
- **Bugs and feature requests:** [GitHub issues](https://github.com/bmx269/blankless/issues)
- **Contribute:** pull requests are welcome against `main`.

## Changelog

### 1.1.0
- Abilities API support on WordPress 6.9+: `blankless/get-defaults`, `blankless/list-patterns`, `blankless/set-default` (administrators only).
- On WordPress 7.2, abilities declare `required_capabilities` instead of a permission callback.
- The setting is registered on `init`, so saves made outside the settings screen are sanitized and linked too.
- `wp blankless` WP-CLI command (`list`, `patterns`, `set`, `clear`) and `blankless_default_content` filter.
- Settings screen warns about unmatched slugs, Saved Patterns waiting to be linked, and post types that also define a block template.
- The slug field is now a pattern dropdown, grouped by source and showing name and slug. It skips patterns hidden from the inserter and block-specific patterns, and no longer stops at 100 Saved Patterns.
- `core/settings-get` (7.2+) can read the setting via `show_in_abilities`.
- Integration tests in CI on WordPress 6.5, 6.9, latest and nightly.
- Tested up to WordPress 7.2.

### 1.0.0
- Initial release.
