<?php
/**
 * Events → Settings (Settings API). Only administrators see this page; it
 * decides which parts of the plugin exist on the site.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Admin;

use RMD\EventsOrganizer\Capabilities;
use RMD\EventsOrganizer\Domain\Settings as SettingsData;
use RMD\EventsOrganizer\Modules;
use RMD\EventsOrganizer\PostTypes;
use RMD\EventsOrganizer\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const SLUG = 'rmd-eo-settings';
	public const CAP  = 'manage_options';

	/** @var array<string, string> Section => tab it is shown on. */
	private static array $section_tabs = [];

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_init', [ self::class, 'fields' ] );
		add_filter( 'plugin_action_links_' . RMD_EO_BASENAME, [ self::class, 'action_links' ] );
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::EVENT,
			__( 'Events Settings', 'rmd-events-organizer' ),
			__( 'Settings', 'rmd-events-organizer' ),
			self::CAP,
			self::SLUG,
			[ self::class, 'render' ]
		);
	}

	/**
	 * @param array<int|string, string> $links
	 * @return array<int|string, string>
	 */
	public static function action_links( array $links ): array {
		if ( current_user_can( self::CAP ) ) {
			array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'rmd-events-organizer' ) ) );
		}
		return $links;
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG );
	}

	/**
	 * @return array<string, string> Tab => label; the first one is shown by default.
	 */
	public static function tabs(): array {
		return [
			'general' => __( 'General', 'rmd-events-organizer' ),
			'display' => __( 'Display', 'rmd-events-organizer' ),
			'event'   => __( 'Event page', 'rmd-events-organizer' ),
			'pages'   => __( 'Pages and links', 'rmd-events-organizer' ),
		];
	}

	public static function fields(): void {
		self::section( 'modules', __( 'Components', 'rmd-events-organizer' ), [ self::class, 'modules_intro' ], 'general' );
		self::field( 'modules.locations', __( 'Locations', 'rmd-events-organizer' ), 'modules', 'module', [ 'checkbox_label' => __( 'Manage locations with an address and assign them to events', 'rmd-events-organizer' ) ] );
		self::field( 'modules.markets', __( 'Market dates', 'rmd-events-organizer' ), 'modules', 'module', [ 'checkbox_label' => __( 'Enter markets where the business has a stall and list them separately', 'rmd-events-organizer' ) ] );
		self::field( 'modules.calendar', __( 'Calendar', 'rmd-events-organizer' ), 'modules', 'module', [ 'checkbox_label' => __( 'Month calendar and small calendar as block and shortcode', 'rmd-events-organizer' ) ] );

		self::field( 'modules.migration', __( 'Import', 'rmd-events-organizer' ), 'modules', 'module', [ 'checkbox_label' => __( 'Import events from Events Manager (adds the menu item “Events Manager”)', 'rmd-events-organizer' ) ] );

		self::section( 'repeat', __( 'Repeating events', 'rmd-events-organizer' ), '__return_empty_string', 'general' );
		self::field(
			'calendar.horizon_months',
			__( 'Repeat ahead (months)', 'rmd-events-organizer' ),
			'repeat',
			'number',
			[
				'min'         => SettingsData::MIN_HORIZON,
				'max'         => SettingsData::MAX_HORIZON,
				'description' => __( 'How far into the future dates of repeating events without an end are created.', 'rmd-events-organizer' ),
			]
		);

		self::section( 'access', __( 'Access', 'rmd-events-organizer' ), [ self::class, 'access_intro' ], 'general' );
		self::field( 'roles', __( 'Roles that may manage events', 'rmd-events-organizer' ), 'access', 'roles' );

		self::section( 'danger', __( 'Uninstall', 'rmd-events-organizer' ), '__return_empty_string', 'general' );
		self::field( 'delete_on_uninstall', __( 'Delete data', 'rmd-events-organizer' ), 'danger', 'checkbox', [ 'checkbox_label' => __( 'Delete all events, locations, categories and settings when the plugin is deleted', 'rmd-events-organizer' ) ] );

		self::section( 'display', __( 'Lists and calendars', 'rmd-events-organizer' ), [ self::class, 'display_intro' ], 'display' );
		self::field(
			'display.list_limit',
			__( 'Dates per list', 'rmd-events-organizer' ),
			'display',
			'number',
			[
				'min'         => 1,
				'max'         => SettingsData::MAX_LIMIT,
				'description' => __( 'Used when a block or shortcode does not set its own limit.', 'rmd-events-organizer' ),
			]
		);
		self::field( 'display.show_end_time', __( 'End time', 'rmd-events-organizer' ), 'display', 'checkbox', [ 'checkbox_label' => __( 'Show the end time of events', 'rmd-events-organizer' ) ] );

		self::section( 'colors', __( 'Standard colours', 'rmd-events-organizer' ), [ self::class, 'colors_intro' ], 'display' );
		self::field(
			'colors.background',
			__( 'Background', 'rmd-events-organizer' ),
			'colors',
			'background',
			[
				'default_label' => __( 'White', 'rmd-events-organizer' ),
				'description'   => __( 'Background of cards, calendars, boxes and calendar sheets. “No background” lets the background of the page show through; the text then takes the colour of the page unless you choose one below.', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'colors.text',
			__( 'Text', 'rmd-events-organizer' ),
			'colors',
			'color',
			[
				'picker'      => '#1d2327',
				'description' => __( 'Text on that background. Without your own colour: black or white, whichever is easier to read on the background.', 'rmd-events-organizer' ),
			]
		);
		self::field( 'display.accent', __( 'Accent colour', 'rmd-events-organizer' ), 'colors', 'color', [ 'description' => __( 'Colour of calendar sheets, marked days and buttons. Without your own colour a dark grey is used. Events of a category with its own colour keep that one.', 'rmd-events-organizer' ) ] );
		self::field(
			'colors.link',
			__( 'Links', 'rmd-events-organizer' ),
			'colors',
			'color',
			[
				'picker'      => '#2271b1',
				'description' => __( 'Without your own colour links in boxes take the text colour, all others the link colour of the theme.', 'rmd-events-organizer' ),
			]
		);
		self::field( 'colors.frame', __( 'Frame', 'rmd-events-organizer' ), 'colors', 'checkbox', [ 'checkbox_label' => __( 'Draw a border and a shadow around cards, calendars and boxes', 'rmd-events-organizer' ) ] );

		self::section( 'single', __( 'Content', 'rmd-events-organizer' ), [ self::class, 'single_intro' ], 'event' );
		self::field( 'display.single_details', __( 'Dates and details', 'rmd-events-organizer' ), 'single', 'checkbox', [ 'checkbox_label' => __( 'Show dates, location and details above the description automatically', 'rmd-events-organizer' ) ] );
		self::field(
			'display.single_style',
			__( 'Look', 'rmd-events-organizer' ),
			'single',
			'select',
			[
				'options'     => [
					'default' => __( 'Card', 'rmd-events-organizer' ),
					'banner'  => __( 'Banner', 'rmd-events-organizer' ),
					'plain'   => __( 'Plain', 'rmd-events-organizer' ),
				],
				'description' => __( 'Card: dates and location side by side in a box. Banner: the dates on the accent colour. Plain: text only, the look is left to the theme.', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'single.badge',
			__( 'Calendar sheet', 'rmd-events-organizer' ),
			'single',
			'checkbox',
			[
				'checkbox_label' => __( 'Show a calendar sheet before each date', 'rmd-events-organizer' ),
				'description'    => __( 'The plain look never shows calendar sheets.', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'single.selected',
			__( 'Clicked date', 'rmd-events-organizer' ),
			'single',
			'checkbox',
			[
				'checkbox_label' => __( 'Show the date a visitor clicked in a list or calendar on top, the other dates below it', 'rmd-events-organizer' ),
				'description'    => __( 'Links in lists and calendars then carry the date in their address (“?eo_date=2027-01-18”). Events with a single date look as before.', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'single.limit',
			__( 'Number of dates', 'rmd-events-organizer' ),
			'single',
			'number',
			[
				'min'         => 1,
				'max'         => SettingsData::MAX_LIMIT,
				'description' => __( 'How many upcoming dates of an event are listed. Further dates are counted below the list (“… and 5 more dates”).', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'single.group',
			__( 'Headings between the dates', 'rmd-events-organizer' ),
			'single',
			'select',
			[
				'options'     => [
					''      => __( 'None', 'rmd-events-organizer' ),
					'month' => __( 'Per month', 'rmd-events-organizer' ),
					'year'  => __( 'Per year', 'rmd-events-organizer' ),
				],
				'description' => __( 'For events with many dates: a heading for every month or year.', 'rmd-events-organizer' ),
			]
		);
		self::field(
			'single.buttons',
			__( 'Links at the dates', 'rmd-events-organizer' ),
			'single',
			'select',
			[
				'options'     => [
					'text' => __( 'Written out', 'rmd-events-organizer' ),
					'icon' => __( 'Icons only', 'rmd-events-organizer' ),
				],
				'description' => __( '“Add to calendar” and “Enquire about this date” stand beside each date. As icons they take less room; the text appears when pointing at them.', 'rmd-events-organizer' ),
			]
		);
		self::field( 'display.ics', __( 'Calendar file', 'rmd-events-organizer' ), 'single', 'checkbox', [ 'checkbox_label' => __( 'Offer “Add to calendar” (.ics) for upcoming dates', 'rmd-events-organizer' ) ] );
		self::field( 'display.structured_data', __( 'Structured data', 'rmd-events-organizer' ), 'single', 'checkbox', [ 'checkbox_label' => __( 'Describe events for search engines (schema.org JSON-LD)', 'rmd-events-organizer' ) ] );
		self::field( 'single.nav_prev', __( 'Link to the previous event', 'rmd-events-organizer' ), 'single', 'checkbox', [ 'checkbox_label' => __( 'Show the link to the previous event below an event', 'rmd-events-organizer' ) ] );
		self::field(
			'single.nav_next',
			__( 'Link to the next event', 'rmd-events-organizer' ),
			'single',
			'checkbox',
			[
				'checkbox_label' => __( 'Show the link to the next event below an event', 'rmd-events-organizer' ),
				'description'    => __( 'These two links come from the theme, which orders events by the day they were published, not by their dates. Not every theme shows them.', 'rmd-events-organizer' ),
			]
		);

		self::section( 'single_colors', __( 'Colours and frame', 'rmd-events-organizer' ), [ self::class, 'single_colors_intro' ], 'event' );
		self::field(
			'single.background',
			__( 'Background', 'rmd-events-organizer' ),
			'single_colors',
			'background',
			[
				'default_label' => __( 'As the standard', 'rmd-events-organizer' ),
				'description'   => __( '“No background” lets the background of the page show through; the text then takes the colour of the page unless you choose one below.', 'rmd-events-organizer' ),
			]
		);
		self::field( 'single.text', __( 'Text', 'rmd-events-organizer' ), 'single_colors', 'color', [ 'picker' => '#1d2327' ] );
		self::field( 'single.accent', __( 'Accent colour', 'rmd-events-organizer' ), 'single_colors', 'color', [ 'description' => __( 'Calendar sheets, buttons and the banner.', 'rmd-events-organizer' ) ] );
		self::field( 'single.link', __( 'Links', 'rmd-events-organizer' ), 'single_colors', 'color', [ 'picker' => '#2271b1' ] );
		self::field(
			'single.frame',
			__( 'Frame', 'rmd-events-organizer' ),
			'single_colors',
			'select',
			[
				'options' => [
					''    => __( 'As the standard', 'rmd-events-organizer' ),
					'on'  => __( 'Border and shadow', 'rmd-events-organizer' ),
					'off' => __( 'No frame', 'rmd-events-organizer' ),
				],
			]
		);

		self::section( 'pages', __( 'Pages and addresses', 'rmd-events-organizer' ), [ self::class, 'pages_intro' ], 'pages' );
		self::field( 'pages.events', __( 'Events page', 'rmd-events-organizer' ), 'pages', 'page', [ 'description' => __( 'The page that shows the events list. Days in the small calendar link to it.', 'rmd-events-organizer' ) ] );
		self::field( 'permalinks.event_slug', __( 'Address of events', 'rmd-events-organizer' ), 'pages', 'slug' );
		self::field( 'permalinks.location_public', __( 'Location pages', 'rmd-events-organizer' ), 'pages', 'checkbox', [ 'checkbox_label' => __( 'Locations have their own public page', 'rmd-events-organizer' ) ] );
		self::field( 'permalinks.location_slug', __( 'Address of locations', 'rmd-events-organizer' ), 'pages', 'slug' );

		self::section( 'contact', __( 'Contact link', 'rmd-events-organizer' ), [ self::class, 'contact_intro' ], 'pages' );
		self::field( 'pages.contact', __( 'Contact page', 'rmd-events-organizer' ), 'contact', 'page', [ 'description' => __( 'The page with your contact form. Without a page no contact links are shown.', 'rmd-events-organizer' ) ] );
		self::field(
			'contact.field',
			__( 'Name of the form field', 'rmd-events-organizer' ),
			'contact',
			'text',
			[
				/* translators: %s: example of a form tag, do not translate */
				'description' => sprintf( __( 'The field that receives the name and date of the event. The form has to accept values from the address of the page; in Contact Form 7 add “default:get” to the field, for example %s.', 'rmd-events-organizer' ), '[text your-subject default:get]' ),
			]
		);
	}

	public static function display_intro(): void {
		echo '<p>' . esc_html__( 'Each list and calendar has its own look under “Styles” in the block sidebar. The page of a single event has its own tab here.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function single_intro(): void {
		echo '<p>' . esc_html__( 'The box with dates, location and details on the page of an event. The block “Event Details” is set up in the editor instead: look and colours under “Styles” in the block sidebar.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function single_colors_intro(): void {
		echo '<p>' . esc_html__( 'Only where the box on event pages should differ from the standard colours under “Display”. What you leave open here follows the standard. Background, text and frame apply to the looks “Card” and “Banner”.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function colors_intro(): void {
		echo '<p>' . esc_html__( 'Fit lists, calendars and event boxes to your theme. Every colour is optional. The plain looks stay without colours. A single block can differ: its colours are in the block sidebar under “Styles”.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function modules_intro(): void {
		echo '<p>' . esc_html__( 'Switch off what this website does not need. A component that is off adds no menu items, blocks or pages.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function pages_intro(): void {
		echo '<p>' . esc_html__( 'Changing an address changes the links of all events. Visitors and search engines that know the old links will no longer find them.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function contact_intro(): void {
		echo '<p>' . esc_html__( 'Events can show a link “Enquire about this date” at each upcoming date. It opens the contact page and fills in the name and date of the event. Switch it on per event under “Details”.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function access_intro(): void {
		echo '<p>' . esc_html__( 'Administrators always have access. Tick the roles that should also see the Events menu and edit events, locations and categories. These settings stay reserved for administrators.', 'rmd-events-organizer' ) . '</p>';
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'rmd-events-organizer' ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Events Settings', 'rmd-events-organizer' ) . '</h1>';
		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Set by core after a successful save.
			add_settings_error( Settings::OPTION, 'rmd_eo_saved', __( 'Settings saved.', 'rmd-events-organizer' ), 'success' );
		}
		settings_errors( Settings::OPTION );

		$tabs    = self::tabs();
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects the tab to show.
		$current = isset( $tabs[ $current ] ) ? $current : (string) array_key_first( $tabs );
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $tab => $label ) {
			printf(
				'<a class="nav-tab%s" href="%s"%s>%s</a>',
				$tab === $current ? ' nav-tab-active' : '',
				esc_url( add_query_arg( 'tab', $tab, self::url() ) ),
				$tab === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		// Each tab posts only its own fields; Settings::sanitize() keeps the rest.
		echo '<form method="post" action="options.php">';
		settings_fields( Settings::GROUP );
		do_settings_sections( self::page( $current ) );
		submit_button();
		echo '</form></div>';
	}

	/** Settings API page of a tab. */
	private static function page( string $tab ): string {
		return self::SLUG . '-' . $tab;
	}

	/**
	 * @param callable $intro Prints the text below the heading.
	 */
	private static function section( string $id, string $title, $intro, string $tab ): void {
		self::$section_tabs[ $id ] = $tab;
		add_settings_section( $id, $title, $intro, self::page( $tab ) );
	}

	private static function field( string $key, string $label, string $section, string $type, array $args = [] ): void {
		add_settings_field(
			$key,
			$label,
			[ self::class, 'render_field' ],
			self::page( self::$section_tabs[ $section ] ),
			$section,
			[
				'key'       => $key,
				'type'      => $type,
				'label_for' => in_array( $type, [ 'checkbox', 'module', 'roles', 'color' ], true ) ? '' : 'rmd-eo-' . str_replace( '.', '-', $key ),
			] + $args
		);
	}

	/**
	 * @param array<string, mixed> $args
	 */
	public static function render_field( array $args ): void {
		$path  = explode( '.', (string) $args['key'] );
		$name  = Settings::OPTION . '[' . implode( '][', $path ) . ']';
		$id    = 'rmd-eo-' . implode( '-', $path );
		$value = Settings::get( $path[0] );
		if ( isset( $path[1] ) ) {
			$value = is_array( $value ) ? ( $value[ $path[1] ] ?? null ) : null;
		}

		switch ( $args['type'] ) {
			case 'number':
				printf(
					'<input type="number" id="%s" name="%s" value="%d" min="%d" max="%d" class="small-text">',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) $value,
					(int) ( $args['min'] ?? 0 ),
					(int) ( $args['max'] ?? 999 )
				);
				break;

			case 'text':
				printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text code">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;

			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( (array) ( $args['options'] ?? [] ) as $option => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $option ), selected( (string) $value, (string) $option, false ), esc_html( (string) $label ) );
				}
				echo '</select>';
				break;

			case 'color':
				// An unticked box posts the empty value of the hidden field, a ticked one the colour.
				printf( '<input type="hidden" name="%s" value="">', esc_attr( $name ) );
				printf(
					'<label><input type="checkbox" %s onchange="this.parentNode.nextElementSibling.disabled = ! this.checked"> %s</label> ',
					checked( '' !== (string) $value, true, false ),
					esc_html__( 'Use my own colour', 'rmd-events-organizer' )
				);
				printf(
					'<input type="color" id="%s" name="%s" value="%s" %s>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( '' !== (string) $value ? (string) $value : (string) ( $args['picker'] ?? '#3a7bd5' ) ),
					disabled( '' === (string) $value, true, false )
				);
				break;

			case 'background':
				// The colour field follows the list and wins when it is enabled; "custom" alone is no valid value.
				$mode = in_array( (string) $value, [ '', SettingsData::TRANSPARENT ], true ) ? (string) $value : 'custom';
				printf( '<select id="%s" name="%s" onchange="this.nextElementSibling.disabled = \'custom\' !== this.value">', esc_attr( $id ), esc_attr( $name ) );
				foreach (
					[
						''                        => (string) ( $args['default_label'] ?? '' ),
						SettingsData::TRANSPARENT => __( 'No background', 'rmd-events-organizer' ),
						'custom'                  => __( 'My own colour', 'rmd-events-organizer' ),
					] as $option => $label
				) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $option ), selected( $mode, $option, false ), esc_html( $label ) );
				}
				echo '</select> ';
				printf(
					'<input type="color" name="%s" value="%s" aria-label="%s" %s>',
					esc_attr( $name ),
					esc_attr( 'custom' === $mode ? (string) $value : '#ffffff' ),
					esc_attr__( 'Background colour', 'rmd-events-organizer' ),
					disabled( 'custom' !== $mode, true, false )
				);
				break;

			case 'slug':
				printf(
					'<code>%s</code><input type="text" id="%s" name="%s" value="%s" class="regular-text code"><code>/…</code>',
					esc_html( trailingslashit( home_url() ) ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			case 'page':
				wp_dropdown_pages(
					[
						'name'              => esc_attr( $name ),
						'id'                => esc_attr( $id ),
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( '— None —', 'rmd-events-organizer' ),
						'option_none_value' => '0',
					]
				);
				break;

			case 'module':
				$module = (string) ( $path[1] ?? '' );
				if ( Modules::is_locked( $module ) ) {
					printf(
						'<label><input type="checkbox" %s disabled> %s</label><p class="description">%s</p>',
						checked( Modules::is_on( $module ), true, false ),
						esc_html( (string) ( $args['checkbox_label'] ?? '' ) ),
						esc_html__( 'Fixed by your web developer for this website.', 'rmd-events-organizer' )
					);
					return;
				}
				self::checkbox( $id, $name, (bool) $value, (string) ( $args['checkbox_label'] ?? '' ) );
				break;

			case 'checkbox':
				self::checkbox( $id, $name, (bool) $value, (string) ( $args['checkbox_label'] ?? __( 'Enabled', 'rmd-events-organizer' ) ) );
				break;

			case 'roles':
				$can_edit = current_user_can( 'promote_users' );
				$selected = (array) $value;
				echo '<fieldset>';
				printf(
					'<label><input type="checkbox" checked disabled> %s <span class="description">(%s)</span></label><br>',
					esc_html( translate_user_role( 'Administrator' ) ),
					esc_html__( 'always', 'rmd-events-organizer' )
				);
				if ( $can_edit ) {
					printf( '<input type="hidden" name="%s" value="1">', esc_attr( Settings::OPTION . '[roles_submitted]' ) );
				}
				foreach ( Capabilities::selectable_roles() as $slug => $label ) {
					printf(
						'<label><input type="checkbox" name="%s" value="%s" %s %s> %s</label><br>',
						esc_attr( $name . '[]' ),
						esc_attr( $slug ),
						checked( in_array( $slug, $selected, true ), true, false ),
						$can_edit ? '' : 'disabled',
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;
		}

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	private static function checkbox( string $id, string $name, bool $checked, string $label ): void {
		printf( '<input type="hidden" name="%s" value="0">', esc_attr( $name ) );
		printf(
			'<label><input type="checkbox" id="%s" name="%s" value="1" %s> %s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}
}
