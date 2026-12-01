<?php
/**
 * Plugin Name:       Blankless – Default Block Patterns for Post Types
 * Plugin URI:        https://github.com/bmx269/blankless
 * Description:       Set a default block pattern for any post type's new-post editor. Patterns saved in the Site Editor take priority over patterns in code.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Trent Stromkins
 * Author URI:        https://github.com/bmx269
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain:       blankless
 * Domain Path:       /languages
 *
 * @package Blankless
 */

declare(strict_types=1);

namespace Blankless;

use WP_Block_Patterns_Registry;
use WP_Error;
use WP_Post;
use WP_Post_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const OPTION_KEY = 'blankless';

require_once __DIR__ . '/includes/abilities.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/cli.php';
}

add_action( 'admin_menu', __NAMESPACE__ . '\\register_settings_page' );
// On init, not admin_init, so the sanitize callback also runs for saves made through the Abilities API.
add_action( 'init', __NAMESPACE__ . '\\register_settings' );
add_filter( 'default_content', __NAMESPACE__ . '\\filter_default_content', 10, 2 );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\\add_settings_link' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_admin_assets' );
add_action( 'load-appearance_page_blankless', __NAMESPACE__ . '\\add_help_tabs' );

// ---------------------------------------------------------------------------
// Settings registration
// ---------------------------------------------------------------------------

/**
 * Add the settings page under Appearance.
 */
function register_settings_page(): void {
	add_theme_page(
		__( 'Blankless', 'blankless' ),
		__( 'Blankless', 'blankless' ),
		'manage_options',
		'blankless',
		__NAMESPACE__ . '\\render_settings_page'
	);
}

/**
 * Load the settings screen stylesheet, on that screen only.
 *
 * @param string $hook_suffix Current admin page hook.
 */
function enqueue_admin_assets( string $hook_suffix ): void {
	if ( 'appearance_page_blankless' !== $hook_suffix ) {
		return;
	}

	$path = plugin_dir_path( __FILE__ ) . 'assets/admin.css';
	wp_enqueue_style(
		'blankless-admin',
		plugins_url( 'assets/admin.css', __FILE__ ),
		array(),
		(string) filemtime( $path )
	);
}

/**
 * Add Help tabs to the settings screen.
 */
function add_help_tabs(): void {
	$screen = get_current_screen();
	if ( null === $screen ) {
		return;
	}

	$screen->add_help_tab(
		array(
			'id'      => 'blankless-getting-started',
			'title'   => __( 'Getting started', 'blankless' ),
			'content' => '<ol>'
				. '<li>' . esc_html__( 'Build a pattern. Create one in the Site Editor (Appearance > Editor > Patterns), or use one that your theme or a plugin registers in code.', 'blankless' ) . '</li>'
				. '<li>' . esc_html__( 'Choose it from the list next to a post type on this screen, then save.', 'blankless' ) . '</li>'
				. '<li>' . esc_html__( 'Create a new post of that type. The editor opens with the pattern\'s blocks already in place.', 'blankless' ) . '</li>'
				. '</ol>'
				. '<p>' . esc_html__( 'Leave a post type blank to keep the normal empty editor. Only new posts that start out empty are filled, so existing content is never changed.', 'blankless' ) . '</p>',
		)
	);

	$screen->add_help_tab(
		array(
			'id'      => 'blankless-matching',
			'title'   => __( 'How matching works', 'blankless' ),
			'content' => '<p>' . esc_html__( 'When a new post is created, the slug is looked up in this order and the first match is used:', 'blankless' ) . '</p>'
				. '<ol>'
				. '<li>' . esc_html__( 'The pattern saved in the Site Editor that had that slug when these settings were last saved. Edits to it apply straight away.', 'blankless' ) . '</li>'
				. '<li>' . esc_html__( 'A pattern registered in code with that full name, such as mytheme/staff-profile.', 'blankless' ) . '</li>'
				. '<li>' . esc_html__( 'A pattern registered in code whose name ends with the slug, such as staff-profile.', 'blankless' ) . '</li>'
				. '</ol>'
				. '<p>' . esc_html__( 'The Status column shows which one matched. "Saved in Site Editor" patterns have an Edit link. "In Code" patterns come from your theme or a plugin and are changed in their files. If you publish a Saved Pattern after saving this screen, the Status column says so. Save again to use it.', 'blankless' ) . '</p>',
		)
	);

	$screen->set_help_sidebar(
		'<p><strong>' . esc_html__( 'More help', 'blankless' ) . '</strong></p>'
		. '<p><a href="https://wordpress.org/support/plugin/blankless/">' . esc_html__( 'Support forum', 'blankless' ) . '</a></p>'
		. '<p><a href="https://github.com/bmx269/blankless">' . esc_html__( 'GitHub', 'blankless' ) . '</a></p>'
	);
}

/**
 * Register the option with the Settings API.
 */
function register_settings(): void {
	register_setting(
		'blankless_group',
		OPTION_KEY,
		array(
			'type'              => 'array',
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
			'default'           => array(),
			'show_in_rest'      => false,
			// WordPress 7.2+: lets core/settings-get read the raw option. Older versions ignore it.
			'show_in_abilities' => array(
				'schema' => array(
					'type'                 => 'object',
					'description'          => __( 'Default block pattern per post type, keyed by post type. pattern_id is the linked Saved Pattern, or 0 for patterns registered in code.', 'blankless' ),
					'additionalProperties' => array(
						'type'       => 'object',
						'properties' => array(
							'slug'       => array( 'type' => 'string' ),
							'pattern_id' => array( 'type' => 'integer' ),
						),
					),
				),
			),
		)
	);
}

/**
 * Sanitize the settings array and pin each slug to the Saved Pattern it names right now.
 *
 * Recording the pattern ID at save time means a Saved Pattern published later
 * with a matching slug (by any user who can publish patterns) is never used
 * unless an administrator saves this screen again.
 *
 * @param mixed $input Raw option value from the Settings API.
 * @return array<string, array{slug: string, pattern_id: int}>
 */
function sanitize_settings( $input ): array {
	if ( ! is_array( $input ) ) {
		return array();
	}

	$allowed   = array_keys( get_manageable_post_types() );
	$sanitized = array();

	foreach ( $input as $post_type => $value ) {
		$post_type = sanitize_key( (string) $post_type );
		if ( '' === $post_type || ! in_array( $post_type, $allowed, true ) ) {
			continue;
		}

		// The form sends a slug. add_option() runs this callback a second time, passing an entry saved by the first pass.
		$slug = is_array( $value ) ? ( $value['slug'] ?? '' ) : $value;
		if ( ! is_string( $slug ) ) {
			continue;
		}

		$slug = sanitize_text_field( $slug );

		// An empty slug clears the setting for that post type.
		if ( '' !== $slug ) {
			$sanitized[ $post_type ] = array(
				'slug'       => $slug,
				'pattern_id' => find_saved_pattern_id( $slug ),
			);
		}
	}

	return $sanitized;
}

// ---------------------------------------------------------------------------
// Settings page render
// ---------------------------------------------------------------------------

/**
 * Render the settings page.
 */
function render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = get_saved_settings();
	$rows     = array();
	$missing  = array();
	foreach ( get_manageable_post_types() as $type_slug => $obj ) {
		$rows[ $type_slug ] = describe_default( $type_slug, $obj, $settings );
		if ( 'not-found' === $rows[ $type_slug ]['status'] ) {
			$missing[] = $rows[ $type_slug ]['label'];
		}
	}

	if ( array() !== $missing ) {
		add_settings_error(
			OPTION_KEY,
			'blankless-not-found',
			sprintf(
				/* translators: %s: comma-separated post type names. */
				__( 'No pattern matches the slug set for: %s. New posts of those types open empty until the slug is fixed.', 'blankless' ),
				implode( wp_get_list_item_separator(), $missing )
			),
			'warning'
		);
	}
	?>
	<div class="wrap">
		<div class="blankless-header">
			<div class="blankless-brand">
				<img src="<?php echo esc_url( plugins_url( 'assets/icon.svg', __FILE__ ) ); ?>" alt="">
				<h1 class="blankless-lockup">
					<span class="blankless-wordmark"><?php echo esc_html__( 'Blankless', 'blankless' ); ?></span>
					<span class="blankless-descriptor"><span><?php esc_html_e( 'Default Block Patterns for Post Types', 'blankless' ); ?></span></span>
				</h1>
			</div>
			<p><?php esc_html_e( 'Start every new post from the block pattern you picked for its post type.', 'blankless' ); ?></p>
		</div>
		<hr class="wp-header-end">
		<?php
		// Pages outside the Settings menu don't print save notices automatically.
		settings_errors();
		?>
		<div class="blankless-intro">
			<p><?php esc_html_e( 'Choose a pattern for each post type. New posts of that type open with its blocks already in place. Choose “No default” to keep the normal empty editor.', 'blankless' ); ?></p>
			<p>
				<?php
				printf(
					/* translators: 1: example Saved Pattern slug, 2: example registered pattern name. */
					esc_html__( 'Each list shows patterns saved in the Site Editor, then patterns your theme or plugins register in code, with the slug after each name, such as %1$s or %2$s. A pattern saved in the Site Editor takes priority over one in code with the same slug.', 'blankless' ),
					'<code>staff-profile</code>',
					'<code>mytheme/staff-profile</code>'
				);
				?>
			</p>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'blankless_group' ); ?>
			<?php $options = get_pattern_options(); ?>
			<table class="widefat striped blankless-table">
				<thead>
					<tr>
						<th class="column-type"><?php esc_html_e( 'Post type', 'blankless' ); ?></th>
						<th><?php esc_html_e( 'Pattern', 'blankless' ); ?></th>
						<th class="column-status"><?php esc_html_e( 'Status', 'blankless' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php
				foreach ( $rows as $type_slug => $row ) :
					$field_id = 'blankless-' . $type_slug;
					?>
					<tr>
						<td>
							<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $row['label'] ); ?></label>
							<code><?php echo esc_html( $type_slug ); ?></code>
						</td>
						<td>
							<?php render_pattern_select( $field_id, OPTION_KEY . '[' . $type_slug . ']', $row, $options ); ?>
						</td>
						<td><?php echo wp_kses_post( render_pattern_status( $row ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * All public post types the plugin can target.
 *
 * @return array<string, WP_Post_Type>
 */
function get_manageable_post_types(): array {
	$post_types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $post_types['attachment'], $post_types['wp_block'] );
	return $post_types;
}

/**
 * The saved settings per post type, ignoring malformed entries.
 *
 * @return array<string, array{slug: string, pattern_id: int}>
 */
function get_saved_settings(): array {
	$saved = get_option( OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		return array();
	}

	$settings = array();
	foreach ( $saved as $post_type => $entry ) {
		if ( ! is_string( $post_type ) || ! is_array( $entry ) || ! isset( $entry['slug'] ) || ! is_string( $entry['slug'] ) || '' === $entry['slug'] ) {
			continue;
		}

		$settings[ $post_type ] = array(
			'slug'       => $entry['slug'],
			'pattern_id' => isset( $entry['pattern_id'] ) ? absint( $entry['pattern_id'] ) : 0,
		);
	}

	return $settings;
}

/**
 * The slug to show for a saved setting: a renamed linked pattern's current slug, so saving again keeps the link.
 *
 * @param array{slug: string, pattern_id: int} $entry One post type's saved setting.
 * @return string
 */
function current_slug( array $entry ): string {
	$linked = $entry['pattern_id'] > 0 ? get_post( $entry['pattern_id'] ) : null;
	if ( $linked instanceof WP_Post && 'wp_block' === $linked->post_type && 'publish' === $linked->post_status ) {
		return $linked->post_name;
	}
	return $entry['slug'];
}

/**
 * The ID of the published Saved Pattern with this slug, or 0 when there is none.
 *
 * @param string $slug Pattern slug.
 * @return int
 */
function find_saved_pattern_id( string $slug ): int {
	$db = get_page_by_path( $slug, OBJECT, 'wp_block' );
	return $db instanceof WP_Post && 'publish' === $db->post_status ? $db->ID : 0;
}

/**
 * Read a string field from a registered pattern array.
 *
 * @param array<mixed> $pattern Registered pattern properties.
 * @param string       $key     Field name, e.g. 'name', 'title' or 'content'.
 * @return string The field value, or an empty string when missing or not a string.
 */
function pattern_field( array $pattern, string $key ): string {
	return isset( $pattern[ $key ] ) && is_string( $pattern[ $key ] ) ? $pattern[ $key ] : '';
}

/**
 * Locate the pattern a configured slug refers to.
 *
 * Resolution order:
 *   1. The published Saved Pattern (wp_block) recorded when the settings were saved.
 *   2. File-registered pattern, matched by full registered name.
 *   3. File-registered pattern, matched by the slug portion of the name.
 *
 * Saved Patterns are never looked up by slug here, so one published after the
 * settings were saved can't replace the pattern an administrator chose.
 *
 * @param string $slug       Configured pattern slug or registered name.
 * @param int    $pattern_id Saved Pattern ID recorded at save time, or 0.
 * @return array{source: string, content: string, id: int, title: string}|null Source is 'database' or 'file'.
 */
function locate_pattern( string $slug, int $pattern_id ): ?array {
	if ( '' === $slug ) {
		return null;
	}

	$db = $pattern_id > 0 ? get_post( $pattern_id ) : null;
	if ( $db instanceof WP_Post && 'wp_block' === $db->post_type && 'publish' === $db->post_status && '' !== $db->post_content ) {
		return array(
			'source'  => 'database',
			'content' => $db->post_content,
			'id'      => $db->ID,
			'title'   => $db->post_title,
		);
	}

	$registry = WP_Block_Patterns_Registry::get_instance();

	$file = $registry->get_registered( $slug );
	if ( is_array( $file ) && '' !== pattern_field( $file, 'content' ) ) {
		return array(
			'source'  => 'file',
			'content' => pattern_field( $file, 'content' ),
			'id'      => 0,
			'title'   => pattern_field( $file, 'title' ),
		);
	}

	foreach ( $registry->get_all_registered() as $pattern ) {
		$parts = explode( '/', pattern_field( $pattern, 'name' ) );
		if ( end( $parts ) === $slug && '' !== pattern_field( $pattern, 'content' ) ) {
			return array(
				'source'  => 'file',
				'content' => pattern_field( $pattern, 'content' ),
				'id'      => 0,
				'title'   => pattern_field( $pattern, 'title' ),
			);
		}
	}

	return null;
}

/**
 * Describe one post type's default: what it's set to, what matched, and anything that needs attention.
 *
 * Shared by the settings screen, the abilities and the WP-CLI command, so all three report the same status.
 *
 * @param string                                              $post_type Post type key.
 * @param WP_Post_Type                                        $obj       Post type object.
 * @param array<string, array{slug: string, pattern_id: int}> $settings  Saved settings.
 * @return array{post_type: string, label: string, slug: string, status: string, pattern_id: int, pattern_title: string, pending_pattern_id: int, template: string}
 *     Status is 'not-set', 'saved', 'code' or 'not-found'. pending_pattern_id is a published Saved Pattern
 *     with this slug that isn't linked yet (saving again links it), or 0. Template is 'none', 'unlocked'
 *     or 'locked': whether the post type also declares a block template in code.
 */
function describe_default( string $post_type, WP_Post_Type $obj, array $settings ): array {
	$entry   = $settings[ $post_type ] ?? null;
	$slug    = null === $entry ? '' : current_slug( $entry );
	$pattern = null === $entry ? null : locate_pattern( $entry['slug'], $entry['pattern_id'] );

	if ( null === $entry ) {
		$status = 'not-set';
	} elseif ( null === $pattern ) {
		$status = 'not-found';
	} else {
		$status = 'database' === $pattern['source'] ? 'saved' : 'code';
	}

	$pending = 0;
	if ( null !== $entry ) {
		$found   = find_saved_pattern_id( $slug );
		$pending = $found !== $entry['pattern_id'] ? $found : 0;
	}

	$template = 'none';
	if ( is_array( $obj->template ) && array() !== $obj->template ) {
		$template = empty( $obj->template_lock ) ? 'unlocked' : 'locked';
	}

	return array(
		'post_type'          => $post_type,
		'label'              => is_string( $obj->labels->singular_name ?? null ) ? $obj->labels->singular_name : $obj->label,
		'slug'               => $slug,
		'status'             => $status,
		'pattern_id'         => null !== $pattern ? $pattern['id'] : 0,
		'pattern_title'      => null !== $pattern ? $pattern['title'] : '',
		'pending_pattern_id' => $pending,
		'template'           => $template,
	);
}

/**
 * Set or clear one post type's default, the way saving the settings screen does.
 *
 * @param string $post_type Post type key.
 * @param string $slug      Pattern slug or registered name. Empty clears the default.
 * @return array<string, mixed>|WP_Error The post type's new description, see describe_default().
 */
function set_default( string $post_type, string $slug ) {
	$post_types = get_manageable_post_types();
	if ( ! isset( $post_types[ $post_type ] ) ) {
		return new WP_Error(
			'blankless_invalid_post_type',
			sprintf(
				/* translators: %s: post type key. */
				__( '"%s" is not a public post type that Blankless can set a default for.', 'blankless' ),
				$post_type
			),
			array( 'status' => 400 )
		);
	}

	// Rebuild the settings screen's form: every current slug, with this post type's replaced.
	$form = array();
	foreach ( get_saved_settings() as $type => $entry ) {
		$form[ $type ] = current_slug( $entry );
	}
	$form[ $post_type ] = $slug;

	update_option( OPTION_KEY, sanitize_settings( $form ) );

	return describe_default( $post_type, $post_types[ $post_type ], get_saved_settings() );
}

/**
 * Build the Status cell for one row of the settings table.
 *
 * Returns safe HTML; caller should still pass through wp_kses_post() when echoing.
 *
 * @param array<string, mixed> $row A post type's description from describe_default().
 * @return string
 */
function render_pattern_status( array $row ): string {
	switch ( $row['status'] ) {
		case 'not-set':
			return '<span class="blankless-status is-unset">' . esc_html__( 'Not set', 'blankless' ) . '</span>';

		case 'not-found':
			$html = '<span class="blankless-status is-missing">' . esc_html__( 'Not found', 'blankless' ) . '</span>';
			break;

		case 'code':
			$html = '<span class="blankless-status is-found">' . esc_html__( 'In Code', 'blankless' ) . '</span>';
			break;

		default:
			$label = wp_is_block_theme()
				? __( 'Saved in Site Editor', 'blankless' )
				: __( 'Saved in Patterns', 'blankless' );

			$html = '<span class="blankless-status is-found">' . esc_html( $label ) . '</span>';

			$edit_url = pattern_edit_url( (int) $row['pattern_id'] );
			if ( '' !== $edit_url ) {
				$html .= sprintf(
					' <a class="blankless-edit" href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
					esc_url( $edit_url ),
					esc_html__( 'Edit', 'blankless' ),
					esc_html( $row['pattern_title'] )
				);
			}
	}

	if ( $row['pending_pattern_id'] > 0 ) {
		$html .= '<span class="blankless-note">' . esc_html__( 'A Saved Pattern now has this slug. Save changes to use it.', 'blankless' ) . '</span>';
	}

	if ( 'locked' === $row['template'] ) {
		$html .= '<span class="blankless-note">' . esc_html__( 'This post type also has a locked block template in code. The editor may say the content doesn\'t match it.', 'blankless' ) . '</span>';
	} elseif ( 'unlocked' === $row['template'] ) {
		$html .= '<span class="blankless-note">' . esc_html__( 'This post type also has a block template in code. The pattern is used instead.', 'blankless' ) . '</span>';
	}

	return $html;
}

/**
 * Where to edit a Saved Pattern: the Site Editor on block themes, the post editor otherwise.
 *
 * @param int $pattern_id Saved Pattern (wp_block) post ID.
 * @return string Edit URL, or an empty string when the current user can't edit it.
 */
function pattern_edit_url( int $pattern_id ): string {
	if ( ! current_user_can( 'edit_post', $pattern_id ) ) {
		return '';
	}

	if ( wp_is_block_theme() ) {
		return add_query_arg(
			array(
				'postType' => 'wp_block',
				'postId'   => $pattern_id,
				'canvas'   => 'edit',
			),
			admin_url( 'site-editor.php' )
		);
	}

	return (string) get_edit_post_link( $pattern_id, 'raw' );
}

/**
 * Whether a registered pattern makes sense as a post's starting content.
 *
 * Leaves out patterns hidden from the inserter (themes use these for templates)
 * and patterns made for one specific block, such as Query Loop layouts or
 * navigation overlays. Starter patterns, which target core/post-content, stay.
 * This only narrows the dropdown: WP-CLI and the abilities accept any registered pattern name.
 *
 * @param array<mixed> $pattern Registered pattern properties.
 */
function is_suggestible_pattern( array $pattern ): bool {
	if ( isset( $pattern['inserter'] ) && false === $pattern['inserter'] ) {
		return false;
	}

	$block_types = $pattern['blockTypes'] ?? array();
	if ( is_array( $block_types ) && array() !== $block_types ) {
		return in_array( 'core/post-content', $block_types, true );
	}

	return true;
}

/**
 * Every pattern to offer in the dropdowns: published Saved Patterns first, then patterns registered in code.
 *
 * A registered pattern whose full name equals a Saved Pattern's slug is left out, since the Saved Pattern wins.
 *
 * @return array<string, array{title: string, source: string}> Keyed by slug or registered name. Source is 'saved' or 'code'.
 */
function get_pattern_options(): array {
	$options = array();

	// Page through Saved Patterns in batches so a large library isn't cut off.
	$page = 1;
	do {
		$db_patterns = get_posts(
			array(
				'post_type'              => 'wp_block',
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'paged'                  => $page,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $db_patterns as $db_pattern ) {
			$options[ $db_pattern->post_name ] = array(
				'title'  => $db_pattern->post_title,
				'source' => 'saved',
			);
		}
		++$page;
	} while ( 100 === count( $db_patterns ) );

	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
		$name = pattern_field( $pattern, 'name' );
		if ( '' !== $name && ! isset( $options[ $name ] ) && is_suggestible_pattern( $pattern ) ) {
			$title            = pattern_field( $pattern, 'title' );
			$options[ $name ] = array(
				'title'  => '' !== $title ? $title : $name,
				'source' => 'code',
			);
		}
	}

	return $options;
}

/**
 * Output the pattern dropdown for one post type.
 *
 * Options are grouped by where the pattern lives and show its slug, so it's
 * clear what will be saved. A current setting that isn't one of the listed
 * options (a short slug, a pattern left out of the list, or one that no longer
 * exists) is kept as its own selected option, so saving never changes it silently.
 *
 * @param string                                              $field_id HTML id of the select.
 * @param string                                              $name     Form field name.
 * @param array<string, mixed>                                $row      The post type's description from describe_default().
 * @param array<string, array{title: string, source: string}> $options  Patterns from get_pattern_options().
 */
function render_pattern_select( string $field_id, string $name, array $row, array $options ): void {
	$current = (string) $row['slug'];
	$groups  = array(
		'saved' => wp_is_block_theme() ? __( 'Saved in Site Editor', 'blankless' ) : __( 'Saved in Patterns', 'blankless' ),
		'code'  => __( 'In Code (theme and plugins)', 'blankless' ),
	);

	printf( '<select id="%1$s" name="%2$s">', esc_attr( $field_id ), esc_attr( $name ) );
	printf( '<option value=""%1$s>%2$s</option>', selected( $current, '', false ), esc_html__( '— No default —', 'blankless' ) );

	if ( '' !== $current && ! isset( $options[ $current ] ) ) {
		$label = 'not-found' === $row['status']
			/* translators: %s: pattern slug. */
			? sprintf( __( '%s (not found)', 'blankless' ), $current )
			: sprintf( '%1$s (%2$s)', '' !== $row['pattern_title'] ? $row['pattern_title'] : $current, $current );
		printf(
			'<optgroup label="%1$s"><option value="%2$s" selected>%3$s</option></optgroup>',
			esc_attr__( 'Current setting', 'blankless' ),
			esc_attr( $current ),
			esc_html( $label )
		);
	}

	foreach ( $groups as $source => $group_label ) {
		$items = array_filter( $options, static fn( array $option ): bool => $source === $option['source'] );
		if ( array() === $items ) {
			continue;
		}
		printf( '<optgroup label="%s">', esc_attr( $group_label ) );
		foreach ( $items as $value => $option ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( $current, (string) $value, false ),
				esc_html( sprintf( '%1$s (%2$s)', $option['title'], $value ) )
			);
		}
		echo '</optgroup>';
	}

	echo '</select>';
}

/**
 * Add a Settings link to the plugin's row on the Plugins screen.
 *
 * @param array<string|int, string> $links Existing action links.
 * @return array<string|int, string>
 */
function add_settings_link( array $links ): array {
	$settings = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( admin_url( 'themes.php?page=blankless' ) ),
		esc_html__( 'Settings', 'blankless' )
	);
	array_unshift( $links, $settings );
	return $links;
}

// ---------------------------------------------------------------------------
// Default content filter
// ---------------------------------------------------------------------------

/**
 * Pre-populate a new post with the pattern configured for its post type.
 *
 * Content already supplied (e.g. via the `content` query arg or an earlier
 * filter) is left untouched.
 *
 * @param mixed   $content Default post content.
 * @param WP_Post $post    The auto-draft being created.
 * @return mixed
 */
function filter_default_content( $content, $post ) {
	if ( ! $post instanceof WP_Post || ( is_string( $content ) && '' !== trim( $content ) ) ) {
		return $content;
	}

	$setting = get_saved_settings()[ $post->post_type ] ?? null;
	$pattern = null === $setting ? null : locate_pattern( $setting['slug'], $setting['pattern_id'] );

	/**
	 * Filters the block markup a new, empty post starts with.
	 *
	 * Runs for every new post, including post types with no default set, so code
	 * can supply or change the starting content, for example per user or per
	 * query arg. Return an empty string to leave the post empty.
	 *
	 * @since 1.1.0
	 *
	 * @param string     $markup  The matched pattern's block markup, or an empty string when none matched.
	 * @param WP_Post    $post    The auto-draft being created.
	 * @param array|null $pattern The matched pattern: source ('database' or 'file'), content, id, title. Null when none matched.
	 */
	$markup = apply_filters( 'blankless_default_content', null === $pattern ? '' : $pattern['content'], $post, $pattern );

	return is_string( $markup ) && '' !== $markup ? $markup : $content;
}
