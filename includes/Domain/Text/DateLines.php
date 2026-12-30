<?php
/**
 * Reads dates from a text, one per line, the way they are written in a
 * letter or on a poster: "Mittwoch, 27. Januar um 17:30 Uhr", "07.02.2027
 * 11:30", "Sat 6 March 10-12 Uhr". What follows the time is kept as the text
 * of the line.
 *
 * A date without a year is the next such day from today on; a weekday in the
 * line decides between the years around it.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Domain\Text;

use RMD\EventsOrganizer\Domain\Csv\CsvPlanner;
use RMD\EventsOrganizer\Domain\Dates;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Validator;

final class DateLines {

	/** All lines become the dates of one event. */
	public const MODE_ONE = 'one';

	/** Every line becomes an event of its own. */
	public const MODE_EACH = 'each';

	public const NOTE_WEEKDAY   = 'weekday_mismatch';
	public const NOTE_PAST      = 'past';
	public const NOTE_DUPLICATE = 'duplicate';

	private const WEEKDAYS = [
		'montag'     => 'mon',
		'monday'     => 'mon',
		'mon'        => 'mon',
		'mo'         => 'mon',
		'dienstag'   => 'tue',
		'tuesday'    => 'tue',
		'tue'        => 'tue',
		'di'         => 'tue',
		'mittwoch'   => 'wed',
		'wednesday'  => 'wed',
		'wed'        => 'wed',
		'mi'         => 'wed',
		'donnerstag' => 'thu',
		'thursday'   => 'thu',
		'thu'        => 'thu',
		'do'         => 'thu',
		'freitag'    => 'fri',
		'friday'     => 'fri',
		'fri'        => 'fri',
		'fr'         => 'fri',
		'samstag'    => 'sat',
		'sonnabend'  => 'sat',
		'saturday'   => 'sat',
		'sat'        => 'sat',
		'sa'         => 'sat',
		'sonntag'    => 'sun',
		'sunday'     => 'sun',
		'sun'        => 'sun',
		'so'         => 'sun',
	];

	private const MONTHS = [
		'januar'    => 1,
		'january'   => 1,
		'jänner'    => 1,
		'jan'       => 1,
		'februar'   => 2,
		'february'  => 2,
		'feb'       => 2,
		'märz'      => 3,
		'maerz'     => 3,
		'march'     => 3,
		'mrz'       => 3,
		'mar'       => 3,
		'april'     => 4,
		'apr'       => 4,
		'mai'       => 5,
		'may'       => 5,
		'juni'      => 6,
		'june'      => 6,
		'jun'       => 6,
		'juli'      => 7,
		'july'      => 7,
		'jul'       => 7,
		'august'    => 8,
		'aug'       => 8,
		'september' => 9,
		'sept'      => 9,
		'sep'       => 9,
		'oktober'   => 10,
		'october'   => 10,
		'okt'       => 10,
		'oct'       => 10,
		'november'  => 11,
		'nov'       => 11,
		'dezember'  => 12,
		'december'  => 12,
		'dez'       => 12,
		'dec'       => 12,
	];

	/**
	 * @param string $text  One date per line.
	 * @param string $today "Y-m-d"; dates without a year are looked for from here on.
	 * @param int    $year  Year for dates without one; 0 picks it per line.
	 * @return array{
	 *     rows: list<array{line: int, source: string, date: string, start: string, end: string, text: string, notes: list<string>}>,
	 *     issues: list<array{line: int, source: string, code: string}>
	 * }
	 */
	public static function parse( string $text, string $today, int $year = 0 ): array {
		$rows   = [];
		$issues = [];
		$seen   = [];
		$lines  = preg_split( '/\r\n|\r|\n/', $text );
		foreach ( false === $lines ? [] : $lines as $index => $source ) {
			// No-break spaces come with text copied from websites and documents.
			$source = trim( str_replace( "\xC2\xA0", ' ', $source ) );
			$source = trim( (string) preg_replace( '/^[-*•·–—]+\s+/u', '', $source ) );
			if ( '' === $source ) {
				continue;
			}
			$row = self::line( $source, $today, $year );
			if ( is_string( $row ) ) {
				$issues[] = [
					'line'   => $index + 1,
					'source' => $source,
					'code'   => $row,
				];
				continue;
			}
			if ( count( $rows ) >= Validator::MAX_ENTRIES ) {
				$issues[] = [
					'line'   => $index + 1,
					'source' => $source,
					'code'   => 'too_many',
				];
				continue;
			}

			$key = $row['date'] . '|' . $row['start'];
			if ( isset( $seen[ $key ] ) ) {
				$row['notes'][] = self::NOTE_DUPLICATE;
			}
			$seen[ $key ] = true;
			if ( $row['date'] < $today ) {
				$row['notes'][] = self::NOTE_PAST;
			}
			$rows[] = [ 'line' => $index + 1 ] + $row;
		}

		return [
			'rows'   => $rows,
			'issues' => $issues,
		];
	}

	/**
	 * Events in the form Import\CsvImporter writes.
	 *
	 * @param list<array<string, mixed>> $rows    Rows of self::parse().
	 * @param array<string, mixed>       $options mode (self::MODE_*), title, kind, status,
	 *                                            location_id, category, language.
	 * @return list<array<string, mixed>>
	 */
	public static function units( array $rows, array $options ): array {
		$title = trim( (string) ( $options['title'] ?? '' ) );
		$base  = [
			'key'         => '',
			'kind'        => Kinds::is_valid( (string) ( $options['kind'] ?? '' ) ) ? (string) $options['kind'] : Kinds::EVENT,
			'status'      => CsvPlanner::STATUS_DRAFT === ( $options['status'] ?? '' ) ? CsvPlanner::STATUS_DRAFT : CsvPlanner::STATUS_PUBLISH,
			'description' => '',
			'location'    => [
				'name'     => '',
				'street'   => '',
				'postcode' => '',
				'city'     => '',
				'country'  => '',
			],
			'location_id' => max( 0, (int) ( $options['location_id'] ?? 0 ) ),
			'categories'  => '' !== (string) ( $options['category'] ?? '' ) ? [ (string) $options['category'] ] : [],
			'tags'        => [],
			'details'     => [],
			'image'       => '',
			'language'    => (string) ( $options['language'] ?? '' ),
		];

		usort(
			$rows,
			static fn( array $a, array $b ): int => [ $a['date'], $a['start'], $a['line'] ] <=> [ $b['date'], $b['start'], $b['line'] ]
		);

		if ( self::MODE_EACH === ( $options['mode'] ?? '' ) ) {
			$units = [];
			foreach ( $rows as $row ) {
				$name = '' !== $row['text'] ? (string) $row['text'] : $title;
				if ( '' === $name ) {
					continue;
				}
				$units[] = [
					'title'   => $name,
					'lines'   => [ (int) $row['line'] ],
					'entries' => [ CsvPlanner::single_entry( (string) $row['date'], (string) $row['date'], (string) $row['start'], (string) $row['end'] ) ],
					'notes'   => [],
				] + $base;
			}
			return $units;
		}

		$entries = [];
		$notes   = [];
		$lines   = [];
		foreach ( $rows as $row ) {
			$entry = CsvPlanner::single_entry( (string) $row['date'], (string) $row['date'], (string) $row['start'], (string) $row['end'] );
			if ( isset( $entries[ $entry['id'] ] ) ) {
				continue;
			}
			$entries[ $entry['id'] ] = $entry;
			$lines[]                 = (int) $row['line'];
			if ( '' !== $row['text'] ) {
				$notes[ $entry['id'] ] = (string) $row['text'];
			}
		}
		if ( [] === $entries || '' === $title ) {
			return [];
		}
		return [
			[
				'title'   => $title,
				'lines'   => $lines,
				'entries' => array_values( $entries ),
				'notes'   => $notes,
			] + $base,
		];
	}

	/**
	 * @return array{source: string, date: string, start: string, end: string, text: string, notes: list<string>}|string
	 *         The line, or the code of what is wrong with it.
	 */
	private static function line( string $source, string $today, int $year ) {
		$rest    = $source;
		$weekday = '';
		if ( preg_match( '/^(' . self::names( self::WEEKDAYS ) . ')\.?\s*,?\s*(?:den\s+|dem\s+|the\s+)?(?=\d)/iu', $rest, $m ) ) {
			$weekday = self::WEEKDAYS[ self::lower( $m[1] ) ];
			$rest    = substr( $rest, strlen( $m[0] ) );
		}

		$given = 0;
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/', $rest, $m ) ) {
			[ $given, $month, $day ] = [ (int) $m[1], (int) $m[2], (int) $m[3] ];
		} elseif ( preg_match( '/^(\d{1,2})\.?\s*(' . self::names( self::MONTHS ) . ')(?![a-zäöü])\.?(?:,?\s*(\d{4})(?!\d))?/iu', $rest, $m ) ) {
			[ $day, $month, $given ] = [ (int) $m[1], self::MONTHS[ self::lower( $m[2] ) ], (int) ( $m[3] ?? 0 ) ];
		} elseif ( preg_match( '/^(\d{1,2})\.\s*(\d{1,2})(?!\d)\.?(?:\s*(\d{4})(?!\d)|(\d{2})(?![\d:]|\.\d))?/', $rest, $m ) ) {
			[ $day, $month ] = [ (int) $m[1], (int) $m[2] ];
			$given           = (int) ( $m[3] ?? 0 );
			if ( 0 === $given && isset( $m[4] ) && '' !== $m[4] ) {
				$given = 2000 + (int) $m[4];
			}
		} else {
			return 'no_date';
		}
		$rest = substr( $rest, strlen( $m[0] ) );

		$resolved = self::resolve( $day, $month, $given > 0 ? $given : $year, $weekday, $today );
		if ( '' === $resolved['date'] ) {
			return 'invalid_date';
		}

		$rest  = (string) preg_replace( '/^[\s,;]*(?:(?:um|ab|von|at|from)\s+)?/iu', '', $rest );
		$start = '';
		$end   = '';
		if (
			preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?(?:\s*(?:uhr|h)(?![a-zäöü]))?(?:\s*(?:-|–|—|bis|to)\s*(\d{1,2})(?:[:.](\d{2}))?)?(?:\s*(?:uhr|h)(?![a-zäöü]))?/iu', $rest, $m )
			&& preg_match( '/[:.]\d{2}|uhr|h$|\d\s*(?:-|–|—|bis|to)\s*\d/iu', $m[0] )
		) {
			$start = self::time( $m[1], $m[2] ?? '' );
			$end   = isset( $m[3] ) && '' !== $m[3] ? self::time( $m[3], $m[4] ?? '' ) : '';
			if ( null === $start || null === $end ) {
				return 'invalid_time';
			}
			$rest = substr( $rest, strlen( $m[0] ) );
		}

		$rest = trim( (string) preg_replace( '/^[\s,;:|–—-]+/u', '', $rest ) );
		if ( function_exists( 'mb_substr' ) ) {
			$rest = mb_substr( $rest, 0, Validator::MAX_TEXT, 'UTF-8' );
		}

		return [
			'source' => $source,
			'date'   => $resolved['date'],
			'start'  => $start,
			'end'    => $end,
			'text'   => $rest,
			'notes'  => $resolved['weekday_ok'] ? [] : [ self::NOTE_WEEKDAY ],
		];
	}

	/**
	 * The day in the year that fits: the given one, otherwise the next such
	 * day from today on, unless the weekday points to a year beside it.
	 *
	 * @return array{date: string, weekday_ok: bool}
	 */
	private static function resolve( int $day, int $month, int $year, string $weekday, string $today ): array {
		if ( $year > 0 ) {
			$years = [ $year ];
		} else {
			$current = (int) substr( $today, 0, 4 );
			$next    = sprintf( '%02d-%02d', $month, $day ) >= substr( $today, 5 ) ? $current : $current + 1;
			$years   = [ $next, $next + 1, $next - 1 ];
		}

		$first = '';
		foreach ( $years as $candidate ) {
			if ( ! checkdate( $month, $day, $candidate ) ) {
				continue;
			}
			$date = sprintf( '%04d-%02d-%02d', $candidate, $month, $day );
			if ( '' === $weekday || Dates::weekday( $date ) === $weekday ) {
				return [
					'date'       => $date,
					'weekday_ok' => true,
				];
			}
			if ( '' === $first ) {
				$first = $date;
			}
		}
		return [
			'date'       => $first,
			'weekday_ok' => false,
		];
	}

	/**
	 * "HH:MM", or null when it is no time of day.
	 */
	private static function time( string $hours, string $minutes ): ?string {
		$time = sprintf( '%02d:%02d', (int) $hours, (int) $minutes );
		return Dates::is_valid_time( $time ) ? $time : null;
	}

	/**
	 * The names as alternatives of a pattern, longest first.
	 *
	 * @param array<string, mixed> $map
	 */
	private static function names( array $map ): string {
		$names = array_keys( $map );
		usort( $names, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		return implode( '|', $names );
	}

	private static function lower( string $value ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}
}
