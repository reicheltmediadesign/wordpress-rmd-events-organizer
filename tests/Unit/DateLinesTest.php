<?php
declare(strict_types=1);

namespace RMD\EventsOrganizer\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Text\DateLines;
use RMD\EventsOrganizer\Domain\Validator;

final class DateLinesTest extends TestCase {

	private const TODAY = '2026-12-30';

	private function row( string $line, int $year = 0 ): array {
		$parsed = DateLines::parse( $line, self::TODAY, $year );
		self::assertSame( [], $parsed['issues'], $line );
		self::assertCount( 1, $parsed['rows'], $line );
		return $parsed['rows'][0];
	}

	public function test_list_as_written_in_a_letter(): void {
		$text = "Mittwoch, 27.Januar um 17:30 Uhr\n\n  Sonntag, 07.Februar 11:30 Uhr\n\n  Mittwoch, 10.Februar um 17:30 Uhr\n\n"
			. "  Sonntag, 21.Februar um 17:30 Uhr\n\n  Donnerstag, 25.Februar um 17:30 Uhr\n\n  Samstag, 27.Februar um 17:30 Uhr\n";

		$parsed = DateLines::parse( $text, self::TODAY );

		self::assertSame( [], $parsed['issues'] );
		self::assertSame(
			[ '2027-01-27 17:30', '2027-02-07 11:30', '2027-02-10 17:30', '2027-02-21 17:30', '2027-02-25 17:30', '2027-02-27 17:30' ],
			array_map( static fn( array $row ): string => $row['date'] . ' ' . $row['start'], $parsed['rows'] )
		);
		self::assertSame( [ 1, 3, 5, 7, 9, 11 ], array_column( $parsed['rows'], 'line' ) );
		self::assertSame( [], array_merge( ...array_column( $parsed['rows'], 'notes' ) ) );
	}

	/**
	 * @dataProvider formats
	 */
	public function test_formats( string $line, string $date, string $start, string $end, string $text ): void {
		$row = $this->row( $line );

		self::assertSame( [ $date, $start, $end, $text ], [ $row['date'], $row['start'], $row['end'], $row['text'] ], $line );
	}

	public static function formats(): array {
		return [
			[ '27.01.2027 17:30', '2027-01-27', '17:30', '', '' ],
			[ '27.1.27, 17.30 Uhr', '2027-01-27', '17:30', '', '' ],
			[ '27.01. 17.30', '2027-01-27', '17:30', '', '' ],
			[ '27.01. 17 Uhr', '2027-01-27', '17:00', '', '' ],
			[ '2027-03-06 10:00', '2027-03-06', '10:00', '', '' ],
			[ 'Sa., 6. März 2027, 10–12 Uhr', '2027-03-06', '10:00', '12:00', '' ],
			[ 'Sat 6 March 10:00 to 12:30', '2027-03-06', '10:00', '12:30', '' ],
			[ '6. Maerz von 10 bis 12 Uhr', '2027-03-06', '10:00', '12:00', '' ],
			[ '- 14. Mai', '2027-05-14', '', '', '' ],
			[ 'Freitag, den 14. Mai ab 19 Uhr: Weinprobe im Keller', '2027-05-14', '19:00', '', 'Weinprobe im Keller' ],
			[ '14.05. Weinprobe', '2027-05-14', '', '', 'Weinprobe' ],
			[ '14.05.2027 – Führung, 2 Stunden', '2027-05-14', '', '', 'Führung, 2 Stunden' ],
		];
	}

	public function test_date_without_year_is_the_next_one(): void {
		self::assertSame( '2026-12-31', $this->row( '31.12.' )['date'] );
		self::assertSame( '2026-12-30', $this->row( '30. Dezember' )['date'] );
		self::assertSame( '2027-12-29', $this->row( '29.12.' )['date'] );
	}

	public function test_weekday_chooses_the_year(): void {
		// 29 December is a Tuesday in 2026 and a Wednesday in 2027.
		$past = $this->row( 'Dienstag, 29.12.' );
		self::assertSame( '2026-12-29', $past['date'] );
		self::assertSame( [ DateLines::NOTE_PAST ], $past['notes'] );

		$wrong = $this->row( 'Montag, 27. Januar 17 Uhr' );
		self::assertSame( '2027-01-27', $wrong['date'] );
		self::assertSame( [ DateLines::NOTE_WEEKDAY ], $wrong['notes'] );
	}

	public function test_given_year_applies_to_lines_without_one(): void {
		self::assertSame( '2028-01-27', $this->row( '27. Januar', 2028 )['date'] );
		self::assertSame( '2027-01-27', $this->row( '27.01.2027', 2028 )['date'] );
	}

	public function test_lines_that_cannot_be_read(): void {
		$parsed = DateLines::parse( "Weinprobe im Keller\n31.02.2027\n29.02.\n14.05. 25:00\n14.05. 19 Uhr\n14.05. 19:00", self::TODAY );

		self::assertSame( [ 'no_date', 'invalid_date', 'invalid_time' ], array_column( $parsed['issues'], 'code' ) );
		self::assertSame( [ 1, 2, 4 ], array_column( $parsed['issues'], 'line' ) );
		// 29 February exists in 2028.
		self::assertSame( '2028-02-29', $parsed['rows'][0]['date'] );
		self::assertSame( [ DateLines::NOTE_DUPLICATE ], $parsed['rows'][2]['notes'] );
	}

	public function test_one_event_with_all_dates(): void {
		$rows  = DateLines::parse( "10.02. 17:30\n27.01. 17:30 Premiere\n27.01. 17:30", self::TODAY )['rows'];
		$units = DateLines::units(
			$rows,
			[
				'mode'        => DateLines::MODE_ONE,
				'title'       => 'SagaLux',
				'location_id' => 7,
				'category'    => 'Theater',
			]
		);

		self::assertCount( 1, $units );
		self::assertSame( 'SagaLux', $units[0]['title'] );
		self::assertSame( Kinds::EVENT, $units[0]['kind'] );
		self::assertSame( 'publish', $units[0]['status'] );
		self::assertSame( 7, $units[0]['location_id'] );
		self::assertSame( [ 'Theater' ], $units[0]['categories'] );
		self::assertSame( [ '2027-01-27', '2027-02-10' ], array_column( $units[0]['entries'], 'start_date' ) );
		self::assertSame( [ $units[0]['entries'][0]['id'] => 'Premiere' ], $units[0]['notes'] );

		$validator = new Validator();
		$schedule  = $validator->normalize_schedule( [ 'entries' => $units[0]['entries'] ] );
		self::assertSame( [], $schedule['errors'] );
		self::assertCount( 2, $schedule['data']['entries'] );
	}

	public function test_one_event_per_line(): void {
		$rows  = DateLines::parse( "27.01. 17:30\n10.02. 19 Uhr Weinprobe", self::TODAY )['rows'];
		$units = DateLines::units(
			$rows,
			[
				'mode'   => DateLines::MODE_EACH,
				'title'  => 'SagaLux',
				'kind'   => Kinds::MARKET,
				'status' => 'draft',
			]
		);

		self::assertSame( [ 'SagaLux', 'Weinprobe' ], array_column( $units, 'title' ) );
		self::assertSame( [ Kinds::MARKET, Kinds::MARKET ], array_column( $units, 'kind' ) );
		self::assertSame( [ 'draft', 'draft' ], array_column( $units, 'status' ) );
		self::assertSame( '19:00', $units[1]['entries'][0]['start_time'] );
		self::assertFalse( $units[1]['entries'][0]['all_day'] );
	}

	public function test_nothing_without_a_title(): void {
		$rows = DateLines::parse( "27.01. 17:30\n10.02. Weinprobe", self::TODAY )['rows'];

		self::assertSame( [], DateLines::units( $rows, [ 'mode' => DateLines::MODE_ONE ] ) );
		self::assertSame( [ 'Weinprobe' ], array_column( DateLines::units( $rows, [ 'mode' => DateLines::MODE_EACH ] ), 'title' ) );
	}
}
