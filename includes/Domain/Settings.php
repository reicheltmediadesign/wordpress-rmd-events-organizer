<?php
/**
 * The only place that defines the shape of the stored settings. Free of
 * WordPress so it can be tested with plain PHPUnit.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Domain;

final class Settings {

	public const MODULES = [ 'locations', 'markets', 'calendar', 'migration' ];

	public const MIN_HORIZON = 6;
	public const MAX_HORIZON = 60;
	public const MAX_LIMIT   = 100;

	/** Default name of the form field the contact link fills (the subject field of Contact Form 7). */
	public const CONTACT_FIELD = 'your-subject';

	/** Query variables of WordPress that would break the contact page when used as field name. */
	private const RESERVED_FIELDS = [ 'name', 'p', 'page', 'paged', 'page_id', 'pagename', 's', 'm', 'w', 'cat', 'tag', 'author', 'year', 'monthnum', 'day', 'hour', 'minute', 'second', 'error', 'feed', 'post_type', 'attachment', 'preview', 'order', 'orderby', 'search', 'tb', 'embed', 'lang' ];

	/** Looks of lists, calendars and event details; the first one is the default. */
	public const LIST_STYLES     = [ 'default', 'cards', 'plain' ];
	public const CALENDAR_STYLES = [ 'default', 'tiles', 'plain' ];
	public const EVENT_STYLES    = [ 'default', 'banner', 'plain' ];

	/** Background of the box on event pages that lets the page show through. */
	public const TRANSPARENT = 'transparent';

	public static function defaults(): array {
		return [
			'modules'             => [
				'locations' => true,
				'markets'   => false,
				'calendar'  => true,
				'migration' => false,
			],
			'roles'               => [],
			'permalinks'          => [
				'event_slug'      => 'veranstaltungen',
				'location_slug'   => 'veranstaltungsorte',
				'location_public' => false,
			],
			'pages'               => [
				'events'  => 0,
				'markets' => 0,
				'contact' => 0,
			],
			'contact'             => [
				'field' => self::CONTACT_FIELD,
			],
			'display'             => [
				'list_limit'      => 10,
				'single_details'  => true,
				'single_style'    => 'default',
				'accent'          => '',
				'show_end_time'   => true,
				'structured_data' => true,
				'ics'             => true,
			],
			'single'              => [
				'badge'      => true,
				'frame'      => true,
				'background' => '',
				'text'       => '',
				'accent'     => '',
				'link'       => '',
			],
			'calendar'            => [
				'horizon_months' => 24,
			],
			'delete_on_uninstall' => false,
		];
	}

	/**
	 * Reads unknown data (stored option or form input). Invalid or missing
	 * values fall back to the given defaults; unknown keys are dropped.
	 *
	 * @param mixed      $raw      Raw value.
	 * @param array|null $defaults Defaults to fall back to (the WordPress layer passes translated slugs).
	 */
	public static function parse( $raw, ?array $defaults = null ): array {
		$defaults = $defaults ?? self::defaults();
		$raw      = is_array( $raw ) ? $raw : [];
		$result   = [];

		foreach ( $defaults as $key => $default ) {
			$value = $raw[ $key ] ?? null;
			if ( 'roles' === $key ) {
				$result[ $key ] = self::slugs( $value );
			} elseif ( is_array( $default ) ) {
				$value = is_array( $value ) ? $value : [];
				foreach ( $default as $sub_key => $sub_default ) {
					$result[ $key ][ $sub_key ] = self::scalar( $value[ $sub_key ] ?? null, $sub_default );
				}
			} else {
				$result[ $key ] = self::scalar( $value, $default );
			}
		}

		$result['display']['list_limit'] = max( 1, min( self::MAX_LIMIT, $result['display']['list_limit'] ) );
		if ( ! in_array( $result['display']['single_style'], self::EVENT_STYLES, true ) ) {
			$result['display']['single_style'] = self::EVENT_STYLES[0];
		}
		$result['display']['accent'] = self::hex_color( $result['display']['accent'] );
		if ( self::TRANSPARENT !== $result['single']['background'] ) {
			$result['single']['background'] = self::hex_color( $result['single']['background'] );
		}
		foreach ( [ 'text', 'accent', 'link' ] as $color_key ) {
			$result['single'][ $color_key ] = self::hex_color( $result['single'][ $color_key ] );
		}
		$result['calendar']['horizon_months'] = max( self::MIN_HORIZON, min( self::MAX_HORIZON, $result['calendar']['horizon_months'] ) );
		foreach ( [ 'event_slug', 'location_slug' ] as $slug_key ) {
			$slug                              = self::slug( $result['permalinks'][ $slug_key ] );
			$result['permalinks'][ $slug_key ] = '' === $slug ? $defaults['permalinks'][ $slug_key ] : $slug;
		}
		if ( $result['permalinks']['event_slug'] === $result['permalinks']['location_slug'] ) {
			$result['permalinks']['location_slug'] .= '-2';
		}
		foreach ( $result['pages'] as $page => $id ) {
			$result['pages'][ $page ] = max( 0, $id );
		}
		$result['contact']['field'] = self::field_name( $result['contact']['field'] );

		return $result;
	}

	/**
	 * Lowercase path made of letters, digits and "-", with "/" between
	 * segments ("termine/alle").
	 */
	public static function slug( string $value ): string {
		$value = strtolower( trim( $value ) );
		$value = (string) preg_replace( '/[^a-z0-9\/-]+/', '-', $value );
		$value = (string) preg_replace( '#-*/+-*#', '/', $value );
		$value = (string) preg_replace( '/-{2,}/', '-', $value );
		return substr( trim( $value, '/-' ), 0, 100 );
	}

	/**
	 * Name of a form field that can be filled through the address of a page
	 * ("your-subject"). Anything else, and names WordPress uses itself,
	 * fall back to the default.
	 */
	public static function field_name( string $value ): string {
		$value = trim( $value );
		if ( 1 !== preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,59}$/', $value ) || in_array( strtolower( $value ), self::RESERVED_FIELDS, true ) ) {
			return self::CONTACT_FIELD;
		}
		return $value;
	}

	/**
	 * A colour as "#rrggbb" in lower case, or '' for anything else.
	 */
	public static function hex_color( string $value ): string {
		$value = strtolower( trim( $value ) );
		if ( 1 === preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $short ) ) {
			return '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
		}
		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '';
	}

	/**
	 * Black or white, whichever is easier to read on the given "#rrggbb".
	 */
	public static function contrast_color( string $hex ): string {
		$hex = self::hex_color( $hex );
		if ( '' === $hex ) {
			return '#ffffff';
		}
		$luminance = 0.0;
		foreach ( [ 0.2126, 0.7152, 0.0722 ] as $index => $weight ) {
			$channel    = hexdec( substr( $hex, 1 + 2 * $index, 2 ) ) / 255;
			$luminance += $weight * ( $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4 );
		}
		return $luminance > 0.4 ? '#000000' : '#ffffff';
	}

	/**
	 * Custom properties for the box on event pages, as CSS declarations
	 * ("--rmd-eo-surface:#000;…"); '' when no colour is set.
	 *
	 * @param array $single The group "single" of the settings.
	 */
	public static function event_page_css( array $single ): string {
		$background = (string) ( $single['background'] ?? '' );
		$text       = self::hex_color( (string) ( $single['text'] ?? '' ) );
		$accent     = self::hex_color( (string) ( $single['accent'] ?? '' ) );
		$link       = self::hex_color( (string) ( $single['link'] ?? '' ) );
		$css        = '';

		if ( self::TRANSPARENT === $background ) {
			// Without a background of its own the box takes the text colour of the page.
			$css .= '--rmd-eo-surface:transparent;--rmd-eo-on-surface:' . ( '' !== $text ? $text : 'inherit' ) . ';';
		} elseif ( '' !== self::hex_color( $background ) ) {
			$background = self::hex_color( $background );
			$css       .= '--rmd-eo-surface:' . $background . ';--rmd-eo-on-surface:' . ( '' !== $text ? $text : self::contrast_color( $background ) ) . ';';
		} elseif ( '' !== $text ) {
			$css .= '--rmd-eo-on-surface:' . $text . ';';
		}
		if ( '' !== $accent ) {
			$css .= '--rmd-eo-accent:' . $accent . ';--rmd-eo-on-accent:' . self::contrast_color( $accent ) . ';';
		}
		if ( '' !== $link ) {
			$css .= '--rmd-eo-link:' . $link . ';';
		}
		return $css;
	}

	/**
	 * The given style when the list knows it, its first entry otherwise.
	 *
	 * @param list<string> $styles
	 */
	public static function style( string $value, array $styles ): string {
		return in_array( $value, $styles, true ) ? $value : $styles[0];
	}

	/**
	 * @param mixed                 $value   Raw value.
	 * @param bool|int|string|array $fallback Default that also decides the type.
	 * @return bool|int|string
	 */
	private static function scalar( $value, $fallback ) {
		if ( is_bool( $fallback ) ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			if ( is_int( $value ) || ( is_string( $value ) && in_array( $value, [ '0', '1' ], true ) ) ) {
				return 1 === (int) $value;
			}
			return $fallback;
		}
		if ( is_int( $fallback ) ) {
			return is_numeric( $value ) ? (int) $value : $fallback;
		}
		return is_string( $value ) ? $value : (string) $fallback;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return list<string>
	 */
	private static function slugs( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}
		$slugs = [];
		foreach ( $value as $item ) {
			if ( is_string( $item ) && 1 === preg_match( '/^[a-z0-9_-]{1,60}$/', $item ) ) {
				$slugs[] = $item;
			}
		}
		return array_values( array_unique( $slugs ) );
	}
}
