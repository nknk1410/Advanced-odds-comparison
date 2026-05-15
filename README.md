# Advanced Odds Comparison

Advanced Odds Comparison is a WordPress plugin that displays bookmaker odds in a dynamic Gutenberg block and shortcode. It was built for the assignment requirement to compare odds from multiple bookmakers, provide admin controls, convert odds formats, cache fetched data, and keep the implementation modular.

## Important Note About Scraping

The original requirement asked for live odds by scraping an odds comparison website such as Oddschecker. A scraper module is included, but direct scraping is blocked by Cloudflare because WordPress server requests are treated as automated bot traffic. When that happens, the plugin detects the block and returns a clean failure state instead of showing incorrect odds.

For reliable live data, the plugin supports The Odds API as the preferred data source. Scraping remains available as a fallback/reference path and can also be replaced with a custom parser through WordPress filters.

## Features

- Admin settings page under **Settings > Odds Comparison**.
- Configurable bookmaker display status and affiliate/bookmaker links.
- Default bookmaker list with Bet365, Paddy Power, William Hill, Ladbrokes, Coral, Sky Bet, Betfair, Unibet, BetVictor, BoyleSports, Betfred, 888sport, Betway, Matchbook, and Virgin Bet.
- Configurable markets: Match Winner, Over/Under, Handicap, and Both Teams To Score.
- The Odds API integration for live odds when an API key is configured.
- Optional Oddschecker-style source URL scraper with Cloudflare block detection.
- Cached odds fetching through WordPress transients.
- Dynamic Gutenberg block: **Odds Comparison**.
- Shortcode: `[advanced_odds_comparison]`.
- Decimal, fractional, and American odds display formats.
- Grouped front-end table so each bookmaker appears once, with multiple selections stacked in the same row.
- REST endpoint for odds data at `/wp-json/aoc/v1/odds`.
- Filters for replacing the data source with a production API, feed, or custom parser.

## Installation

1. Copy the `advanced-odds-comparison` folder into `wp-content/plugins`.
2. Activate **Advanced Odds Comparison** from the WordPress plugins screen.
3. Open **Settings > Odds Comparison**.
4. Configure the data source, bookmakers, markets, links, and cache duration.
5. Add the **Odds Comparison** block to a post or page, or use the shortcode.

## Data Source Setup

### Recommended: The Odds API

1. Add your API key in **Settings > Odds Comparison > The Odds API Key**.
2. Keep the default sport key `soccer_epl`, or enter another sport key supported by The Odds API.
3. Set regions such as `uk`, `eu`, `us`, or `au`.
4. Save settings.

When an API key is present, the plugin tries The Odds API first. API results are cached for two hours by default in the provider class to reduce remote requests and quota usage.

### Fallback: Source URL Scraping

1. Add an Oddschecker-style comparison URL in **Source URL**.
2. Leave the API key empty, or use the source URL as a fallback when API data is unavailable.
3. Save settings.

Scraping may fail if the website blocks automated requests with Cloudflare or changes its page markup. This limitation is documented because it was encountered during implementation.

## Gutenberg Block

Add the **Odds Comparison** block in the WordPress editor. The block settings allow editors to choose:

- Event label.
- Source URL override.
- Market.
- Odds format.
- Bookmakers to display.

The block is dynamic, so the front-end table is rendered by PHP each time WordPress renders the post.

## Shortcode Example

```text
[advanced_odds_comparison bookmakers="bet365,skybet,betfair" market="match-winner" event="Arsenal vs Chelsea" format="fractional"]
```

Optional shortcode attributes:

- `bookmakers`: comma-separated bookmaker keys.
- `market`: market key such as `match-winner`, `over-under`, `handicap`, or `both-teams`.
- `event`: event label or API event search text.
- `format`: `decimal`, `fractional`, or `american`.
- `source_url`: optional source URL override.

## REST Endpoint

```text
/wp-json/aoc/v1/odds?bookmakers=bet365,skybet&market=match-winner&event=Arsenal%20vs%20Chelsea
```

The endpoint returns enabled bookmakers, enabled markets, and normalized odds rows.

## Extending Data Fetching

Use the `aoc_pre_fetch_odds` filter to provide normalized rows from a stable API or feed:

```php
add_filter( 'aoc_pre_fetch_odds', function ( $rows, $bookmakers, $market, $event, $source_url ) {
	return array(
		array(
			'bookmaker_key'  => 'bet365',
			'bookmaker_name' => 'Bet365',
			'selection'      => $event ? $event : 'Main selection',
			'decimal_odds'   => 1.91,
			'updated_at'     => current_time( 'mysql' ),
			'link'           => 'https://www.bet365.com/',
		),
	);
}, 10, 5 );
```

Use `aoc_scraped_odds_rows` when you want to keep the scraper request but add a site-specific parser for the returned HTML.

## Project Files

- `advanced-odds-comparison.php`: plugin bootstrap and class loader.
- `includes/class-plugin.php`: block, shortcode, rendering, and output grouping.
- `includes/class-bookmaker-repository.php`: default bookmakers, markets, and saved settings.
- `includes/class-odds-provider.php`: data source selection, caching, API fetch, scraping fallback, and row normalization.
- `includes/class-odds-scraper.php`: source URL request, Cloudflare detection, and scraper parsers.
- `includes/class-odds-converter.php`: odds format conversion.
- `includes/class-settings-page.php`: admin settings UI and sanitization.
- `includes/class-rest-controller.php`: REST API route.
- `assets/block.js`: Gutenberg block registration.
- `assets/frontend.css`: front-end table styles.
- `assets/admin.css`: admin settings styles.

## Known Limitation

Cloudflare-protected odds websites may block server-side scraping. This is why the plugin is structured so the data layer can be swapped for an official odds API or custom feed without changing the block, shortcode, admin UI, or front-end table.
