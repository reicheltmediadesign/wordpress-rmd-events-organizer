<?php
/**
 * Classes and inline colours for the root element of a list, calendar or
 * event box: the standard from the settings plus what one place overrides.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Render;

use RMD\EventsOrganizer\Domain\Look;
use RMD\EventsOrganizer\Domain\Settings as SettingsData;
use RMD\EventsOrganizer\Settings;

defined( 'ABSPATH' ) || exit;

final class Appearance {

	/**
	 * @param array ...$layers Layers on top of the standard (see Domain\Look), the most general one first.
	 * @return array{classes: string, style: string} Classes to add, and a ready style attribute (with leading space) or ''.
	 */
	public static function root( array ...$layers ): array {
		$css = '';
		foreach ( $layers as $layer ) {
			$css .= Look::css( $layer );
		}
		return [
			'classes' => implode( ' ', Look::classes( Look::merge( SettingsData::look( (array) Settings::get() ), ...$layers ) ) ),
			'style'   => '' !== $css ? ' style="' . esc_attr( $css ) . '"' : '',
		];
	}
}
