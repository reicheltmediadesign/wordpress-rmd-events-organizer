<?php
/**
 * Registers the blocks from the built metadata collection and wires the
 * render callbacks to the renderers.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer;

use RMD\EventsOrganizer\Domain\Dates;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Look;
use RMD\EventsOrganizer\Domain\Settings as SettingsData;
use RMD\EventsOrganizer\Render\CalendarRenderer;
use RMD\EventsOrganizer\Render\EventRenderer;
use RMD\EventsOrganizer\Render\ListRenderer;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	/** Folder name => module the block belongs to ('' = always available). */
	public const NAMES = [
		'events'          => '',
		'event-details'   => '',
		'events-calendar' => Modules::CALENDAR,
		'market-dates'    => Modules::MARKETS,
	];

	public static function init(): void {
		add_action( 'init', [ self::class, 'register' ], 20 );
		add_action( 'enqueue_block_editor_assets', [ self::class, 'editor_translations' ] );
	}

	public static function register(): void {
		$path     = RMD_EO_DIR . 'build/blocks';
		$manifest = RMD_EO_DIR . 'build/blocks-manifest.php';

		if ( ! is_readable( $manifest ) ) {
			// Assets not built (development checkout without `npm run build`).
			add_action( 'admin_notices', [ self::class, 'missing_build_notice' ] );
			return;
		}

		wp_register_block_types_from_metadata_collection( $path, $manifest );

		foreach ( self::NAMES as $name => $module ) {
			if ( '' !== $module && ! Modules::is_on( $module ) ) {
				unregister_block_type( 'rmd/' . $name );
			}
		}
	}

	/**
	 * block.json's "textdomain" makes core call wp_set_script_translations()
	 * without a path, which only finds translations in WP_LANG_DIR. Point the
	 * editor scripts at the bundled languages/ folder instead.
	 */
	public static function editor_translations(): void {
		foreach ( array_keys( self::NAMES ) as $name ) {
			$handle = 'rmd-' . $name . '-editor-script';
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_set_script_translations( $handle, 'rmd-events-organizer', RMD_EO_DIR . 'languages' );
			}
		}
	}

	public static function missing_build_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'RMD Events Organizer: the built block files are missing. You probably installed the “Source code” download from GitHub. Please install the file rmd-events-organizer.zip from the release page instead (or run “npm install && npm run build” in a development checkout).', 'rmd-events-organizer' ) . '</p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Render callbacks (called from build/blocks/<name>/render.php)       */
	/* ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_events( array $attributes, string $kind = '' ): string {
		$html = ListRenderer::render(
			[
				'scope'            => sanitize_key( (string) ( $attributes['scope'] ?? 'upcoming' ) ),
				'limit'            => absint( $attributes['limit'] ?? 0 ),
				'kind'             => '' !== $kind ? $kind : sanitize_key( (string) ( $attributes['kind'] ?? '' ) ),
				'category'         => sanitize_text_field( (string) ( $attributes['category'] ?? '' ) ),
				'exclude_category' => sanitize_text_field( (string) ( $attributes['excludeCategory'] ?? '' ) ),
				'tag'              => sanitize_text_field( (string) ( $attributes['tag'] ?? '' ) ),
				'location'         => absint( $attributes['location'] ?? 0 ),
				'event_id'         => absint( $attributes['eventId'] ?? 0 ),
				'unique'           => ! empty( $attributes['unique'] ),
				'group'            => sanitize_key( (string) ( $attributes['group'] ?? '' ) ),
				'show'             => array_map( 'sanitize_key', (array) ( $attributes['show'] ?? [] ) ),
				'badge'            => ! isset( $attributes['badge'] ) || ! empty( $attributes['badge'] ),
				'pagination'       => ! empty( $attributes['pagination'] ),
				'pagination_prev'  => ! isset( $attributes['paginationPrev'] ) || ! empty( $attributes['paginationPrev'] ),
				'pagination_next'  => ! isset( $attributes['paginationNext'] ) || ! empty( $attributes['paginationNext'] ),
				'empty_text'       => sanitize_text_field( (string) ( $attributes['emptyText'] ?? '' ) ),
				'follow_day'       => empty( $attributes['isPreview'] ),
				'style'            => self::style( $attributes ),
				'colors'           => self::colors( $attributes ),
			]
		);
		// Calendar sheet and plain lists have no boxes: their colours paint the block itself.
		return self::wrap( $html, in_array( self::style( $attributes ), [ 'cards' ], true ) ? [] : self::colors( $attributes ) );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_market_dates( array $attributes ): string {
		return self::render_events( $attributes, Kinds::MARKET );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_events_calendar( array $attributes ): string {
		$month = (string) ( $attributes['month'] ?? '' );
		$html  = CalendarRenderer::render(
			[
				'size'     => sanitize_key( (string) ( $attributes['size'] ?? 'full' ) ),
				'style'    => self::style( $attributes ),
				'colors'   => self::colors( $attributes ),
				'month'    => Dates::is_valid_month( $month ) ? $month : '',
				'kind'     => sanitize_key( (string) ( $attributes['kind'] ?? '' ) ),
				'category' => sanitize_text_field( (string) ( $attributes['category'] ?? '' ) ),
				'tag'      => sanitize_text_field( (string) ( $attributes['tag'] ?? '' ) ),
				'location' => absint( $attributes['location'] ?? 0 ),
			]
		);
		return self::wrap( $html, in_array( self::style( $attributes ), [ 'plain' ], true ) ? self::colors( $attributes ) : [] );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_event_details( array $attributes ): string {
		$event_id = absint( $attributes['eventId'] ?? 0 );
		if ( 0 === $event_id && is_singular( PostTypes::EVENT ) ) {
			$event_id = (int) get_queried_object_id();
		}
		$style = self::style( $attributes );
		$html  = EventRenderer::render(
			$event_id,
			[
				'title'  => ! empty( $attributes['showTitle'] ),
				// A block without a chosen style shows the first one, not the setting for event pages.
				'style'  => '' !== $style ? $style : SettingsData::EVENT_STYLES[0],
				'colors' => self::colors( $attributes ),
			]
		);

		if ( '' === $html && ! empty( $attributes['isPreview'] ) ) {
			$html = '<p class="rmd-eo-editor-hint">' . esc_html__( 'Choose a published event in the block settings.', 'rmd-events-organizer' ) . '</p>';
		}
		return self::wrap( $html, 'plain' === $style ? self::colors( $attributes ) : [] );
	}

	/**
	 * The colours chosen for one block, as a layer for Domain\Look: background,
	 * text and links from the colour settings of the block editor, plus the
	 * accent colour. The editor preview drops them and sends them separately.
	 *
	 * @param array<string, mixed> $attributes
	 * @return array{background: string, text: string, accent: string, link: string, frame: bool|null}
	 */
	private static function colors( array $attributes ): array {
		$style = (array) ( $attributes['style'] ?? [] );
		$color = (array) ( $style['color'] ?? [] );
		$own   = [
			'background' => ! empty( $attributes['backgroundColor'] ) ? 'var:preset|color|' . $attributes['backgroundColor'] : ( $color['background'] ?? '' ),
			'text'       => ! empty( $attributes['textColor'] ) ? 'var:preset|color|' . $attributes['textColor'] : ( $color['text'] ?? '' ),
			'link'       => $style['elements']['link']['color']['text'] ?? '',
		];
		if ( ! empty( $attributes['previewColors'] ) && is_array( $attributes['previewColors'] ) ) {
			$own = array_intersect_key( $attributes['previewColors'], $own ) + $own;
		}
		$own['accent'] = $attributes['accentColor'] ?? '';

		return Look::layer(
			array_map(
				static function ( $value ): string {
					return is_string( $value ) ? self::preset_color( $value ) : '';
				},
				$own
			)
		);
	}

	/**
	 * Turns a colour of the palette ("var:preset|color|slug") into its value,
	 * so that readable text can be worked out for it.
	 */
	private static function preset_color( string $value ): string {
		if ( 0 !== strpos( $value, 'var:preset|color|' ) ) {
			return $value;
		}
		$slug = sanitize_key( substr( $value, strlen( 'var:preset|color|' ) ) );
		foreach ( (array) wp_get_global_settings( [ 'color', 'palette' ] ) as $palette ) {
			foreach ( (array) $palette as $entry ) {
				if ( is_array( $entry ) && ( $entry['slug'] ?? '' ) === $slug && '' !== Look::color( (string) ( $entry['color'] ?? '' ) ) ) {
					return (string) $entry['color'];
				}
			}
		}
		return 'var(--wp--preset--color--' . $slug . ')';
	}

	/**
	 * The style picked in the block sidebar ("is-style-…" in the class name).
	 * The editor preview drops the class name and sends the style separately.
	 *
	 * @param array<string, mixed> $attributes
	 */
	private static function style( array $attributes ): string {
		if ( ! empty( $attributes['previewStyle'] ) ) {
			return sanitize_key( (string) $attributes['previewStyle'] );
		}
		return 1 === preg_match( '/(?:^|\s)is-style-([a-z0-9-]+)/', (string) ( $attributes['className'] ?? '' ), $match ) ? $match[1] : '';
	}

	/**
	 * Adds the block wrapper (alignment, spacing, anchor). The colours of a
	 * block go to its boxes (see colors()); only a look without boxes paints
	 * the wrapper with them.
	 *
	 * @param array $colors Layer of Domain\Look to paint the wrapper with, empty for none.
	 */
	private static function wrap( string $html, array $colors = [] ): string {
		if ( '' === $html ) {
			return '';
		}
		$extra = [];
		$css   = '';
		$class = '';
		if ( '' !== ( $colors['background'] ?? '' ) ) {
			$css   .= 'background-color:' . $colors['background'] . ';';
			$class .= ' has-background';
		}
		if ( '' !== ( $colors['text'] ?? '' ) ) {
			$css   .= 'color:' . $colors['text'] . ';';
			$class .= ' has-text-color';
		}
		if ( '' !== $css ) {
			$extra = [
				'style' => $css,
				'class' => trim( $class ),
			];
		}
		return '<div ' . get_block_wrapper_attributes( $extra ) . '>' . $html . '</div>';
	}
}
