<?php
/**
 * Colours and frame of lists, calendars and event boxes. A "layer" says what
 * one place wants (the settings, the settings for event pages, one block);
 * what a layer leaves open is taken from the layer before it. Free of
 * WordPress so it can be tested with plain PHPUnit.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Domain;

final class Look {

	/** Background that lets the page show through. */
	public const TRANSPARENT = 'transparent';

	public const CLASS_NO_FRAME   = 'rmd-eo--no-frame';
	public const CLASS_NO_SURFACE = 'rmd-eo--no-surface';
	public const CLASS_LINK       = 'rmd-eo--link';

	/**
	 * A colour that is safe inside a stylesheet: hex, rgb()/hsl() or a
	 * custom property; '' for anything else.
	 */
	public static function color( string $value ): string {
		$value = trim( $value );
		$hex   = Settings::hex_color( $value );
		if ( '' !== $hex ) {
			return $hex;
		}
		if ( 1 === preg_match( '/^#(?:[0-9a-f]{4}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( 1 === preg_match( '/^(?:rgb|hsl)a?\([0-9a-z.,%\/\s-]{1,60}\)$/i', $value ) ) {
			return $value;
		}
		return 1 === preg_match( '/^var\(--[a-z0-9-]{1,80}\)$/i', $value ) ? $value : '';
	}

	/**
	 * Brings unknown data into the shape of a layer: background ('' = open,
	 * "transparent" or a colour), text, accent, link ('' = open) and
	 * frame (true, false or null = open).
	 *
	 * @param array $raw Raw values.
	 * @return array{background: string, text: string, accent: string, link: string, frame: bool|null}
	 */
	public static function layer( array $raw ): array {
		$background = (string) ( $raw['background'] ?? '' );
		$frame      = $raw['frame'] ?? null;
		return [
			'background' => self::TRANSPARENT === $background ? $background : self::color( $background ),
			'text'       => self::color( (string) ( $raw['text'] ?? '' ) ),
			'accent'     => self::color( (string) ( $raw['accent'] ?? '' ) ),
			'link'       => self::color( (string) ( $raw['link'] ?? '' ) ),
			'frame'      => is_bool( $frame ) ? $frame : null,
		];
	}

	/**
	 * What applies after all layers: a later layer wins wherever it says something.
	 *
	 * @param array ...$layers Layers, the most general one first.
	 * @return array{background: string, text: string, accent: string, link: string, frame: bool|null}
	 */
	public static function merge( array ...$layers ): array {
		$result = self::layer( [] );
		foreach ( $layers as $layer ) {
			foreach ( self::layer( $layer ) as $key => $value ) {
				if ( '' !== $value && null !== $value ) {
					$result[ $key ] = $value;
				}
			}
		}
		return $result;
	}

	/**
	 * Custom properties one layer sets, as CSS declarations
	 * ("--rmd-eo-surface:#000;…"); '' when it sets no colour.
	 *
	 * @param array $layer One layer.
	 */
	public static function css( array $layer ): string {
		$layer = self::layer( $layer );
		$css   = '';

		if ( self::TRANSPARENT === $layer['background'] ) {
			// Without a background of its own a box takes the text colour of the page.
			$css .= '--rmd-eo-surface:transparent;--rmd-eo-on-surface:' . ( '' !== $layer['text'] ? $layer['text'] : 'inherit' ) . ';';
		} elseif ( '' !== $layer['background'] ) {
			$text = '' !== $layer['text'] ? $layer['text'] : self::contrast( $layer['background'] );
			$css .= '--rmd-eo-surface:' . $layer['background'] . ';' . ( '' !== $text ? '--rmd-eo-on-surface:' . $text . ';' : '' );
		} elseif ( '' !== $layer['text'] ) {
			$css .= '--rmd-eo-on-surface:' . $layer['text'] . ';';
		}
		if ( '' !== $layer['accent'] ) {
			$on_accent = self::contrast( $layer['accent'] );
			$css      .= '--rmd-eo-accent:' . $layer['accent'] . ';' . ( '' !== $on_accent ? '--rmd-eo-on-accent:' . $on_accent . ';' : '' );
		}
		if ( '' !== $layer['link'] ) {
			$css .= '--rmd-eo-link:' . $layer['link'] . ';';
		}
		return $css;
	}

	/**
	 * Classes for the root element of a list, calendar or event box.
	 *
	 * @param array $merged Result of merge().
	 * @return list<string>
	 */
	public static function classes( array $merged ): array {
		$merged  = self::layer( $merged );
		$classes = [];
		if ( false === $merged['frame'] ) {
			$classes[] = self::CLASS_NO_FRAME;
		}
		if ( self::TRANSPARENT === $merged['background'] ) {
			$classes[] = self::CLASS_NO_SURFACE;
		}
		if ( '' !== $merged['link'] ) {
			$classes[] = self::CLASS_LINK;
		}
		return $classes;
	}

	/**
	 * Black or white for text on the given colour; '' when the colour is not
	 * a plain hex value and its brightness is unknown.
	 */
	private static function contrast( string $color ): string {
		return '' !== Settings::hex_color( $color ) ? Settings::contrast_color( $color ) : '';
	}
}
