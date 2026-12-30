<?php
/**
 * Events → Import, tab "List of dates": dates typed or pasted as text, one
 * per line. The lines are read and shown first; then the user decides
 * whether they are the dates of one event or an event each.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Admin;

use RMD\EventsOrganizer\Clock;
use RMD\EventsOrganizer\Domain\Csv\CsvPlanner;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Text\DateLines;
use RMD\EventsOrganizer\Domain\Validator;
use RMD\EventsOrganizer\Modules;
use RMD\EventsOrganizer\Render\Formatter;
use RMD\EventsOrganizer\Repository\LocationRepository;
use RMD\EventsOrganizer\Taxonomies;

defined( 'ABSPATH' ) || exit;

final class ImportDatesTab {

	public const ACTION_READ   = 'rmd_eo_dates_read';
	public const ACTION_EDIT   = 'rmd_eo_dates_edit';
	public const ACTION_CREATE = 'rmd_eo_dates_create';

	private const MAX_LENGTH = 30000;

	/** Transient per user: the text and the dates read from it. */
	private const DRAFT = 'rmd_eo_dates_draft_';

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_READ, [ self::class, 'handle_read' ] );
		add_action( 'admin_post_' . self::ACTION_EDIT, [ self::class, 'handle_edit' ] );
		add_action( 'admin_post_' . self::ACTION_CREATE, [ self::class, 'handle_create' ] );
	}

	/**
	 * @return array<string, string> Messages for the states this tab sends back.
	 */
	public static function errors(): array {
		return [
			'dates_empty' => __( 'Please enter at least one date.', 'rmd-events-organizer' ),
			'dates_mode'  => __( 'Please choose whether the dates belong to one event or are an event each.', 'rmd-events-organizer' ),
			'dates_title' => __( 'Please enter the name of the event.', 'rmd-events-organizer' ),
		];
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public static function render(): void {
		$draft = get_transient( self::DRAFT . get_current_user_id() );
		$draft = is_array( $draft ) ? $draft : [];
		$steps = [
			__( 'Enter the dates', 'rmd-events-organizer' ),
			__( 'Check and decide', 'rmd-events-organizer' ),
			__( 'Create', 'rmd-events-organizer' ),
		];
		$read  = isset( $draft['rows'] );
		ImportPage::steps( $steps, $read ? 1 : 0 );

		if ( $read ) {
			self::render_check( $draft );
		} else {
			self::render_form( (string) ( $draft['text'] ?? '' ), (int) ( $draft['year'] ?? 0 ) );
		}
	}

	private static function render_form( string $text, int $year ): void {
		$example = self::is_german()
			? "Mittwoch, 27. Januar um 17:30 Uhr\nSonntag, 07. Februar 11:30 Uhr\n10.02.2027, 17:30–19:00 Uhr"
			: "Wednesday, 27 January 17:30\nSunday, 7 February 11:30\n10.02.2027, 17:30–19:00";

		echo '<div class="rmd-eo-card">';
		echo '<h2 class="rmd-eo-card__title">' . esc_html__( 'Several dates as text', 'rmd-events-organizer' ) . '</h2>';
		echo '<p>' . esc_html__( 'Type or paste the dates, one per line, the way they are written in a letter or on a poster. You then see what was recognised and decide whether they are the dates of one event or an event each. Nothing is created before that.', 'rmd-events-organizer' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_READ ) . '">';
		wp_nonce_field( self::ACTION_READ );
		echo '<p><label for="rmd-eo-dates-text"><strong>' . esc_html__( 'Dates', 'rmd-events-organizer' ) . '</strong></label>';
		echo '<textarea id="rmd-eo-dates-text" name="rmd_eo_dates_text" class="large-text code rmd-eo-dates__text" rows="12" maxlength="' . (int) self::MAX_LENGTH . '" required placeholder="' . esc_attr( $example ) . '">' . esc_textarea( $text ) . '</textarea></p>';
		echo '<p><label for="rmd-eo-dates-year"><strong>' . esc_html__( 'Year', 'rmd-events-organizer' ) . '</strong></label> ';
		echo '<input type="number" id="rmd-eo-dates-year" name="rmd_eo_dates_year" class="small-text" min="2000" max="2100" step="1" value="' . ( $year > 0 ? (int) $year : '' ) . '"> ';
		echo '<span class="description">' . esc_html__( 'Only for dates written without a year. Empty: the next such day; a weekday in the line decides in doubt.', 'rmd-events-organizer' ) . '</span></p>';
		echo '<p class="rmd-eo-actions">';
		submit_button( __( 'Read the dates', 'rmd-events-organizer' ), 'primary', 'submit', false );
		echo '</p></form></div>';

		echo '<details class="rmd-eo-card rmd-eo-card--details"><summary class="rmd-eo-card__title">' . esc_html__( 'What is recognised', 'rmd-events-organizer' ) . '</summary><ul class="ul-disc">';
		foreach (
			[
				__( 'The day as 27.01.2027, 27.1., 27. Januar, 27 January or 2027-01-27; a weekday in front is checked against it.', 'rmd-events-organizer' ),
				__( 'The time as 17:30, 17.30 Uhr or 17 Uhr, with an end as 17:30–19:00 or “17 bis 19 Uhr”. Without a time the date is all day.', 'rmd-events-organizer' ),
				__( 'Text after the time is kept: as a note at the date of one event, or as the name when every line becomes an event.', 'rmd-events-organizer' ),
				__( 'Empty lines are skipped. Repeating dates (every Tuesday) cannot be entered here; enter them in the event itself.', 'rmd-events-organizer' ),
			] as $line
		) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul></details>';
	}

	/**
	 * @param array<string, mixed> $draft
	 */
	private static function render_check( array $draft ): void {
		$rows   = (array) $draft['rows'];
		$issues = (array) ( $draft['issues'] ?? [] );
		$count  = count( $rows );

		echo '<div class="rmd-eo-card"><h2 class="rmd-eo-card__title">' . esc_html__( 'Recognised dates', 'rmd-events-organizer' ) . '</h2>';
		echo '<div class="rmd-eo-stats">';
		ImportPage::stat( $count, __( 'Dates', 'rmd-events-organizer' ) );
		if ( [] !== $issues ) {
			ImportPage::stat( count( $issues ), __( 'Lines left out', 'rmd-events-organizer' ), 'warning' );
		}
		echo '</div>';

		if ( $count > 0 ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Line', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'As entered', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'Date', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'Time', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'Text', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'Note', 'rmd-events-organizer' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$time = '' === $row['start'] ? __( 'all day', 'rmd-events-organizer' ) : Formatter::time( (string) $row['start'] ) . ( '' !== $row['end'] ? ' – ' . Formatter::time( (string) $row['end'] ) : '' );
				echo '<tr><td>' . (int) $row['line'] . '</td><td><code>' . esc_html( (string) $row['source'] ) . '</code></td>';
				echo '<td><strong>' . esc_html( Formatter::date( (string) $row['date'], 'l, ' . get_option( 'date_format', 'j. F Y' ) ) ) . '</strong></td>';
				echo '<td>' . esc_html( $time ) . '</td><td>' . esc_html( (string) $row['text'] ) . '</td><td>';
				foreach ( (array) $row['notes'] as $note ) {
					echo ImportPage::pill( self::note_text( (string) $note ), DateLines::NOTE_PAST === $note ? 'draft' : 'warning' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ImportPage::pill().
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		if ( [] !== $issues ) {
			echo '<div class="rmd-eo-card rmd-eo-card--warning"><h2 class="rmd-eo-card__title">' . esc_html__( 'Lines that were not understood', 'rmd-events-organizer' ) . '</h2>';
			echo '<p>' . esc_html__( 'These lines are left out. Change the text to correct them, or go on without them.', 'rmd-events-organizer' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Line', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'As entered', 'rmd-events-organizer' ) . '</th><th>' . esc_html__( 'Problem', 'rmd-events-organizer' ) . '</th></tr></thead><tbody>';
			foreach ( $issues as $issue ) {
				echo '<tr><td>' . (int) $issue['line'] . '</td><td><code>' . esc_html( (string) $issue['source'] ) . '</code></td><td>' . esc_html( self::issue_text( (string) $issue['code'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}

		if ( 0 === $count ) {
			echo '<div class="rmd-eo-card"><p><strong>' . esc_html__( 'No date was recognised.', 'rmd-events-organizer' ) . '</strong></p>';
			MigrationPage::button( self::ACTION_EDIT, __( 'Change the text', 'rmd-events-organizer' ), 'secondary' );
			echo '</div>';
			return;
		}

		self::render_decision( $rows );
	}

	/**
	 * The question what the dates become, with the values every event gets.
	 *
	 * @param list<array<string, mixed>> $rows
	 */
	private static function render_decision( array $rows ): void {
		$count    = count( $rows );
		$untitled = count( array_filter( $rows, static fn( array $row ): bool => '' === $row['text'] ) );

		echo '<div class="rmd-eo-card"><h2 class="rmd-eo-card__title">' . esc_html__( 'What should these dates become?', 'rmd-events-organizer' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rmd-eo-dates-create">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_CREATE ) . '">';
		wp_nonce_field( self::ACTION_CREATE );

		echo '<fieldset class="rmd-eo-choices"><legend class="screen-reader-text">' . esc_html__( 'What should these dates become?', 'rmd-events-organizer' ) . '</legend>';
		self::choice(
			DateLines::MODE_ONE,
			__( 'One event', 'rmd-events-organizer' ),
			/* translators: %d: number of dates */
			sprintf( _n( 'with this %d date. Text beside the date becomes its note.', 'with all %d dates, for example the performances of a play. Text beside a date becomes its note.', $count, 'rmd-events-organizer' ), $count )
		);
		self::choice(
			DateLines::MODE_EACH,
			/* translators: %d: number of events */
			sprintf( _n( '%d separate event', '%d separate events', $count, 'rmd-events-organizer' ), $count ),
			__( 'Every line becomes an event of its own with one date. Text beside a date becomes the name of that event.', 'rmd-events-organizer' )
		);
		echo '</fieldset>';

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="rmd-eo-dates-title">' . esc_html__( 'Name of the event', 'rmd-events-organizer' ) . '</label></th><td>';
		echo '<input type="text" id="rmd-eo-dates-title" name="rmd_eo_dates_title" class="regular-text" maxlength="' . (int) Validator::MAX_TEXT . '"' . ( $untitled > 0 ? ' required' : '' ) . '>';
		if ( $untitled < $count ) {
			echo '<p class="description">' . esc_html__( 'For separate events, lines with a text of their own use that text as their name.', 'rmd-events-organizer' ) . '</p>';
		}
		echo '</td></tr>';

		if ( Modules::is_on( Modules::MARKETS ) ) {
			echo '<tr><th scope="row"><label for="rmd-eo-dates-kind">' . esc_html__( 'Kind', 'rmd-events-organizer' ) . '</label></th><td><select id="rmd-eo-dates-kind" name="rmd_eo_dates_kind">';
			echo '<option value="' . esc_attr( Kinds::EVENT ) . '">' . esc_html__( 'Event', 'rmd-events-organizer' ) . '</option>';
			echo '<option value="' . esc_attr( Kinds::MARKET ) . '">' . esc_html__( 'Market date', 'rmd-events-organizer' ) . '</option>';
			echo '</select></td></tr>';
		}

		$locations = Modules::is_on( Modules::LOCATIONS ) ? LocationRepository::choices() : [];
		if ( [] !== $locations ) {
			echo '<tr><th scope="row"><label for="rmd-eo-dates-location">' . esc_html__( 'Location', 'rmd-events-organizer' ) . '</label></th><td><select id="rmd-eo-dates-location" name="rmd_eo_dates_location">';
			echo '<option value="0">' . esc_html__( '— None —', 'rmd-events-organizer' ) . '</option>';
			foreach ( $locations as $id => $name ) {
				echo '<option value="' . (int) $id . '">' . esc_html( $name ) . '</option>';
			}
			echo '</select></td></tr>';
		}

		$categories = get_terms(
			[
				'taxonomy'   => Taxonomies::CATEGORY,
				'hide_empty' => false,
				'orderby'    => 'name',
			]
		);
		if ( is_array( $categories ) && [] !== $categories ) {
			echo '<tr><th scope="row"><label for="rmd-eo-dates-category">' . esc_html__( 'Category', 'rmd-events-organizer' ) . '</label></th><td><select id="rmd-eo-dates-category" name="rmd_eo_dates_category">';
			echo '<option value="0">' . esc_html__( '— None —', 'rmd-events-organizer' ) . '</option>';
			foreach ( $categories as $category ) {
				echo '<option value="' . (int) $category->term_id . '">' . esc_html( $category->name ) . '</option>';
			}
			echo '</select></td></tr>';
		}

		echo '<tr><th scope="row">' . esc_html__( 'Status', 'rmd-events-organizer' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Status', 'rmd-events-organizer' ) . '</legend>';
		echo '<label><input type="radio" name="rmd_eo_dates_status" value="' . esc_attr( CsvPlanner::STATUS_PUBLISH ) . '" checked> ' . esc_html__( 'Publish at once', 'rmd-events-organizer' ) . '</label><br>';
		echo '<label><input type="radio" name="rmd_eo_dates_status" value="' . esc_attr( CsvPlanner::STATUS_DRAFT ) . '"> ' . esc_html__( 'Save as a draft, to add a description, an image or details first', 'rmd-events-organizer' ) . '</label>';
		echo '</fieldset></td></tr>';

		echo '</tbody></table></form>';

		echo '<div class="rmd-eo-actions">';
		echo '<button type="submit" form="rmd-eo-dates-create" class="button button-primary">' . esc_html__( 'Create', 'rmd-events-organizer' ) . '</button> ';
		MigrationPage::button( self::ACTION_EDIT, __( 'Change the text', 'rmd-events-organizer' ), 'secondary', '', [], true );
		echo '</div></div>';
	}

	private static function choice( string $value, string $title, string $text ): void {
		echo '<label class="rmd-eo-choice"><input type="radio" name="rmd_eo_dates_mode" value="' . esc_attr( $value ) . '" required>';
		echo '<span class="rmd-eo-choice__body"><strong>' . esc_html( $title ) . '</strong><span class="description">' . esc_html( $text ) . '</span></span></label>';
	}

	private static function note_text( string $code ): string {
		switch ( $code ) {
			case DateLines::NOTE_WEEKDAY:
				return __( 'the weekday does not match the date', 'rmd-events-organizer' );
			case DateLines::NOTE_PAST:
				return __( 'in the past', 'rmd-events-organizer' );
			case DateLines::NOTE_DUPLICATE:
				return __( 'entered twice', 'rmd-events-organizer' );
		}
		return $code;
	}

	private static function issue_text( string $code ): string {
		switch ( $code ) {
			case 'no_date':
				return __( 'The line does not start with a date.', 'rmd-events-organizer' );
			case 'invalid_date':
				return __( 'This day does not exist.', 'rmd-events-organizer' );
			case 'invalid_time':
				return __( 'A time is not valid. Write it like 10:00.', 'rmd-events-organizer' );
			case 'too_many':
				/* translators: %s: number of dates */
				return sprintf( __( 'An event can have at most %s dates.', 'rmd-events-organizer' ), (string) Validator::MAX_ENTRIES );
		}
		return $code;
	}

	private static function is_german(): bool {
		return 0 === strpos( (string) get_user_locale(), 'de' );
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public static function handle_read(): void {
		ImportPage::guard( self::ACTION_READ );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard().
		$text = isset( $_POST['rmd_eo_dates_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rmd_eo_dates_text'] ) ) : '';
		$year = isset( $_POST['rmd_eo_dates_year'] ) ? absint( $_POST['rmd_eo_dates_year'] ) : 0;
		// phpcs:enable
		$text = substr( $text, 0, self::MAX_LENGTH );
		$year = $year >= 2000 && $year <= 2100 ? $year : 0;
		if ( '' === trim( $text ) ) {
			ImportPage::back( ImportPage::TAB_DATES, [ 'state' => 'dates_empty' ] );
		}

		$parsed = DateLines::parse( $text, Clock::today(), $year );
		set_transient(
			self::DRAFT . get_current_user_id(),
			[
				'text'   => $text,
				'year'   => $year,
				'rows'   => $parsed['rows'],
				'issues' => $parsed['issues'],
			],
			HOUR_IN_SECONDS
		);
		ImportPage::back( ImportPage::TAB_DATES );
	}

	/**
	 * Back to the text, which is kept.
	 */
	public static function handle_edit(): void {
		ImportPage::guard( self::ACTION_EDIT );

		$key   = self::DRAFT . get_current_user_id();
		$draft = get_transient( $key );
		if ( is_array( $draft ) ) {
			set_transient(
				$key,
				[
					'text' => (string) ( $draft['text'] ?? '' ),
					'year' => (int) ( $draft['year'] ?? 0 ),
				],
				HOUR_IN_SECONDS
			);
		}
		ImportPage::back( ImportPage::TAB_DATES );
	}

	public static function handle_create(): void {
		ImportPage::guard( self::ACTION_CREATE );

		$key   = self::DRAFT . get_current_user_id();
		$draft = get_transient( $key );
		if ( ! is_array( $draft ) || empty( $draft['rows'] ) ) {
			ImportPage::back( ImportPage::TAB_DATES, [ 'state' => 'expired' ] );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard().
		$mode     = isset( $_POST['rmd_eo_dates_mode'] ) ? sanitize_key( wp_unslash( $_POST['rmd_eo_dates_mode'] ) ) : '';
		$title    = isset( $_POST['rmd_eo_dates_title'] ) ? sanitize_text_field( wp_unslash( $_POST['rmd_eo_dates_title'] ) ) : '';
		$kind     = isset( $_POST['rmd_eo_dates_kind'] ) ? sanitize_key( wp_unslash( $_POST['rmd_eo_dates_kind'] ) ) : '';
		$status   = isset( $_POST['rmd_eo_dates_status'] ) ? sanitize_key( wp_unslash( $_POST['rmd_eo_dates_status'] ) ) : '';
		$location = isset( $_POST['rmd_eo_dates_location'] ) ? absint( $_POST['rmd_eo_dates_location'] ) : 0;
		$category = isset( $_POST['rmd_eo_dates_category'] ) ? absint( $_POST['rmd_eo_dates_category'] ) : 0;
		// phpcs:enable
		if ( ! in_array( $mode, [ DateLines::MODE_ONE, DateLines::MODE_EACH ], true ) ) {
			ImportPage::back( ImportPage::TAB_DATES, [ 'state' => 'dates_mode' ] );
		}

		$term  = $category > 0 ? get_term( $category, Taxonomies::CATEGORY ) : null;
		$units = DateLines::units(
			(array) $draft['rows'],
			[
				'mode'        => $mode,
				'title'       => $title,
				'kind'        => $kind,
				'status'      => $status,
				'location_id' => $location,
				'category'    => $term instanceof \WP_Term ? $term->name : '',
			]
		);
		// Without a name nothing can be created; in "each" mode lines without a text of their own are missing one.
		if ( [] === $units || ( DateLines::MODE_EACH === $mode && count( $units ) < count( (array) $draft['rows'] ) ) ) {
			ImportPage::back( ImportPage::TAB_DATES, [ 'state' => 'dates_title' ] );
		}

		delete_transient( $key );
		ImportPage::set_plan( ImportPage::TAB_DATES, [ 'units' => $units ] );
		wp_safe_redirect( wp_specialchars_decode( ImportPage::import_url() ) );
		exit;
	}
}
