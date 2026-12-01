<?php
/**
 * WP-CLI command: wp blankless.
 *
 * @package Blankless
 */

declare(strict_types=1);

namespace Blankless;

use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the default block pattern for each post type.
 *
 * ## EXAMPLES
 *
 *     # Show every post type's default.
 *     $ wp blankless list
 *
 *     # Start new pages from a Saved Pattern.
 *     $ wp blankless set page staff-profile
 *
 *     # Remove the default for posts.
 *     $ wp blankless clear post
 */
class CLI_Command {

	/**
	 * Lists each public post type with its default pattern and status.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		$settings = get_saved_settings();
		$rows     = array();
		foreach ( get_manageable_post_types() as $post_type => $obj ) {
			$rows[] = describe_default( $post_type, $obj, $settings );
		}

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			array( 'post_type', 'slug', 'status', 'pattern_id', 'pattern_title', 'pending_pattern_id', 'template' )
		);
	}

	/**
	 * Lists the patterns suggested for a default.
	 *
	 * Patterns hidden from the inserter or made for one specific block are left
	 * out, though `set` accepts any registered pattern name.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param list<string>          $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function patterns( array $args, array $assoc_args ): void {
		$rows = array();
		foreach ( get_pattern_options() as $slug => $option ) {
			$rows[] = array(
				'slug'   => (string) $slug,
				'title'  => $option['title'],
				'source' => $option['source'],
			);
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'slug', 'title', 'source' ) );
	}

	/**
	 * Sets the pattern new posts of a post type start from.
	 *
	 * ## OPTIONS
	 *
	 * <post_type>
	 * : Post type key, e.g. post or page.
	 *
	 * <slug>
	 * : Saved Pattern slug, or registered pattern name (full or the part after the slash).
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp blankless set page mytheme/staff-profile
	 *
	 * @param list<string> $args Positional arguments.
	 */
	public function set( array $args ): void {
		$this->save( $args[0], $args[1] );
	}

	/**
	 * Removes the default for a post type, so its new posts open empty.
	 *
	 * ## OPTIONS
	 *
	 * <post_type>
	 * : Post type key, e.g. post or page.
	 *
	 * @param list<string> $args Positional arguments.
	 */
	public function clear( array $args ): void {
		$this->save( $args[0], '' );
	}

	/**
	 * Save one default and report the result.
	 *
	 * @param string $post_type Post type key.
	 * @param string $slug      Pattern slug, or empty to clear.
	 */
	private function save( string $post_type, string $slug ): void {
		$row = set_default( $post_type, $slug );
		if ( is_wp_error( $row ) ) {
			WP_CLI::error( $row->get_error_message() );
		}

		switch ( $row['status'] ) {
			case 'not-set':
				WP_CLI::success( sprintf( '%s: default removed. New posts open empty.', $post_type ) );
				break;
			case 'not-found':
				WP_CLI::warning( sprintf( '%1$s: saved, but no pattern matches "%2$s". New posts open empty until one does.', $post_type, $row['slug'] ) );
				break;
			default:
				WP_CLI::success( sprintf( '%1$s: new posts start from "%2$s" (%3$s).', $post_type, $row['pattern_title'], 'saved' === $row['status'] ? 'Saved Pattern' : 'registered in code' ) );
		}
	}
}

WP_CLI::add_command( 'blankless', CLI_Command::class );
