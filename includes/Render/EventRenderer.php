<?php
/**
 * Renders the facts of one event: dates, place and details. Shown on the
 * single event page and by the event details block and shortcode.
 *
 * @package RMD\EventsOrganizer
 */

namespace RMD\EventsOrganizer\Render;

use RMD\EventsOrganizer\Assets;
use RMD\EventsOrganizer\Clock;
use RMD\EventsOrganizer\Domain\Dates;
use RMD\EventsOrganizer\Domain\Kinds;
use RMD\EventsOrganizer\Domain\Occurrence;
use RMD\EventsOrganizer\Domain\Settings as SettingsData;
use RMD\EventsOrganizer\Ics;
use RMD\EventsOrganizer\PostTypes;
use RMD\EventsOrganizer\Query\OccurrenceQuery;
use RMD\EventsOrganizer\Repository\EventRepository;
use RMD\EventsOrganizer\Repository\LocationRepository;
use RMD\EventsOrganizer\Settings;

defined( 'ABSPATH' ) || exit;

final class EventRenderer {

	/** Upcoming dates shown unless the settings for event pages say otherwise. */
	public const MAX_DATES = 10;

	/** Query variable that carries the clicked date from a list or calendar to the event page. */
	public const DATE_VAR = 'eo_date';

	/**
	 * @param array $args class, title (bool): also print the event title as a link,
	 *                    style (one of Domain\Settings::EVENT_STYLES; default: the setting for event pages),
	 *                    page (bool): the box of the event page, which follows the settings
	 *                    for it (calendar sheet, frame, colours),
	 *                    colors (a layer of Domain\Look on top of the standard colours),
	 *                    date ("Y-m-d", only with page): the date a visitor clicked, shown on top.
	 */
	public static function render( int $event_id, array $args = [] ): string {
		$post = get_post( $event_id );
		if ( ! $post || PostTypes::EVENT !== $post->post_type || 'publish' !== $post->post_status ) {
			return '';
		}
		Assets::enqueue_front();

		$kind    = EventRepository::kind( $event_id );
		$details = EventRepository::details( $event_id );
		$html    = '';
		$classes = [];
		$badge   = true;
		$layers  = [];
		$group   = '';
		$limit   = self::MAX_DATES;
		$icons   = false;
		$date    = '';
		if ( ! empty( $args['page'] ) ) {
			$date  = self::selected_dates_on() ? (string) ( $args['date'] ?? '' ) : '';
			$icons = 'icon' === ( ( (array) Settings::get( 'single', [] ) )['buttons'] ?? '' );
			if ( $icons ) {
				$classes[] = 'rmd-eo-event--icon-buttons';
			}
			$limit     = max( 1, (int) ( ( (array) Settings::get( 'single', [] ) )['limit'] ?? self::MAX_DATES ) );
			$badge     = ! empty( ( (array) Settings::get( 'single', [] ) )['badge'] );
			$group     = (string) ( ( (array) Settings::get( 'single', [] ) )['group'] ?? '' );
			$classes[] = 'rmd-eo-event--page';
			if ( ! $badge ) {
				$classes[] = 'rmd-eo-event--no-badge';
			}
			$layers[] = SettingsData::event_page_look( (array) Settings::get() );
		}
		if ( ! empty( $args['colors'] ) ) {
			$layers[] = (array) $args['colors'];
		}

		if ( ! empty( $args['title'] ) ) {
			$html .= sprintf( '<p class="rmd-eo-event__title"><a href="%s">%s</a></p>', esc_url( (string) get_permalink( $post ) ), esc_html( get_the_title( $post ) ) );
		}
		if ( Occurrence::STATUS_CANCELLED === $details['status'] ) {
			$html .= '<p class="rmd-eo-event__status">' . esc_html__( 'This event has been cancelled.', 'rmd-events-organizer' ) . '</p>';
		} elseif ( Occurrence::STATUS_WITHDRAWN === $details['status'] && Kinds::MARKET === $kind ) {
			$html .= '<p class="rmd-eo-event__status">' . esc_html__( 'We are not taking part in this market.', 'rmd-events-organizer' ) . '</p>';
		}

		$html .= self::dates(
			$event_id,
			[
				'contact_url' => ! empty( $details['contact'] ) ? self::contact_page() : '',
				'title'       => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
				'badge'       => $badge,
				'group'       => $group,
				'limit'       => $limit,
				'icons'       => $icons,
				'date'        => $date,
			]
		);
		$html .= self::location( EventRepository::location_id( $event_id ), Kinds::MARKET === $kind ? $details : [] );
		$html .= self::facts( $details );

		if ( '' === $html ) {
			return '';
		}
		$style = (string) ( $args['style'] ?? '' );
		$style = SettingsData::style( '' !== $style ? $style : (string) ( ( (array) Settings::get( 'display', [] ) )['single_style'] ?? '' ), SettingsData::EVENT_STYLES );
		$look  = Appearance::root( ...$layers );
		return sprintf(
			'<div class="%s"%s>%s</div>',
			esc_attr( trim( 'rmd-eo rmd-eo-event rmd-eo-event--' . $kind . ' rmd-eo-event--' . $style . ' ' . implode( ' ', $classes ) . ' ' . $look['classes'] . ' ' . ( $args['class'] ?? '' ) ) ),
			$look['style'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Appearance::root().
			$html
		);
	}

	/**
	 * Address of the contact page from the settings, '' when there is none.
	 */
	private static function contact_page(): string {
		$page_id = (int) ( ( (array) Settings::get( 'pages', [] ) )['contact'] ?? 0 );
		if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		return (string) get_permalink( $page_id );
	}

	/**
	 * Whether lists and calendars pass the clicked date on to the event page.
	 */
	private static function selected_dates_on(): bool {
		return ! empty( ( (array) Settings::get( 'single', [] ) )['selected'] );
	}

	/**
	 * Address of an event for one of its dates. The date travels along, so
	 * the event page can show it on top (setting for event pages).
	 *
	 * @param array $occurrence Needs event_id and start_date.
	 */
	public static function date_url( array $occurrence ): string {
		$url  = (string) get_permalink( (int) ( $occurrence['event_id'] ?? 0 ) );
		$date = (string) ( $occurrence['start_date'] ?? '' );
		if ( '' === $url || ! Dates::is_valid( $date ) || ! self::selected_dates_on() ) {
			return $url;
		}
		return add_query_arg( self::DATE_VAR, $date, $url );
	}

	/**
	 * @param array $options contact_url ('' for no contact links), title (plain, for the
	 *                       contact links), badge (bool), group ('month', 'year' or ''),
	 *                       limit (int), icons (bool), date ("Y-m-d": the date to show on top).
	 */
	private static function dates( int $event_id, array $options ): string {
		$limit    = max( 1, (int) ( $options['limit'] ?? self::MAX_DATES ) );
		$group    = (string) ( $options['group'] ?? '' );
		$selected = self::selected( $event_id, (string) ( $options['date'] ?? '' ) );
		$upcoming = OccurrenceQuery::find(
			[
				'event_id' => $event_id,
				'scope'    => 'upcoming',
				'limit'    => $limit + count( $selected ),
			]
		);
		// Nothing to set apart when the clicked date is the only one left.
		if ( $upcoming['total'] <= count( $selected ) ) {
			$selected = [];
		}
		$chosen = array_map( 'intval', array_column( $selected, 'id' ) );
		$items  = array_slice(
			array_values(
				array_filter(
					$upcoming['items'],
					static function ( array $occurrence ) use ( $chosen ): bool {
						return ! in_array( (int) $occurrence['id'], $chosen, true );
					}
				)
			),
			0,
			$limit
		);
		$more   = $upcoming['total'] - count( $selected ) - count( $items );
		$ended  = false;

		if ( [] === $items ) {
			$items = OccurrenceQuery::find(
				[
					'event_id' => $event_id,
					'scope'    => 'past',
					'limit'    => 1,
				]
			)['items'];
			$ended = true;
		}
		if ( [] === $items ) {
			return '';
		}

		$item = [
			'badge'       => ! empty( $options['badge'] ),
			'icons'       => ! empty( $options['icons'] ),
			'ics'         => ! $ended && ! empty( ( (array) Settings::get( 'display', [] ) )['ics'] ),
			'contact_url' => $ended ? '' : (string) ( $options['contact_url'] ?? '' ),
			'field'       => SettingsData::field_name( (string) ( ( (array) Settings::get( 'contact', [] ) )['field'] ?? '' ) ),
			'title'       => (string) ( $options['title'] ?? '' ),
		];
		$html = '<div class="rmd-eo-event__section rmd-eo-event__dates">';
		if ( [] !== $selected ) {
			// A list of its own, so front.js hides it with its heading once the date is over.
			$html .= '<div class="rmd-eo-event__selected" data-rmd-eo-upcoming>';
			$html .= '<h2 class="rmd-eo-event__heading">' . esc_html__( 'Selected date', 'rmd-events-organizer' ) . '</h2>';
			$html .= '<ul class="rmd-eo-event__date-list">';
			foreach ( $selected as $occurrence ) {
				$html .= self::date_item( $occurrence, $item );
			}
			$html .= '</ul></div>';
		}
		$html .= '<h2 class="rmd-eo-event__heading">' . esc_html( [] !== $selected ? __( 'Further dates', 'rmd-events-organizer' ) : __( 'Dates', 'rmd-events-organizer' ) ) . '</h2>';
		// With headings every month or year is a list of its own; front.js hides a heading together with its list.
		$grouped = '' !== $group && ! $ended;
		$current = null;
		$html   .= $grouped ? '<div class="rmd-eo-event__date-groups" data-rmd-eo-upcoming>' : '<ul class="rmd-eo-event__date-list"' . ( $ended ? '' : ' data-rmd-eo-upcoming' ) . '>';
		foreach ( $items as $occurrence ) {
			if ( $grouped ) {
				$label = ListRenderer::group_label( $occurrence, $group );
				if ( $label !== $current ) {
					$html   .= ( null !== $current ? '</ul>' : '' ) . '<h3 class="rmd-eo-event__group">' . esc_html( $label ) . '</h3><ul class="rmd-eo-event__date-list">';
					$current = $label;
				}
			}
			$html .= self::date_item( $occurrence, $item );
		}
		$html .= $grouped ? '</ul></div>' : '</ul>';

		if ( $ended ) {
			$html .= '<p class="rmd-eo-event__ended">' . esc_html__( 'This date is in the past.', 'rmd-events-organizer' ) . '</p>';
		} elseif ( $more > 0 ) {
			$html .= '<p class="rmd-eo-event__more">' . esc_html(
				sprintf(
					/* translators: %d: number of further dates */
					_n( '… and %d more date.', '… and %d more dates.', $more, 'rmd-events-organizer' ),
					$more
				)
			) . '</p>';
		}

		return $html . '</div>';
	}

	/**
	 * The upcoming dates of an event that start on the given day.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function selected( int $event_id, string $date ): array {
		if ( ! Dates::is_valid( $date ) ) {
			return [];
		}
		$found = OccurrenceQuery::find(
			[
				'event_id' => $event_id,
				'from'     => $date,
				'to'       => $date,
				'order'    => 'asc',
			]
		)['items'];
		$now   = Clock::timestamp();
		return array_values(
			array_filter(
				$found,
				static function ( array $occurrence ) use ( $date, $now ): bool {
					return $date === (string) $occurrence['start_date'] && (int) $occurrence['end_ts'] >= $now;
				}
			)
		);
	}

	/**
	 * One date as a list item.
	 *
	 * @param array $occurrence Row of OccurrenceQuery.
	 * @param array $item       badge, icons, ics (bool), contact_url, field, title.
	 */
	private static function date_item( array $occurrence, array $item ): string {
		$off  = $occurrence['cancelled'] || $occurrence['withdrawn'];
		$html = sprintf( '<li class="rmd-eo-event__date%s" data-end="%d">', $occurrence['cancelled'] ? ' is-cancelled' : ( $occurrence['withdrawn'] ? ' is-withdrawn' : '' ), (int) $occurrence['end_ts'] );
		if ( $item['badge'] ) {
			$html .= '<span class="rmd-eo-event__badge rmd-eo-item__badge" aria-hidden="true">' . ListRenderer::badge( (string) $occurrence['start_date'] ) . '</span>';
		}
		$html .= '<span class="rmd-eo-event__date-text"><span class="rmd-eo-event__date-main"><span class="rmd-eo-event__when">' . esc_html( Formatter::when( $occurrence ) ) . '</span>';
		if ( $occurrence['cancelled'] ) {
			$html .= ' <span class="rmd-eo-event__cancelled">' . esc_html__( 'Cancelled', 'rmd-events-organizer' ) . '</span>';
		} elseif ( $occurrence['withdrawn'] ) {
			$html .= ' <span class="rmd-eo-event__cancelled">' . esc_html__( 'We are not taking part', 'rmd-events-organizer' ) . '</span>';
		}
		if ( '' !== $occurrence['note'] ) {
			$html .= ' <span class="rmd-eo-event__note">' . esc_html( (string) $occurrence['note'] ) . '</span>';
		}
		$html .= '</span>';

		$actions = '';
		if ( $item['ics'] && ! $off ) {
			$actions .= self::action( 'ics', Ics::url( (int) $occurrence['id'] ), __( 'Add to calendar', 'rmd-events-organizer' ), $item['icons'] );
		}
		if ( '' !== $item['contact_url'] && ! $off ) {
			/* translators: 1: name of the event, 2: date and time */
			$subject  = sprintf( _x( '%1$s (%2$s)', 'event and date in the contact form', 'rmd-events-organizer' ), $item['title'], Formatter::when( $occurrence ) );
			$actions .= self::action( 'contact', add_query_arg( $item['field'], rawurlencode( $subject ), $item['contact_url'] ), __( 'Enquire about this date', 'rmd-events-organizer' ), $item['icons'] );
		}
		if ( '' !== $actions ) {
			$html .= ' <span class="rmd-eo-event__actions">' . $actions . '</span>';
		}
		return $html . '</span></li>';
	}

	/**
	 * A link at one date ("Add to calendar", "Enquire about this date"), as
	 * text or as an icon that carries the text as title and for screen readers.
	 *
	 * @param string $type  'ics' or 'contact'.
	 * @param string $url   Target.
	 * @param string $label Text of the link.
	 * @param bool   $icon  Whether to show an icon instead of the text.
	 */
	private static function action( string $type, string $url, string $label, bool $icon ): string {
		if ( ! $icon ) {
			return sprintf( ' <a class="rmd-eo-event__%s" rel="nofollow" href="%s">%s</a>', esc_attr( $type ), esc_url( $url ), esc_html( $label ) );
		}
		$path = 'contact' === $type
			? '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>'
			: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v5M9.5 15.5h5"/>';
		return sprintf(
			' <a class="rmd-eo-event__%1$s" rel="nofollow" href="%2$s" title="%3$s" aria-label="%3$s"><svg class="rmd-eo-event__icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%4$s</svg></a>',
			esc_attr( $type ),
			esc_url( $url ),
			esc_attr( $label ),
			$path
		);
	}

	/**
	 * @param array $market_details Details of a market date (stall), empty otherwise.
	 */
	private static function location( int $location_id, array $market_details ): string {
		$location = LocationRepository::find( $location_id );
		$stall    = (string) ( $market_details['stall'] ?? '' );
		$note     = (string) ( $market_details['stall_note'] ?? '' );
		if ( ! $location && '' === $stall && '' === $note ) {
			return '';
		}

		$html  = '<div class="rmd-eo-event__section rmd-eo-event__location">';
		$html .= '<h2 class="rmd-eo-event__heading">' . esc_html__( 'Location', 'rmd-events-organizer' ) . '</h2>';
		if ( $location ) {
			$name  = '' !== $location['url']
				? sprintf( '<a href="%s">%s</a>', esc_url( $location['url'] ), esc_html( $location['name'] ) )
				: esc_html( $location['name'] );
			$html .= '<p class="rmd-eo-event__place"><strong>' . $name . '</strong>';
			$line  = LocationRepository::one_line( $location['address'] );
			if ( '' !== $line ) {
				$html .= '<br>' . esc_html( $line );
			}
			if ( '' !== $location['address']['url'] ) {
				$html .= sprintf( '<br><a href="%s" rel="noopener">%s</a>', esc_url( $location['address']['url'] ), esc_html__( 'Website of the location', 'rmd-events-organizer' ) );
			}
			$html .= '</p>';
		}
		if ( '' !== $stall ) {
			/* translators: %s: position of the stall, e.g. "Stand 12" */
			$html .= '<p class="rmd-eo-event__stall">' . esc_html( sprintf( __( 'Our stall: %s', 'rmd-events-organizer' ), $stall ) ) . '</p>';
		}
		if ( '' !== $note ) {
			$html .= '<p class="rmd-eo-event__stall-note">' . esc_html( $note ) . '</p>';
		}
		return $html . '</div>';
	}

	private static function facts( array $details ): string {
		$rows = [];
		if ( '' !== $details['organizer_name'] || '' !== $details['organizer_url'] ) {
			$name   = '' !== $details['organizer_name'] ? $details['organizer_name'] : $details['organizer_url'];
			$rows[] = [
				__( 'Organiser', 'rmd-events-organizer' ),
				'' !== $details['organizer_url']
					? sprintf( '<a href="%s" rel="noopener">%s</a>', esc_url( $details['organizer_url'] ), esc_html( $name ) )
					: esc_html( $name ),
			];
		}
		if ( '' !== $details['price_text'] ) {
			$rows[] = [ __( 'Admission', 'rmd-events-organizer' ), esc_html( $details['price_text'] ) ];
		}
		if ( '' !== $details['info_url'] ) {
			$rows[] = [
				__( 'More information', 'rmd-events-organizer' ),
				sprintf( '<a href="%s" rel="noopener">%s</a>', esc_url( $details['info_url'] ), esc_html( (string) wp_parse_url( $details['info_url'], PHP_URL_HOST ) ) ),
			];
		}
		if ( [] === $rows ) {
			return '';
		}

		$html = '<dl class="rmd-eo-event__section rmd-eo-event__facts">';
		foreach ( $rows as [ $label, $value ] ) {
			$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . $value . '</dd>';
		}
		return $html . '</dl>';
	}
}
