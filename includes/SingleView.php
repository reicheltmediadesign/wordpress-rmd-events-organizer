<?php
/**
 * Adds dates, place and details to the page of a single event, so themes
 * need no special template.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer;

use RMD\EventsOrganizer\Render\EventRenderer;

defined( 'ABSPATH' ) || exit;

final class SingleView {

	public static function init(): void {
		add_filter( 'the_content', [ self::class, 'add_details' ], 20 );
		add_filter( 'previous_post_link', [ self::class, 'previous_link' ], 10, 4 );
		add_filter( 'next_post_link', [ self::class, 'next_link' ], 10, 4 );
	}

	/**
	 * Themes print links to the previous and next event below an event. The
	 * settings can switch each of them off.
	 *
	 * @param mixed $output Link as HTML.
	 * @param mixed $format Unused.
	 * @param mixed $link   Unused.
	 * @param mixed $post   The adjacent post.
	 * @return mixed
	 */
	public static function previous_link( $output, $format = '', $link = '', $post = null ) {
		return self::adjacent_link( $output, $post, 'nav_prev' );
	}

	/**
	 * @param mixed $output Link as HTML.
	 * @param mixed $format Unused.
	 * @param mixed $link   Unused.
	 * @param mixed $post   The adjacent post.
	 * @return mixed
	 */
	public static function next_link( $output, $format = '', $link = '', $post = null ) {
		return self::adjacent_link( $output, $post, 'nav_next' );
	}

	/**
	 * @param mixed  $output  Link as HTML.
	 * @param mixed  $post    The adjacent post.
	 * @param string $setting Key in the settings group "single".
	 * @return mixed
	 */
	private static function adjacent_link( $output, $post, string $setting ) {
		if ( ! $post instanceof \WP_Post || PostTypes::EVENT !== $post->post_type ) {
			return $output;
		}
		return empty( ( (array) Settings::get( 'single', [] ) )[ $setting ] ) ? '' : $output;
	}

	/**
	 * @param mixed $content
	 * @return mixed
	 */
	public static function add_details( $content ) {
		if ( ! is_string( $content ) || ! is_singular( PostTypes::EVENT ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( empty( ( (array) Settings::get( 'display', [] ) )['single_details'] ) ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		if ( get_queried_object_id() !== $post_id || false !== strpos( $content, 'rmd-eo-event ' ) ) {
			return $content;
		}

		// The date a visitor clicked in a list or calendar; it only selects what is shown on top.
		$date = isset( $_GET[ EventRenderer::DATE_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ EventRenderer::DATE_VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display option.

		return EventRenderer::render(
			$post_id,
			[
				'page' => true,
				'date' => $date,
			]
		) . $content;
	}
}
