<?php
/**
 * Integration tests, run inside a disposable WordPress install with Blankless active:
 *
 *     wp eval-file tests/run.php
 *
 * Exits non-zero when any check fails. Covers WordPress 6.5+; Abilities API
 * checks run on 6.9+ and required_capabilities checks on 7.2+.
 *
 * @package Blankless
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test output.

declare(strict_types=1);

use function Blankless\describe_default;
use function Blankless\get_manageable_post_types;
use function Blankless\get_pattern_options;
use function Blankless\get_saved_settings;
use function Blankless\render_settings_page;
use function Blankless\set_default;

// wp eval-file runs this file inside a function, so shared state lives in \$GLOBALS.
$GLOBALS['blankless_failures'] = 0;
$blankless_notices  = array();

/**
 * Record one check.
 *
 * @param string $label     What is checked.
 * @param bool   $condition Whether it passed.
 * @param mixed  $detail    Shown on failure.
 */
function blankless_check( string $label, bool $condition, $detail = null ): void {
	if ( $condition ) {
		WP_CLI::log( "  ok    $label" );
		return;
	}
	++$GLOBALS['blankless_failures'];
	WP_CLI::log( "  FAIL  $label" . ( null === $detail ? '' : ' -> ' . wp_json_encode( $detail ) ) );
}

/**
 * The description of one post type's default.
 *
 * @param string $post_type Post type key.
 * @return array<string, mixed>
 */
function blankless_row( string $post_type ): array {
	return describe_default( $post_type, get_manageable_post_types()[ $post_type ], get_saved_settings() );
}

/**
 * Content a brand-new post of this type starts with.
 *
 * @param string $post_type Post type key.
 */
function blankless_new_content( string $post_type ): string {
	return get_default_post_to_edit( $post_type, true )->post_content;
}

add_action(
	'doing_it_wrong_run',
	static function ( $fn, $message ) use ( &$blankless_notices ) {
		$blankless_notices[] = $fn . ': ' . wp_strip_all_tags( (string) $message );
	},
	10,
	2
);
foreach ( array( 'deprecated_function_run', 'deprecated_argument_run', 'deprecated_hook_run' ) as $blankless_hook ) {
	add_action(
		$blankless_hook,
		static function ( $fn ) use ( &$blankless_notices, $blankless_hook ) {
			$blankless_notices[] = $blankless_hook . ': ' . $fn;
		}
	);
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

$blankless_wp = get_bloginfo( 'version' );
WP_CLI::log( "WordPress $blankless_wp" );

// ---------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------

delete_option( 'blankless' );
wp_set_current_user( 1 );

$blankless_markup = static fn( string $text ): string => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';

register_block_pattern(
	'blanklesstest/hero',
	array(
		'title'   => 'Hero',
		'content' => $blankless_markup( 'Hero' ),
	)
);
register_block_pattern(
	'blanklesstest/starter',
	array(
		'title'      => 'Starter',
		'content'    => $blankless_markup( 'Starter' ),
		'blockTypes' => array( 'core/post-content' ),
	)
);
register_block_pattern(
	'blanklesstest/hidden',
	array(
		'title'    => 'Hidden',
		'content'  => $blankless_markup( 'Hidden' ),
		'inserter' => false,
	)
);
register_block_pattern(
	'blanklesstest/query-layout',
	array(
		'title'      => 'Query layout',
		'content'    => $blankless_markup( 'Query' ),
		'blockTypes' => array( 'core/query' ),
	)
);

register_post_type(
	'blanklesstest_book',
	array(
		'public'        => true,
		'label'         => 'Books',
		'show_in_rest'  => true,
		'template'      => array( array( 'core/paragraph' ) ),
		'template_lock' => 'all',
	)
);

$blankless_saved_id = wp_insert_post(
	array(
		'post_type'    => 'wp_block',
		'post_status'  => 'publish',
		'post_title'   => 'Staff profile',
		'post_name'    => 'blanklesstest-staff',
		'post_content' => $blankless_markup( 'Staff' ),
	)
);

// ---------------------------------------------------------------------------
// Setting defaults
// ---------------------------------------------------------------------------

WP_CLI::log( 'Setting defaults' );

$blankless_r = set_default( 'post', 'blanklesstest-staff' );
blankless_check( 'Saved Pattern is linked by ID', 'saved' === $blankless_r['status'] && $blankless_saved_id === $blankless_r['pattern_id'], $blankless_r );

$blankless_r = set_default( 'page', 'hero' );
blankless_check( 'registered pattern matches by slug suffix', 'code' === $blankless_r['status'] && 'Hero' === $blankless_r['pattern_title'], $blankless_r );

$blankless_r = set_default( 'page', '<b>blanklesstest/hero</b>' );
blankless_check( 'tags are stripped from slugs', 'blanklesstest/hero' === $blankless_r['slug'], $blankless_r );

$blankless_r = set_default( 'attachment', 'hero' );
blankless_check( 'non-public post type is rejected', is_wp_error( $blankless_r ) && 'blankless_invalid_post_type' === $blankless_r->get_error_code() );

wp_update_post(
	array(
		'ID'        => $blankless_saved_id,
		'post_name' => 'blanklesstest-staff-renamed',
	)
);
set_default( 'page', 'hero' );
$blankless_r = blankless_row( 'post' );
blankless_check( 'renamed Saved Pattern stays linked when another default is saved', 'saved' === $blankless_r['status'] && 'blanklesstest-staff-renamed' === $blankless_r['slug'], $blankless_r );

$blankless_r = set_default( 'page', 'blanklesstest-promo' );
blankless_check( 'unknown slug is saved as not-found', 'not-found' === $blankless_r['status'] && 0 === $blankless_r['pending_pattern_id'], $blankless_r );

$blankless_promo_id = wp_insert_post(
	array(
		'post_type'    => 'wp_block',
		'post_status'  => 'publish',
		'post_title'   => 'Promo',
		'post_name'    => 'blanklesstest-promo',
		'post_content' => $blankless_markup( 'Promo' ),
	)
);
$blankless_r = blankless_row( 'page' );
blankless_check( 'Saved Pattern published later is pending, not used', 'not-found' === $blankless_r['status'] && $blankless_promo_id === $blankless_r['pending_pattern_id'], $blankless_r );

$blankless_r = set_default( 'page', 'blanklesstest-promo' );
blankless_check( 'saving again links the pending pattern', 'saved' === $blankless_r['status'] && 0 === $blankless_r['pending_pattern_id'], $blankless_r );

$blankless_r = set_default( 'blanklesstest_book', 'starter' );
blankless_check( 'locked post type template is reported', 'locked' === $blankless_r['template'], $blankless_r );
blankless_check( 'post without a template reports none', 'none' === blankless_row( 'post' )['template'] );

// ---------------------------------------------------------------------------
// Suggestions
// ---------------------------------------------------------------------------

WP_CLI::log( 'Suggestions' );

for ( $blankless_i = 0; $blankless_i < 101; $blankless_i++ ) {
	wp_insert_post(
		array(
			'post_type'    => 'wp_block',
			'post_status'  => 'publish',
			'post_title'   => 'Bulk ' . $blankless_i,
			'post_name'    => 'blanklesstest-bulk-' . $blankless_i,
			'post_content' => $blankless_markup( 'Bulk' ),
		)
	);
}

$blankless_options = get_pattern_options();
blankless_check( 'more than 100 Saved Patterns are all offered', isset( $blankless_options['blanklesstest-bulk-0'], $blankless_options['blanklesstest-bulk-100'], $blankless_options['blanklesstest-promo'] ) );
blankless_check( 'plain registered pattern is offered', isset( $blankless_options['blanklesstest/hero'] ) );
blankless_check( 'core/post-content starter pattern is offered', isset( $blankless_options['blanklesstest/starter'] ) );
blankless_check( 'pattern hidden from the inserter is not offered', ! isset( $blankless_options['blanklesstest/hidden'] ) );
blankless_check( 'pattern for another block type is not offered', ! isset( $blankless_options['blanklesstest/query-layout'] ) );

$blankless_r = set_default( 'blanklesstest_book', 'blanklesstest/hidden' );
blankless_check( 'a hidden pattern can still be set by name', 'code' === $blankless_r['status'], $blankless_r );
set_default( 'blanklesstest_book', 'starter' );

// ---------------------------------------------------------------------------
// New post content
// ---------------------------------------------------------------------------

WP_CLI::log( 'New post content' );

blankless_check( 'new post starts from its Saved Pattern', $blankless_markup( 'Staff' ) === blankless_new_content( 'post' ) );
blankless_check( 'new custom post type starts from its registered pattern', $blankless_markup( 'Starter' ) === blankless_new_content( 'blanklesstest_book' ) );
blankless_check( 'content already supplied is kept', 'keep' === apply_filters( 'default_content', 'keep', get_post( $blankless_saved_id ) ) );

$blankless_filter = static function ( string $markup, WP_Post $post ): string {
	return 'post' === $post->post_type ? '' : 'Filtered ' . $markup;
};
add_filter( 'blankless_default_content', $blankless_filter, 10, 2 );
blankless_check( 'blankless_default_content can leave a post empty', '' === blankless_new_content( 'post' ) );
blankless_check( 'blankless_default_content can change the markup', 'Filtered ' . $blankless_markup( 'Starter' ) === blankless_new_content( 'blanklesstest_book' ) );
remove_filter( 'blankless_default_content', $blankless_filter, 10 );

// ---------------------------------------------------------------------------
// Settings screen
// ---------------------------------------------------------------------------

WP_CLI::log( 'Settings screen' );

$blankless_allowed = apply_filters( 'allowed_options', array() );
blankless_check( 'setting is registered for options.php', in_array( 'blankless', $blankless_allowed['blankless_group'] ?? array(), true ) );

wp_trash_post( $blankless_promo_id );
ob_start();
render_settings_page();
$blankless_html = (string) ob_get_clean();
blankless_check( 'unmatched slug shows a warning naming the post type', (bool) preg_match( '/notice-warning.*No pattern matches.*Page/s', $blankless_html ) );
blankless_check( 'locked template note is shown', str_contains( $blankless_html, 'locked block template' ) );
blankless_check( 'each post type gets a dropdown, not a text field', str_contains( $blankless_html, '<select id="blankless-post" name="blankless[post]">' ) && ! str_contains( $blankless_html, 'type="text"' ) );
blankless_check( 'dropdown groups Saved Patterns and patterns in code', str_contains( $blankless_html, '<optgroup label="In Code (theme and plugins)">' ) && (bool) preg_match( '/<optgroup label="Saved in (Site Editor|Patterns)">/', $blankless_html ) );
blankless_check( 'dropdown shows title and slug', str_contains( $blankless_html, '>Starter (blanklesstest/starter)</option>' ) );
blankless_check( 'dropdown leaves out hidden patterns', ! str_contains( $blankless_html, 'blanklesstest/hidden' ) );
blankless_check( 'linked Saved Pattern is preselected', str_contains( $blankless_html, '<option value="blanklesstest-staff-renamed" selected=\'selected\'>' ) );
blankless_check( 'short slug is kept as a selected current setting', (bool) preg_match( '#<optgroup label="Current setting"><option value="starter" selected>Starter \\(starter\\)</option>#', $blankless_html ) );
blankless_check( 'unmatched slug is kept and marked not found', str_contains( $blankless_html, '<option value="blanklesstest-promo" selected>blanklesstest-promo (not found)</option>' ) );

// ---------------------------------------------------------------------------
// Abilities API (WordPress 6.9+)
// ---------------------------------------------------------------------------

if ( function_exists( 'wp_get_ability' ) ) {
	WP_CLI::log( 'Abilities API' );

	$blankless_set = wp_get_ability( 'blankless/set-default' );
	blankless_check( 'all three abilities are registered', null !== $blankless_set && null !== wp_get_ability( 'blankless/get-defaults' ) && null !== wp_get_ability( 'blankless/list-patterns' ) );

	if ( method_exists( 'WP_Ability', 'get_required_capabilities' ) ) {
		blankless_check( '7.2+: required_capabilities is declared', array( 'manage_options' ) === $blankless_set->get_required_capabilities() );
	}

	$blankless_r = wp_get_ability( 'blankless/get-defaults' )->execute();
	blankless_check( 'get-defaults lists post types', is_array( $blankless_r ) && in_array( 'post', wp_list_pluck( $blankless_r, 'post_type' ), true ), $blankless_r );

	$blankless_r = wp_get_ability( 'blankless/list-patterns' )->execute();
	$blankless_slugs = is_array( $blankless_r ) ? wp_list_pluck( $blankless_r, 'slug' ) : array();
	blankless_check( 'list-patterns matches the dropdown', in_array( 'blanklesstest/starter', $blankless_slugs, true ) && ! in_array( 'blanklesstest/hidden', $blankless_slugs, true ) );

	$blankless_r = $blankless_set->execute(
		array(
			'post_type' => 'page',
			'slug'      => 'hero',
			'extra'     => 1,
		)
	);
	blankless_check( 'set-default rejects unknown input properties', is_wp_error( $blankless_r ) );

	$blankless_req = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/blankless/set-default/run' );
	$blankless_req->set_header( 'Content-Type', 'application/json' );
	$blankless_req->set_body(
		(string) wp_json_encode(
			array(
				'input' => array(
					'post_type' => 'page',
					'slug'      => 'blanklesstest/hero',
				),
			)
		)
	);
	$blankless_res = rest_do_request( $blankless_req );
	blankless_check( 'set-default runs over REST with POST', 200 === $blankless_res->get_status() && 'code' === ( $blankless_res->get_data()['status'] ?? '' ), $blankless_res->get_data() );

	$blankless_res = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/blankless/get-defaults/run' ) );
	blankless_check( 'get-defaults runs over REST with GET', 200 === $blankless_res->get_status() );

	if ( wp_has_ability( 'core/settings-get' ) ) {
		$blankless_settings_get = wp_get_ability( 'core/settings-get' );
		$blankless_r = $blankless_settings_get->execute( array( 'fields' => array( 'blankless' ) ) );
		blankless_check( '7.2+: core/settings-get exposes the option', is_array( $blankless_r ) && isset( $blankless_r['blankless'] ), $blankless_r );
	}

	wp_set_current_user( 0 );
	blankless_check( 'set-default is denied to visitors', is_wp_error( $blankless_set->execute( array( 'post_type' => 'post', 'slug' => 'hero' ) ) ) );
	$blankless_res = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/blankless/get-defaults/run' ) );
	blankless_check( 'REST denies visitors', 401 === $blankless_res->get_status() );
	wp_set_current_user( 1 );
}

// ---------------------------------------------------------------------------

blankless_check( 'no _doing_it_wrong or deprecation notices', array() === $blankless_notices, $blankless_notices );

if ( $GLOBALS['blankless_failures'] > 0 ) {
	WP_CLI::error( $GLOBALS['blankless_failures'] . ' check(s) failed.' );
}
WP_CLI::success( 'All checks passed.' );
