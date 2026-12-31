# Changelog

All notable changes to this plugin are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.9.0] – 2026-12-31

### Added

- **The clicked date on top of the event page.** A visitor who clicks a date in a list or calendar now finds exactly that date set apart on top of the event page (“Selected date”), with the other dates below (“Further dates”). Links in lists and calendars carry the date for this (`?eo_date=2027-01-18`). Events with a single date look as before. Can be switched off under Settings → Event page → Clicked date.

## [0.8.3] – 2026-12-31

### Added

- Settings → Event page: the links at each date (“Add to calendar”, “Enquire about this date”) can be shown as icons instead of text. The text stays as tooltip and for screen readers.

### Changed

- In the looks Card and Banner the links at a date stand beside the date instead of below it; they move below it when there is no room. New wrappers `rmd-eo-event__date-main` and `rmd-eo-event__actions` in the markup of a date.

## [0.8.2] – 2026-12-31

### Added

- Settings → Event page: number of upcoming dates listed on the page of an event (default 10 as before, at most 100).

## [0.8.1] – 2026-12-31

### Added

- Settings → Event page: headings per month or per year between the dates of an event, as in the block “Events”.

## [0.8.0] – 2026-12-31

### Added

- **Standard colours** (Settings → Display): background (white, none or a colour of your own), text, accent and link colour, and border and shadow on or off, for all lists, calendars and event boxes.
- **Accent colour per block** under “Styles” in the block sidebar of all four blocks.
- Settings → Event page: switches for the links to the previous and to the next event that themes print below an event.
- Classes `rmd-eo--no-frame`, `rmd-eo--no-surface` and `rmd-eo--link` on the root element of lists, calendars and event boxes.

### Changed

- **Colours of a block reach its boxes.** Background, text and link colour chosen in the block sidebar used to paint only the area around cards, calendars and event boxes, which stayed white. In looks with boxes they now fill the boxes, and the area around them is no longer painted; lists with calendar sheets and the plain looks are painted as before. Blocks with such colours look different after the update.
- The colours under Settings → Event page are now exceptions to the standard colours: what is left open follows the standard. Its frame setting became a choice (as the standard, border and shadow, no frame); a frame that was switched off stays off.
- The classes `rmd-eo-event--no-frame` and `rmd-eo-event--no-surface` of 0.7.0 are replaced by `rmd-eo--no-frame` and `rmd-eo--no-surface`. Colours of the event page are set in the `style` attribute of the box instead of a rule for `.rmd-eo-event--page`.

## [0.7.0] – 2026-12-31

### Added

- **Settings for the event page** (Settings → Event page): background of the box (white, none or a colour of your own), text colour, accent colour, link colour, border and shadow on or off, and calendar sheets before the dates on or off. Made for themes on which the white box did not fit, such as dark ones.
- Classes `rmd-eo-event--page`, `--no-badge`, `--no-frame` and `--no-surface` on the box of the event page.

### Changed

- The settings page has the tabs **General**, **Display**, **Event page** and **Pages and links**. No setting was removed; “Calendar file” and “Structured data” moved to “Event page”, “Repeat ahead” to “General”.
- Links in the banner of an event take the text colour of the banner, also when a link colour is set.

## [0.6.0] – 2026-12-30

### Added

- **Contact link per date**: an event can show “Enquire about this date” at each upcoming date. The link opens the contact page chosen in the settings and passes the name and date of the event (“Ritteressen (Sat, 17 April 2027, 19:00)”) to a form field whose name can be set (default `your-subject`). In Contact Form 7 the field needs `default:get`. Switched on per event under “Details”.

### Changed

- Blocks **Events** and **Market Dates**: the switch “Links to earlier and later dates” is now two switches, one per link. Shortcodes: `pagination="earlier"` or `pagination="later"` shows only that link; `yes` still shows both.

### Fixed

- **Headings “Dates” and “Location” in the plain style** use the text font instead of the heading font of the theme. With a decorative heading font (e.g. blackletter) the capitals were unreadable.

## [0.5.0] – 2026-12-30

### Added

- **Import from a list of dates** (Events → Import, tab “List of dates”): dates typed or pasted as text, one per line (“Mittwoch, 27. Januar um 17:30 Uhr”, “07.02.2027 11:30”), are read and shown first. They then become one event with all these dates or an event each. Dates without a year take the next such day; a weekday in the line decides between years. Text after the time becomes the note of the date or the name of the event.
- Blocks **Events** and **Market Dates**: filter “Event” to list the dates of one event (shortcodes: `event="123"`), and a switch for the calendar sheet beside each date (shortcodes: `badge="no"`).
- Custom property `--rmd-eo-link` for links in cards and boxes.

### Changed

- The CSV import moved to **Events → Import** (tab “CSV file”) and got a clearer page: steps, a summary of the preview, the list of columns folded away. The import from Events Manager is now the menu item “Events Manager”.
- The filters of the list blocks are open in the sidebar.

### Fixed

- White cards, boxes and calendar sheets were unreadable on themes with a light text colour (white on white). Text on these surfaces now has its own dark default (`--rmd-eo-on-surface`), and links in cards and boxes follow it instead of the link colour of the theme.

## [0.4.0] – 2026-11-20

### Added

- **Looks for every block**, chosen under “Styles” in the block sidebar (shortcodes: attribute `style`). Lists: “Calendar sheet” (new default, with a larger calendar sheet beside each date and more room) and “Cards”. Calendar: “Sheet” (new default) and “Tiles”. Event details: “Card” (new default) and “Banner”. “Plain” is the bare layout for themes with their own stylesheet.
- **Settings “Look of the event page”** (Card, Banner, Plain) for the dates and details on the page of an event, and **“Accent colour”** for calendar sheets, marked days and buttons.
- Custom properties `--rmd-eo-on-accent`, `--rmd-eo-surface`, `--rmd-eo-on-surface`, `--rmd-eo-shadow` and `--rmd-eo-pad`.

### Changed

- Lists, calendars and event pages show the new default look after the update. Choose “Plain” to get the previous, undecorated output back.
- The calendar sheet beside a date shows the month without a full stop. Every date on an event page carries a calendar sheet (hidden in the plain look).

## [0.3.2] – 2026-11-19

### Fixed

- Lists no longer repeat the city after a location whose name already says it (“Meißen, Meißen”, “Kreuzgang Meißen, Meißen”).

## [0.3.1] – 2026-11-19

### Added

- **Filters above the list of events**: upcoming, past, cancelled or not taking part, without a date; by category and by location. The filter by the month an event was written in is gone.

### Changed

- **Status per date**: every single date has its own choice “Takes place”, “We are not taking part” (market dates) or “Cancelled” in its box under “When”, also for dates that are over. The checkbox for the whole market under “Details” is gone; where it was set it can still be taken back.

## [0.3.0] – 2026-11-19

### Added

- **Market dates: “We are not taking part”.** A market that takes place without your stall can be marked as such, as a whole or for single dates. It stays in the lists and is labelled, separate from an event the organiser has cancelled.
- **Coloured stripes** in the list of events and beside the dates in the editor: grey for dates that are over, green for dates to come, red for dates to come that are cancelled or without you.

### Changed

- The menu is called “Events and markets” while market dates are switched on.
- Editor: the kind is chosen with two large buttons; day, times and “All day” of a date are in one row; the fields under “Details” are in an even grid.

## [0.2.0] – 2026-11-19

### Added

- **CSV import** (Events → CSV import): creates events and market dates from a CSV file, one date per line, with locations, categories, tags and details. A preview lists what would be created and every line that cannot be used; a key column joins several dates into one event and lets a file be imported again without duplicates. Column names in English or German, a template can be downloaded.

## [0.1.0] – 2026-11-19

### Added

- **Events** with any number of dates: single dates, dates over several days, and repeating dates by rule (daily, weekly on chosen weekdays, monthly on a day or on the nth weekday, yearly), with excluded days and cancelled dates.
- **Market dates** as a second kind of event, with daily stall hours, stall position and their own list.
- **Locations** with address, reusable across events and created from the event form.
- **Blocks and shortcodes**: Events (`[rmd_events]`), Market Dates (`[rmd_markets]`), Events Calendar (`[rmd_events_calendar]`, as month calendar or small calendar) and Event Details (`[rmd_event]`).
- Event categories with colours, and event tags.
- Calendar file download (.ics) for upcoming dates and schema.org `Event` structured data.
- **Components** (locations, market dates, calendar) can be switched off per site, or fixed in `wp-config.php` with `RMD_EO_MODULES`.
- **Import from Events Manager** (component “Import”, off by default): copies events, locations, categories with colours and tags, whether that plugin is active, inactive or deleted. A series becomes one event with a rule; deleted dates become exclusions, changed or cancelled dates are kept, dates edited on their own become separate events. A preview compares every series with the dates that exist; the import can be repeated and undone, and the old event address can be taken over so that existing links keep working.
- **Pages, widgets and menus after the import**: shortcodes, blocks and widgets of Events Manager are changed to those of this plugin (lists, calendars, single events, the events page), menu items lead to the imported events. Everything without a counterpart is listed. Each change keeps the original and can be put back.
- **Polylang**: events, categories and tags have a language; lists and calendars show the events of the language of the page. The import keeps languages and connected translations.
- **Clean up after Events Manager**: optionally removes the tables, settings, posts, categories, widgets and capabilities that plugin leaves behind when it is deleted.
- Access through the capability `rmd_eo_manage_events`, assignable to roles in the settings.
