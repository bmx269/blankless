=== Blankless – Default Block Patterns for Post Types ===
Contributors: bmx269
Tags: block patterns, default content, post types, block editor, gutenberg
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Never start with a blank slate again. Every new post, page or custom post type opens with the block pattern you pick.

== Description ==

Blankless lets a site administrator pick a block pattern for each post type. When someone creates a new post of that type, the editor opens with the pattern's blocks already in place.

It's built for sites where every post of a given type follows the same structure: staff profiles, locations, events, case studies, press releases. Build the layout once as a pattern, point the post type at it, and writers start from the right blocks every time.

= Getting started =

1. **Build a pattern.** Create a pattern in the Site Editor (*Appearance → Editor → Patterns*), or use one that your theme or a plugin registers in code.
2. **Pick it for a post type.** Go to *Appearance → Blankless* and choose the pattern from the list next to Posts, Pages or any custom post type. The list shows every suitable pattern on the site by name and slug. The Status column confirms each one is found.
3. **Add New starts from it.** Create a new post of that type and the editor opens with the pattern's blocks already in place, ready to edit.

Leave a post type blank to keep WordPress's normal empty editor. Blankless only fills new posts that start out empty, so it never changes content you've already written.

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/blankless/main/.wordpress-org/blueprints/blueprint.json)** to test the plugin in your browser, with nothing to install. The demo sets a sample pattern as the default for Posts, so *Posts → Add New* opens with it.

= Key features =

**Defaults per post type**

* One settings screen under *Appearance → Blankless* lists every public post type, including custom post types
* Set a different pattern for posts, pages and each custom post type, or leave one blank to keep the empty editor
* No theme code, `block.json` metadata or template changes required

**Works with the patterns you already have**

* Use patterns you saved in the Site Editor (Saved Patterns)
* Use patterns registered by your theme's `/patterns` folder or by a plugin
* Pick from a dropdown for each post type, grouped into patterns saved in the Site Editor and patterns from your theme and plugins, each shown with its name and slug
* The list leaves out theme patterns hidden from the inserter and patterns made for one specific block, such as a Query Loop layout. WP-CLI and the Abilities API still accept any registered pattern name, full (`mytheme/staff-profile`) or short (`staff-profile`)

**Clear feedback**

* A status column shows whether each slug matches a Saved Pattern, a registered pattern, or nothing
* A warning names any post type whose slug matches nothing, so typos show up as soon as you save
* If a Saved Pattern is published with a slug you've already set, the status column tells you to save again to use it
* Post types that also define a block template in code are flagged, since the pattern replaces it
* If a slug stops matching, for example after a theme switch, new posts open empty rather than breaking

**Safe defaults**

* Only fills posts that start out empty, so content passed in another way is kept
* Draft and unpublished Saved Patterns are ignored
* Only administrators can change the settings
* No front-end code, no external requests and no tracking. The plugin stores one option and removes it when you delete the plugin

= How a slug is matched =

When you save the settings, a slug that matches a published pattern saved in the Site Editor is linked to that pattern. When a new post is created, the plugin uses the first match:

1. The Saved Pattern linked when the settings were saved
2. A pattern registered in code whose full name matches
3. A pattern registered in code whose name ends with the slug

Patterns saved in the Site Editor take priority over patterns in code. Edits to a linked pattern apply straight away, even if you rename it. A Saved Pattern published after you save the settings isn't used until you save them again, so another user can't replace your choice by publishing a pattern with the same slug. To override a theme's pattern with your own, create a Saved Pattern with the same short slug, like `staff-profile`, then save the settings.

= How it differs from core starter patterns =

WordPress can already offer "starter patterns" when you create a new page. Those are useful, but they work differently:

* Core asks the writer to choose a pattern each time. This plugin applies the one the administrator picked, automatically.
* Core only offers patterns that declare the `core/post-content` block type, and by default only for pages. This plugin works with any pattern and any public post type.
* Core's list comes from registered patterns. This plugin also works with Saved Patterns made in the editor, with no code.

When a post type has a default set, the post is no longer empty, so core's "Choose a pattern" window doesn't open for that post type. Post types without a default keep core's behaviour.

= For developers =

* `wp blankless list`, `wp blankless patterns`, `wp blankless set <post_type> <slug>` and `wp blankless clear <post_type>` manage defaults from WP-CLI, for example in deploy scripts
* The `blankless_default_content` filter receives the matched pattern's markup, the new post and the matched pattern. Return different markup, or an empty string to leave the post empty. It runs for every new empty post, so it can also supply content for post types without a default

= AI agents and the Abilities API =

On WordPress 6.9 and later, Blankless registers three abilities with the WordPress Abilities API, so AI assistants and other tools connected to your site (over the REST API or an MCP server) can manage defaults for you:

* `blankless/get-defaults` lists each post type, its default pattern and whether that pattern was found
* `blankless/list-patterns` lists the Saved Patterns and registered patterns a default can use
* `blankless/set-default` sets or clears the default for one post type, exactly as saving the settings screen does

Only administrators (the `manage_options` capability) can run them. On WordPress 7.2 and later they declare that capability with `required_capabilities`, so clients can tell before calling which abilities the current user is allowed to run. WordPress 7.2's `core/settings-get` ability can also read the plugin's setting.

= Support & Contribute =

* **Support:** ask questions and report problems in the [support forum](https://wordpress.org/support/plugin/blankless/).
* **Contribute:** the code lives on [GitHub](https://github.com/bmx269/blankless). Bug reports and pull requests are welcome in the [issue tracker](https://github.com/bmx269/blankless/issues).

Blankless is written and maintained by Trent Stromkins.

== Installation ==

1. Install the plugin from *Plugins → Add New Plugin* by searching for "Blankless", or upload the `blankless` folder to `/wp-content/plugins/`.
2. Activate the plugin through the *Plugins* screen.
3. Go to *Appearance → Blankless*.
4. Choose a pattern next to each post type you want to pre-fill.
5. Save, then check the Status column. A green badge means the slug matched a pattern. A warning at the top of the screen names any post type whose slug matches nothing.
6. Create a new post of that type to see the pattern in the editor.

== Frequently Asked Questions ==

= Do I need to know the pattern's slug? =

No. Each post type has a dropdown listing the published Saved Patterns and the registered patterns on the site, by name, with the slug in brackets.

A Saved Pattern's slug is its post slug, usually its title in lowercase with hyphens. A registered pattern's slug is its registered name, such as `mytheme/staff-profile`. With WP-CLI or the Abilities API you can also use just the part after the slash, `staff-profile`.

= A pattern I want isn't in the dropdown =

The list leaves out patterns your theme hides from the inserter and patterns made for one specific block, like a Query Loop layout, because they rarely make sense as a whole post. You can still set one with `wp blankless set <post_type> <name>`. If a post type is already set to something the list doesn't show, it appears at the top as "Current setting", so saving the screen keeps it.

= What do "Saved in Site Editor" and "In Code" mean? =

They show where the matched pattern lives. "Saved in Site Editor" means it was made in WordPress and saved on your site, under *Appearance → Editor → Patterns* (or *Appearance → Patterns* with a classic theme, where it reads "Saved in Patterns"). Click **Edit** next to it to open that pattern. "In Code" means the pattern comes from your theme's or a plugin's files, so it's changed there rather than in WordPress.

= What if a Saved Pattern and a registered pattern share a slug? =

The pattern saved in the Site Editor takes priority over the one in code, as long as it was published when you last saved the settings. Otherwise the pattern in code is used.

= Does this work with custom post types? =

Yes. Every public post type appears in the settings table, except Media and Patterns themselves.

= What happens if the slug doesn't match any pattern? =

New posts open with the normal empty editor, as if the plugin weren't there. The Status column shows "Not found", and a warning at the top of the settings screen names the post types affected.

= Will it overwrite content that is already there? =

No. It only fills new posts that start out empty. Existing posts are never changed.

= I use a synced pattern. Will later edits to it update my posts? =

No. The plugin copies the pattern's blocks into each new post as a starting point. Changing the pattern later affects posts created after the change, not ones that already exist.

= Why doesn't the "Choose a pattern" window appear anymore? =

WordPress only shows that window for empty new posts. Once a post type has a default pattern, its new posts aren't empty, so the window stays closed. Clear the slug for that post type to get it back.

= Who can change the settings? =

Administrators, or any role with the `manage_options` capability. The same applies to the abilities AI tools use.

= Can I set defaults from the command line or from code? =

Yes. Use `wp blankless set page staff-profile` (and `list`, `patterns`, `clear`) with WP-CLI. To decide the starting content in code, for example per user, filter `blankless_default_content`.

= Can an AI assistant set defaults for me? =

Yes, on WordPress 6.9 and later. Connect the assistant to your site through the Abilities API (for example with an MCP server) and ask it to set a default. It uses the `blankless/list-patterns` and `blankless/set-default` abilities, which only work for administrators.

= Does it work with the Classic Editor? =

It works, but patterns are block markup, so the Classic Editor shows the raw HTML and block comments. The plugin is meant for the block editor.

= Does it work on multisite? =

Yes. Each site has its own settings. Deleting the plugin removes the setting from every site in the network.

= What does the plugin store, and what happens when I delete it? =

It stores a single option, `blankless`, holding each post type's slug and, for Saved Patterns, the ID of the pattern it's linked to. Deleting the plugin from the Plugins screen removes that option. Your patterns and posts are not touched.

== Screenshots ==

1. How Blankless works: build a pattern, pick it for a post type, and every new post of that type starts from it.
2. The settings screen under Appearance lists every public post type with a dropdown of the site's patterns, shown by name and slug. Choose "No default" and that post type keeps WordPress's normal empty editor, as Location does here.
3. After saving, the Status column shows where each pattern was found: saved in the Site Editor, with a link to edit it, or registered in code.
4. A new Staff profile opens with the "Staff profile" pattern already in place.
5. A new page opens with a pattern from the Twenty Twenty-Five theme, referenced by its full registered name.

== Changelog ==

= 1.1.0 =

* New: Abilities API support on WordPress 6.9 and later. AI assistants and other connected tools can list post type defaults, list available patterns, and set or clear a default (`blankless/get-defaults`, `blankless/list-patterns`, `blankless/set-default`). Administrators only.
* New: On WordPress 7.2, the abilities declare their capability with `required_capabilities`, so clients can tell which abilities the current user can run, and `core/settings-get` can read the setting
* New: WP-CLI command `wp blankless` with `list`, `patterns`, `set` and `clear`
* New: `blankless_default_content` filter to change or supply a new post's starting markup in code
* New: A warning on the settings screen names post types whose slug matches no pattern
* New: The status column says when a Saved Pattern published later is waiting to be linked, and flags post types that also define a block template
* New: Each post type has a pattern dropdown in place of the slug field, grouped by where the pattern lives and showing each name and slug, so there's nothing to guess
* Improved: The dropdown leaves out patterns hidden from the inserter and patterns made for one specific block, such as Query Loop layouts
* Fix: Slug suggestions included at most 100 Saved Patterns; the dropdown includes all of them
* Fix: The setting is now registered on `init`, so saves made outside the settings screen are sanitized and linked the same way
* Tested up to WordPress 7.2

= 1.0.0 =

Initial release.

* Settings screen under Appearance to set a default block pattern for each public post type
* Supports Saved Patterns and patterns registered by themes and plugins
* Patterns saved in the Site Editor take priority over patterns in code with the same slug
* Saved Patterns are linked when the settings are saved, so a pattern published later with the same slug can't replace your choice
* Status column shows whether each slug matches a pattern
* Slug fields suggest available patterns as you type
* Only fills new posts that start out empty, and ignores unpublished Saved Patterns
* Settings link on the Plugins screen
* Removes its option on uninstall, including across a multisite network

== Upgrade Notice ==

= 1.1.0 =
Adds AI assistant support through the Abilities API (WordPress 6.9+), a WP-CLI command, clearer status messages and a pattern dropdown in place of the slug field. Tested with WordPress 7.2.

= 1.0.0 =
Initial release of Blankless.
