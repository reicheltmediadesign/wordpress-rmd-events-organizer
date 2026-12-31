<?php
declare(strict_types=1);

namespace RMD\EventsOrganizer\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RMD\EventsOrganizer\Domain\Look;

final class LookTest extends TestCase {

	public function test_only_colours_pass(): void {
		self::assertSame( '#aabbcc', Look::color( ' #ABC ' ) );
		self::assertSame( '#11223380', Look::color( '#11223380' ) );
		self::assertSame( 'rgba(0, 0, 0, 0.5)', Look::color( 'rgba(0, 0, 0, 0.5)' ) );
		self::assertSame( 'var(--wp--preset--color--primary)', Look::color( 'var(--wp--preset--color--primary)' ) );
		self::assertSame( '', Look::color( 'red;background:url(x)' ) );
		self::assertSame( '', Look::color( 'url(javascript:1)' ) );
		self::assertSame( '', Look::color( 'var(--x);}body{display:none' ) );
		self::assertSame( '', Look::color( 'transparent' ) );
	}

	public function test_empty_layer_sets_nothing(): void {
		self::assertSame( '', Look::css( [] ) );
		self::assertSame( [], Look::classes( Look::merge( [] ) ) );
	}

	public function test_background_picks_readable_text(): void {
		self::assertSame( '--rmd-eo-surface:#412e1b;--rmd-eo-on-surface:#ffffff;', Look::css( [ 'background' => '#412e1b' ] ) );
		self::assertSame( '--rmd-eo-surface:#fce5a8;--rmd-eo-on-surface:#000000;', Look::css( [ 'background' => '#fce5a8' ] ) );
		self::assertSame( '--rmd-eo-surface:#412e1b;--rmd-eo-on-surface:#fce5a8;', Look::css( [ 'background' => '#412e1b', 'text' => '#fce5a8' ] ) );
		self::assertSame( '--rmd-eo-surface:var(--wp--preset--color--base);', Look::css( [ 'background' => 'var(--wp--preset--color--base)' ] ), 'Unknown brightness: the text is left alone.' );
	}

	public function test_no_background_follows_the_page(): void {
		self::assertSame( '--rmd-eo-surface:transparent;--rmd-eo-on-surface:inherit;', Look::css( [ 'background' => 'transparent' ] ) );
		self::assertSame( '--rmd-eo-surface:transparent;--rmd-eo-on-surface:#ffffff;', Look::css( [ 'background' => 'transparent', 'text' => '#fff' ] ) );
	}

	public function test_accent_and_links(): void {
		self::assertSame(
			'--rmd-eo-on-surface:#222222;--rmd-eo-accent:#fce5a8;--rmd-eo-on-accent:#000000;--rmd-eo-link:#aa0000;',
			Look::css( [ 'text' => '#222222', 'accent' => '#fce5a8', 'link' => '#aa0000' ] )
		);
	}

	public function test_later_layers_win_where_they_say_something(): void {
		$merged = Look::merge(
			[ 'background' => '#412e1b', 'accent' => '#fce5a8', 'frame' => false ],
			[ 'background' => 'transparent', 'frame' => null ],
			[ 'link' => '#ffffff', 'accent' => 'nonsense' ]
		);
		self::assertSame( 'transparent', $merged['background'] );
		self::assertSame( '#fce5a8', $merged['accent'] );
		self::assertSame( '#ffffff', $merged['link'] );
		self::assertFalse( $merged['frame'] );
		self::assertSame( [ Look::CLASS_NO_FRAME, Look::CLASS_NO_SURFACE, Look::CLASS_LINK ], Look::classes( $merged ) );

		self::assertSame( [], Look::classes( Look::merge( [ 'frame' => false ], [ 'frame' => true ] ) ) );
	}
}
