<?php
/**
 * Abilities API integration: read and set the default pattern per post type.
 *
 * Lets AI agents and other Abilities API clients (REST, MCP) see what each
 * post type starts from, list the patterns it can use, and change the
 * default. The Abilities API arrived in WordPress 6.9; on older versions its
 * hooks never fire and nothing here runs.
 *
 * @package Blankless
 */

declare(strict_types=1);

namespace Blankless;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ABILITY_CATEGORY = 'blankless';

add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\\register_ability_category' );
add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\register_abilities' );

/**
 * The permission arguments every Blankless ability shares: administrators only.
 *
 * WordPress 7.2 checks declared `required_capabilities` itself and lists them
 * in discovery. Before 7.2 that argument is unknown and a permission callback
 * is required, so fall back to one that checks the same capability.
 *
 * @return array<string, mixed>
 */
function ability_permission_args(): array {
	if ( method_exists( 'WP_Ability', 'get_required_capabilities' ) ) {
		return array( 'required_capabilities' => array( 'manage_options' ) );
	}

	return array( 'permission_callback' => __NAMESPACE__ . '\\can_manage_defaults' );
}

/**
 * Permission callback for WordPress 6.9 to 7.1.
 */
function can_manage_defaults(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * Register the Blankless ability category.
 */
function register_ability_category(): void {
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}

	wp_register_ability_category(
		ABILITY_CATEGORY,
		array(
			'label'       => __( 'Blankless', 'blankless' ),
			'description' => __( 'Default block patterns that new posts of each post type start from.', 'blankless' ),
		)
	);
}

/**
 * Register the Blankless abilities.
 */
function register_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	$permission = ability_permission_args();

	// `public` (7.1+) marks the abilities for REST, MCP and AI clients; `show_in_rest` covers 6.9 and 7.0.
	$meta = array(
		'public'       => true,
		'show_in_rest' => true,
	);

	$default_schema = array(
		'type'       => 'object',
		'properties' => array(
			'post_type'          => array(
				'type'        => 'string',
				'description' => __( 'Post type key, e.g. post or page.', 'blankless' ),
			),
			'label'              => array(
				'type'        => 'string',
				'description' => __( 'Post type name as shown in the admin.', 'blankless' ),
			),
			'slug'               => array(
				'type'        => 'string',
				'description' => __( 'Configured pattern slug or registered pattern name. Empty when no default is set.', 'blankless' ),
			),
			'status'             => array(
				'type'        => 'string',
				'enum'        => array( 'not-set', 'saved', 'code', 'not-found' ),
				'description' => __( 'not-set: no default. saved: a Saved Pattern from the Site Editor. code: a pattern registered by a theme or plugin. not-found: the slug matches no pattern, so new posts start empty.', 'blankless' ),
			),
			'pattern_id'         => array(
				'type'        => 'integer',
				'description' => __( 'ID of the linked Saved Pattern (wp_block post), or 0.', 'blankless' ),
			),
			'pattern_title'      => array(
				'type'        => 'string',
				'description' => __( 'Title of the matched pattern, or an empty string.', 'blankless' ),
			),
			'pending_pattern_id' => array(
				'type'        => 'integer',
				'description' => __( 'ID of a published Saved Pattern that has this slug but is not linked yet, or 0. Setting the same slug again links it.', 'blankless' ),
			),
			'template'           => array(
				'type'        => 'string',
				'enum'        => array( 'none', 'unlocked', 'locked' ),
				'description' => __( 'Whether the post type also declares a block template in code. With a locked template the editor may report that the content does not match it.', 'blankless' ),
			),
		),
	);

	wp_register_ability(
		'blankless/get-defaults',
		array(
			'label'                 => __( 'Get default patterns', 'blankless' ),
			'description'           => __( 'Lists every public post type with the block pattern its new posts start from, and whether that pattern was found.', 'blankless' ),
			'category'              => ABILITY_CATEGORY,
			'output_schema'         => array(
				'type'  => 'array',
				'items' => $default_schema,
			),
			'execute_callback'      => __NAMESPACE__ . '\\execute_get_defaults',
			'meta'                  => $meta + array(
				'annotations' => array(
					'readonly'   => true,
					'idempotent' => true,
				),
			),
		) + $permission
	);

	wp_register_ability(
		'blankless/list-patterns',
		array(
			'label'                 => __( 'List available patterns', 'blankless' ),
			'description'           => __( 'Lists patterns suited to starting a new post: Saved Patterns from the Site Editor and patterns registered in code. Patterns hidden from the inserter or made for one specific block are left out, though blankless/set-default accepts any registered pattern name. A Saved Pattern takes priority over a registered pattern with the same slug.', 'blankless' ),
			'category'              => ABILITY_CATEGORY,
			'output_schema'         => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'   => array(
							'type'        => 'string',
							'description' => __( 'Value to pass as the slug to blankless/set-default.', 'blankless' ),
						),
						'title'  => array( 'type' => 'string' ),
						'source' => array(
							'type' => 'string',
							'enum' => array( 'saved', 'code' ),
						),
					),
				),
			),
			'execute_callback'      => __NAMESPACE__ . '\\execute_list_patterns',
			'meta'                  => $meta + array(
				'annotations' => array(
					'readonly'   => true,
					'idempotent' => true,
				),
			),
		) + $permission
	);

	wp_register_ability(
		'blankless/set-default',
		array(
			'label'                 => __( 'Set a default pattern', 'blankless' ),
			'description'           => __( 'Sets the block pattern that new posts of a post type start from, replacing any current default. Pass an empty slug to remove the default. Existing posts are not changed.', 'blankless' ),
			'category'              => ABILITY_CATEGORY,
			'input_schema'          => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type' => array(
						'type'        => 'string',
						'description' => __( 'Post type key, as returned by blankless/get-defaults.', 'blankless' ),
					),
					'slug'      => array(
						'type'        => 'string',
						'format'      => 'text-field',
						'description' => __( 'Pattern slug or registered name, as returned by blankless/list-patterns. An empty string removes the default.', 'blankless' ),
					),
				),
				'required'             => array( 'post_type', 'slug' ),
				'additionalProperties' => false,
			),
			'output_schema'         => $default_schema,
			'execute_callback'      => __NAMESPACE__ . '\\execute_set_default',
			'meta'                  => $meta + array(
				// Not destructive: it changes one setting, which can be set back. Core maps destructive abilities to REST DELETE.
				'annotations' => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		) + $permission
	);
}

/**
 * Execute blankless/get-defaults.
 *
 * @return list<array<string, mixed>>
 */
function execute_get_defaults(): array {
	$settings = get_saved_settings();
	$defaults = array();
	foreach ( get_manageable_post_types() as $post_type => $obj ) {
		$defaults[] = describe_default( $post_type, $obj, $settings );
	}
	return $defaults;
}

/**
 * Execute blankless/list-patterns.
 *
 * @return list<array{slug: string, title: string, source: string}>
 */
function execute_list_patterns(): array {
	$patterns = array();
	foreach ( get_pattern_options() as $slug => $option ) {
		$patterns[] = array(
			'slug'   => (string) $slug,
			'title'  => $option['title'],
			'source' => $option['source'],
		);
	}
	return $patterns;
}

/**
 * Execute blankless/set-default.
 *
 * Saves through the same sanitizer as the settings screen, so the slug is
 * linked to the Saved Pattern it names right now. On 6.9-7.1 the input isn't
 * sanitized against the schema first; set_default() checks the post type and
 * sanitize_settings() cleans the slug either way.
 *
 * @param mixed $input Input prepared against the input schema.
 * @return array<string, mixed>|WP_Error
 */
function execute_set_default( $input ) {
	$post_type = is_array( $input ) && is_string( $input['post_type'] ?? null ) ? $input['post_type'] : '';
	$slug      = is_array( $input ) && is_string( $input['slug'] ?? null ) ? $input['slug'] : '';

	return set_default( $post_type, $slug );
}
