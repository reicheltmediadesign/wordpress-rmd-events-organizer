<?php
/**
 * Events → Import: creates many events at once, from a CSV file or from a
 * list of dates typed or pasted as text (one tab each). Both tabs build the
 * same units; this page writes them in batches and reports the result.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Admin;

use RMD\EventsOrganizer\Capabilities;
use RMD\EventsOrganizer\Import\CsvImporter;
use RMD\EventsOrganizer\PostTypes;

defined( 'ABSPATH' ) || exit;

final class ImportPage {

	public const SLUG = 'rmd-eo-import-data';

	public const TAB_CSV   = 'csv';
	public const TAB_DATES = 'dates';

	public const ACTION_IMPORT = 'rmd_eo_csv_import';

	private const STYLE = 'rmd-eo-admin-import';

	/** Events written per request. */
	private const BATCH = 25;

	/** Transient per user: the events to write, and afterwards what the import did. */
	private const PLAN   = 'rmd_eo_csv_plan_';
	private const RESULT = 'rmd_eo_csv_result_';

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ], 14 );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
		add_action( 'admin_post_' . self::ACTION_IMPORT, [ self::class, 'handle_import' ] );
		ImportCsvTab::init();
		ImportDatesTab::init();
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::EVENT,
			__( 'Import events', 'rmd-events-organizer' ),
			__( 'Import', 'rmd-events-organizer' ),
			Capabilities::CAP,
			self::SLUG,
			[ self::class, 'render' ]
		);
	}

	public static function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether a stylesheet is loaded.
		if ( isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			wp_enqueue_style( self::STYLE, RMD_EO_URL . 'assets/css/admin-import.css', [], RMD_EO_VERSION );
		}
	}

	/**
	 * @param array<string, string> $args
	 */
	public static function url( string $tab = self::TAB_CSV, array $args = [] ): string {
		return add_query_arg( [ 'tab' => $tab ] + $args, admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG ) );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public static function render(): void {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to import events.', 'rmd-events-organizer' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what is shown.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$tabs = [
			self::TAB_CSV   => __( 'CSV file', 'rmd-events-organizer' ),
			self::TAB_DATES => __( 'List of dates', 'rmd-events-organizer' ),
		];
		$tab  = isset( $tabs[ $tab ] ) ? $tab : self::TAB_CSV;

		echo '<div class="wrap rmd-eo-import-page"><h1>' . esc_html__( 'Import events', 'rmd-events-organizer' ) . '</h1>';
		self::notices();

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( self::TAB_DATES === $tab ) {
			ImportDatesTab::render();
		} else {
			ImportCsvTab::render();
		}
		echo '</div>';
	}

	/**
	 * The steps of a tab, the current one marked.
	 *
	 * @param list<string> $labels
	 * @param int          $current Index of the current step.
	 */
	public static function steps( array $labels, int $current ): void {
		echo '<ol class="rmd-eo-steps">';
		foreach ( $labels as $index => $label ) {
			$class = $index === $current ? ' is-current' : ( $index < $current ? ' is-done' : '' );
			echo '<li class="rmd-eo-steps__step' . esc_attr( $class ) . '"' . ( $index === $current ? ' aria-current="step"' : '' ) . '><span class="rmd-eo-steps__number" aria-hidden="true">' . (int) ( $index + 1 ) . '</span> ' . esc_html( $label ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * A number with its label, for the summary above a preview.
	 */
	public static function stat( int $number, string $label, string $type = '' ): void {
		echo '<div class="rmd-eo-stat' . ( '' !== $type ? ' rmd-eo-stat--' . esc_attr( $type ) : '' ) . '"><span class="rmd-eo-stat__number">' . (int) $number . '</span> <span class="rmd-eo-stat__label">' . esc_html( $label ) . '</span></div>';
	}

	public static function pill( string $label, string $type ): string {
		return '<span class="rmd-eo-pill rmd-eo-pill--' . esc_attr( $type ) . '">' . esc_html( $label ) . '</span>';
	}

	private static function notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses a message.
		$state  = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$errors = ImportCsvTab::errors() + ImportDatesTab::errors() + [
			'expired' => __( 'The preview has expired. Please start again.', 'rmd-events-organizer' ),
		];
		if ( isset( $errors[ $state ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $errors[ $state ] ) . '</p></div>';
			return;
		}
		if ( 'done' !== $state ) {
			return;
		}

		$result = get_transient( self::RESULT . get_current_user_id() );
		if ( ! is_array( $result ) ) {
			return;
		}
		$message = sprintf(
			/* translators: 1: events created, 2: events updated, 3: locations created, 4: categories and tags created */
			__( 'Import finished: %1$d events created, %2$d updated, %3$d new locations, %4$d new categories and tags.', 'rmd-events-organizer' ),
			(int) ( $result['created'] ?? 0 ),
			(int) ( $result['updated'] ?? 0 ),
			(int) ( $result['locations'] ?? 0 ),
			(int) ( $result['terms'] ?? 0 )
		);
		echo '<div class="notice notice-success"><p>' . esc_html( $message ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=' . PostTypes::EVENT ) ) . '">' . esc_html__( 'Show the events', 'rmd-events-organizer' ) . '</a></p></div>';

		$notes = (array) ( $result['notes'] ?? [] );
		if ( [] === $notes ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Please check:', 'rmd-events-organizer' ) . '</p><ul class="ul-disc">';
		foreach ( $notes as $note ) {
			echo '<li><strong>' . esc_html( (string) $note['title'] ) . '</strong>: ' . esc_html( self::note_text( (string) $note['code'], (string) $note['arg'] ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	private static function note_text( string $code, string $arg ): string {
		switch ( $code ) {
			case CsvImporter::NOTE_IMAGE:
				/* translators: %s: value found in the file */
				return sprintf( __( 'the image “%s” was not found in the media library.', 'rmd-events-organizer' ), $arg );
			case CsvImporter::NOTE_LANGUAGE:
				/* translators: %s: value found in the file */
				return sprintf( __( 'the language “%s” does not exist; the default language was used.', 'rmd-events-organizer' ), $arg );
			case CsvImporter::NOTE_FAILED:
				/* translators: %s: error message */
				return sprintf( __( 'could not be saved (%s).', 'rmd-events-organizer' ), $arg );
		}
		return $code;
	}

	/* ------------------------------------------------------------------ */
	/* Plan and import                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Remembers what a tab wants to import until it is confirmed.
	 *
	 * @param array<string, mixed> $plan Must contain "units".
	 */
	public static function set_plan( string $tab, array $plan ): void {
		delete_transient( self::RESULT . get_current_user_id() );
		set_transient( self::PLAN . get_current_user_id(), [ 'tab' => $tab ] + $plan, HOUR_IN_SECONDS );
	}

	/**
	 * @return array<string, mixed>|null The plan a tab remembered, if there is one.
	 */
	public static function plan( string $tab ): ?array {
		$plan = get_transient( self::PLAN . get_current_user_id() );
		return is_array( $plan ) && ( $plan['tab'] ?? self::TAB_CSV ) === $tab ? $plan : null;
	}

	public static function discard_plan(): void {
		delete_transient( self::PLAN . get_current_user_id() );
	}

	/**
	 * Address that starts the import of the remembered plan.
	 */
	public static function import_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_IMPORT ), self::ACTION_IMPORT );
	}

	public static function handle_import(): void {
		self::guard( self::ACTION_IMPORT );

		$user = get_current_user_id();
		$plan = get_transient( self::PLAN . $user );
		if ( ! is_array( $plan ) || empty( $plan['units'] ) ) {
			self::back( self::TAB_CSV, [ 'state' => 'expired' ] );
		}
		$tab    = self::TAB_DATES === ( $plan['tab'] ?? '' ) ? self::TAB_DATES : self::TAB_CSV;
		$units  = (array) $plan['units'];
		$offset = isset( $_REQUEST['offset'] ) ? absint( $_REQUEST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		$total  = $offset > 0 ? get_transient( self::RESULT . $user ) : [];
		$total  = is_array( $total ) ? $total : [];
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A batch of an import may take longer than a page view.
		}

		$result = CsvImporter::import( array_slice( $units, $offset, self::BATCH ) );
		foreach ( [ 'created', 'updated', 'locations', 'terms' ] as $number ) {
			$total[ $number ] = (int) ( $total[ $number ] ?? 0 ) + $result[ $number ];
		}
		$total['notes'] = array_merge( (array) ( $total['notes'] ?? [] ), $result['notes'] );
		set_transient( self::RESULT . $user, $total, HOUR_IN_SECONDS );

		$next = $offset + self::BATCH;
		if ( $next >= count( $units ) ) {
			delete_transient( self::PLAN . $user );
			self::back( $tab, [ 'state' => 'done' ] );
		}
		MigrationPage::forward(
			wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_IMPORT . '&offset=' . $next ), self::ACTION_IMPORT ),
			/* translators: 1: number of events done, 2: total number of events */
			sprintf( __( 'Importing … %1$d of %2$d events.', 'rmd-events-organizer' ), $next, count( $units ) )
		);
	}

	public static function guard( string $action ): void {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to import events.', 'rmd-events-organizer' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * @param array<string, string> $args
	 * @return never
	 */
	public static function back( string $tab, array $args = [] ): void {
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}
}
