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
}
