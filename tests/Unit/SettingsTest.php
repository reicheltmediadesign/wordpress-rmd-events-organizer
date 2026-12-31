<?php
declare(strict_types=1);

namespace RMD\EventsOrganizer\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Settings;
use RMD\EventsOrganizer\Domain\Validator;

final class SettingsTest extends TestCase {

	public function test_contact_field_name_is_kept_when_usable(): void {
		self::assertSame( 'veranstaltung', Settings::field_name( ' veranstaltung ' ) );
		self::assertSame( 'your-subject', Settings::field_name( 'your-subject' ) );
		self::assertSame( 'Betreff_2', Settings::field_name( 'Betreff_2' ) );
	}

	public function test_contact_field_name_falls_back_to_the_default(): void {
		self::assertSame( Settings::CONTACT_FIELD, Settings::field_name( '' ) );
		self::assertSame( Settings::CONTACT_FIELD, Settings::field_name( 'mein feld' ) );
		self::assertSame( Settings::CONTACT_FIELD, Settings::field_name( 'a&b=c' ) );
		self::assertSame( Settings::CONTACT_FIELD, Settings::field_name( 'name' ), 'Query variables of WordPress would break the page.' );
		self::assertSame( Settings::CONTACT_FIELD, Settings::field_name( 'Page_ID' ) );
	}

	public function test_contact_settings_are_parsed(): void {
		$defaults = Settings::parse( [] );
		self::assertSame( 0, $defaults['pages']['contact'] );
		self::assertSame( Settings::CONTACT_FIELD, $defaults['contact']['field'] );

		$parsed = Settings::parse(
			[
				'pages'   => [ 'contact' => '12' ],
				'contact' => [ 'field' => 'veranstaltung' ],
			]
		);
		self::assertSame( 12, $parsed['pages']['contact'] );
		self::assertSame( 'veranstaltung', $parsed['contact']['field'] );
	}

	public function test_contact_link_is_off_unless_switched_on(): void {
		$validator = new Validator();
		self::assertFalse( Validator::empty_details( Kinds::EVENT )['contact'] );
		self::assertFalse( $validator->normalize_details( [], Kinds::EVENT )['data']['contact'] );
		self::assertFalse( $validator->normalize_details( [ 'contact' => 'yes' ], Kinds::EVENT )['data']['contact'] );
		self::assertTrue( $validator->normalize_details( [ 'contact' => true ], Kinds::MARKET )['data']['contact'] );
		self::assertTrue( $validator->normalize_details( [ 'contact' => '1' ], Kinds::EVENT )['data']['contact'] );
	}

	public function test_event_page_settings_are_parsed(): void {
		$defaults = Settings::parse( [] )['single'];
		self::assertTrue( $defaults['badge'] );
		self::assertTrue( $defaults['frame'] );
		self::assertSame( '', $defaults['background'] );

		$parsed = Settings::parse(
			[
				'single' => [
					'badge'      => '0',
					'frame'      => '0',
					'background' => 'transparent',
					'text'       => '#FFF',
					'accent'     => 'red',
					'link'       => '#FCE5A8',
				],
			]
		)['single'];
		self::assertFalse( $parsed['badge'] );
		self::assertFalse( $parsed['frame'] );
		self::assertSame( Settings::TRANSPARENT, $parsed['background'] );
		self::assertSame( '#ffffff', $parsed['text'] );
		self::assertSame( '', $parsed['accent'] );
		self::assertSame( '#fce5a8', $parsed['link'] );

		self::assertSame( '', Settings::parse( [ 'single' => [ 'background' => 'custom' ] ] )['single']['background'] );
		self::assertSame( '#412e1b', Settings::parse( [ 'single' => [ 'background' => '#412E1B' ] ] )['single']['background'] );
	}

	public function test_event_page_css_is_empty_without_colours(): void {
		self::assertSame( '', Settings::event_page_css( Settings::defaults()['single'] ) );
	}

	public function test_event_page_css_picks_readable_text_for_a_background(): void {
		self::assertSame( '--rmd-eo-surface:#412e1b;--rmd-eo-on-surface:#ffffff;', Settings::event_page_css( [ 'background' => '#412e1b' ] ) );
		self::assertSame( '--rmd-eo-surface:#fce5a8;--rmd-eo-on-surface:#000000;', Settings::event_page_css( [ 'background' => '#fce5a8' ] ) );
		self::assertSame( '--rmd-eo-surface:#412e1b;--rmd-eo-on-surface:#fce5a8;', Settings::event_page_css( [ 'background' => '#412e1b', 'text' => '#fce5a8' ] ) );
	}

	public function test_event_page_css_without_background_follows_the_page(): void {
		self::assertSame( '--rmd-eo-surface:transparent;--rmd-eo-on-surface:inherit;', Settings::event_page_css( [ 'background' => 'transparent' ] ) );
		self::assertSame( '--rmd-eo-surface:transparent;--rmd-eo-on-surface:#ffffff;', Settings::event_page_css( [ 'background' => 'transparent', 'text' => '#ffffff' ] ) );
	}

	public function test_event_page_css_sets_accent_and_links(): void {
		self::assertSame(
			'--rmd-eo-on-surface:#222222;--rmd-eo-accent:#fce5a8;--rmd-eo-on-accent:#000000;--rmd-eo-link:#aa0000;',
			Settings::event_page_css( [ 'text' => '#222222', 'accent' => '#fce5a8', 'link' => '#aa0000' ] )
		);
		self::assertSame( '', Settings::event_page_css( [ 'background' => 'url(x)', 'link' => 'javascript:1' ] ), 'Only colours reach the stylesheet.' );
	}
}
