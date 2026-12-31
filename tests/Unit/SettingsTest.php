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
		self::assertSame( '', $defaults['frame'] );
		self::assertSame( '', $defaults['background'] );
		self::assertTrue( $defaults['nav_prev'] );
		self::assertTrue( $defaults['nav_next'] );

		$parsed = Settings::parse(
			[
				'single' => [
					'badge'      => '0',
					'frame'      => 'off',
					'background' => 'transparent',
					'text'       => '#FFF',
					'accent'     => 'red',
					'link'       => '#FCE5A8',
					'nav_next'   => '0',
				],
			]
		)['single'];
		self::assertFalse( $parsed['badge'] );
		self::assertSame( 'off', $parsed['frame'] );
		self::assertSame( Settings::TRANSPARENT, $parsed['background'] );
		self::assertSame( '#ffffff', $parsed['text'] );
		self::assertSame( '', $parsed['accent'] );
		self::assertSame( '#fce5a8', $parsed['link'] );
		self::assertTrue( $parsed['nav_prev'] );
		self::assertFalse( $parsed['nav_next'] );

		self::assertSame( '', Settings::parse( [ 'single' => [ 'background' => 'custom' ] ] )['single']['background'] );
		self::assertSame( '#412e1b', Settings::parse( [ 'single' => [ 'background' => '#412E1B' ] ] )['single']['background'] );
		self::assertSame( '', Settings::parse( [ 'single' => [ 'frame' => 'sometimes' ] ] )['single']['frame'] );
		self::assertSame( '', $defaults['group'] );
		self::assertSame( 10, $defaults['limit'] );
		self::assertTrue( $defaults['selected'] );
		self::assertFalse( Settings::parse( [ 'single' => [ 'selected' => '0' ] ] )['single']['selected'] );
		self::assertSame( 'text', $defaults['buttons'] );
		self::assertSame( 'icon', Settings::parse( [ 'single' => [ 'buttons' => 'icon' ] ] )['single']['buttons'] );
		self::assertSame( 'text', Settings::parse( [ 'single' => [ 'buttons' => 'huge' ] ] )['single']['buttons'] );
		self::assertSame( 40, Settings::parse( [ 'single' => [ 'limit' => '40' ] ] )['single']['limit'] );
		self::assertSame( Settings::MAX_LIMIT, Settings::parse( [ 'single' => [ 'limit' => 5000 ] ] )['single']['limit'] );
		self::assertSame( 1, Settings::parse( [ 'single' => [ 'limit' => 0 ] ] )['single']['limit'] );
		self::assertSame( 'month', Settings::parse( [ 'single' => [ 'group' => 'month' ] ] )['single']['group'] );
		self::assertSame( '', Settings::parse( [ 'single' => [ 'group' => 'week' ] ] )['single']['group'] );
	}

	public function test_frame_switch_of_0_7_0_is_carried_over(): void {
		self::assertSame( 'off', Settings::parse( [ 'single' => [ 'frame' => false ] ] )['single']['frame'] );
		self::assertSame( '', Settings::parse( [ 'single' => [ 'frame' => true ] ] )['single']['frame'], 'A frame that was on follows the standard, which is on by default.' );
	}

	public function test_standard_colours_are_parsed(): void {
		$defaults = Settings::parse( [] )['colors'];
		self::assertSame( [ 'background' => '', 'text' => '', 'link' => '', 'frame' => true ], $defaults );

		$parsed = Settings::parse( [ 'colors' => [ 'background' => 'transparent', 'text' => 'white', 'link' => '#ABC', 'frame' => '0' ] ] )['colors'];
		self::assertSame( [ 'background' => 'transparent', 'text' => '', 'link' => '#aabbcc', 'frame' => false ], $parsed );
	}

	public function test_looks_are_built_from_the_settings(): void {
		$settings = Settings::parse(
			[
				'display' => [ 'accent' => '#fce5a8' ],
				'colors'  => [ 'background' => '#412e1b', 'frame' => '0' ],
				'single'  => [ 'background' => 'transparent', 'frame' => 'on' ],
			]
		);
		$standard = Settings::look( $settings );
		self::assertSame( '#412e1b', $standard['background'] );
		self::assertSame( '#fce5a8', $standard['accent'] );
		self::assertFalse( $standard['frame'] );

		$page = Settings::event_page_look( $settings );
		self::assertSame( 'transparent', $page['background'] );
		self::assertSame( '', $page['accent'], 'Left open: the standard applies.' );
		self::assertTrue( $page['frame'] );
		self::assertNull( Settings::event_page_look( Settings::parse( [] ) )['frame'] );
	}
}
