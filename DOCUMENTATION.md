# Advanced Odds Comparison Documentation

## Requirement Summary

The WordPress plugin that can fetch and display live bookmaker odds, allow administrators to choose bookmakers and markets, provide a Gutenberg block, convert odds formats, use caching for performance, and include clear code comments and documentation.

The implementation follows those requirements with one practical exception: direct scraping from Oddschecker-style pages is blocked by Cloudflare because server-side WordPress requests look automated. The plugin therefore includes a scraper attempt with block detection, but uses The Odds API as the recommended reliable live-data path.

## Architecture

The plugin is split into small classes so each part has one main responsibility.

- `advanced-odds-comparison.php` bootstraps constants, includes class files, and starts the plugin singleton.
- `includes/class-plugin.php` registers the Gutenberg block, shortcode, front-end styles, and render callback.
- `includes/class-bookmaker-repository.php` centralizes default bookmakers, market labels, and saved settings.
- `includes/class-odds-provider.php` chooses the data source, handles caching, calls The Odds API, calls the scraper fallback, and normalizes rows.
- `includes/class-odds-scraper.php` requests source URL HTML, detects Cloudflare blocks, and extracts odds from JSON, DOM attributes, or Oddschecker-style rendered text.
- `includes/class-odds-converter.php` converts normalized decimal odds to decimal, fractional, or American display formats.
- `includes/class-settings-page.php` renders and sanitizes the WordPress admin settings page.
- `includes/class-rest-controller.php` exposes odds data at `/wp-json/aoc/v1/odds`.
- `assets/block.js` registers the dynamic Gutenberg block and editor controls.
- `assets/frontend.css` styles the front-end odds table.
- `assets/admin.css` styles the admin settings screen.

## Data Flow

1. An administrator configures data source settings, enabled bookmakers, markets, links, and cache duration.
2. An editor inserts the **Odds Comparison** block or shortcode and selects event, market, odds format, source URL, and bookmakers.
3. WordPress calls the PHP render callback because the block is dynamic.
4. `Plugin::render_block()` sanitizes attributes and requests odds from `Odds_Provider::get_odds()`.
5. `Odds_Provider` builds a cache key from bookmakers, market, event, source URL, API settings, and regions.
6. On a cache hit, the provider returns transient data immediately.
7. On a cache miss, the provider checks `aoc_pre_fetch_odds`, then tries The Odds API if configured.
8. If API data is unavailable and a source URL exists, the provider calls `Odds_Scraper`.
9. If no API key and no source URL are configured, deterministic demo rows are returned so the block can still be previewed.
10. Rows are normalized, grouped by bookmaker, converted to the selected odds format, and rendered in the table.

## Data Source Strategy

### The Odds API

The Odds API is the preferred live-data method because it provides structured JSON and avoids scraping blocks. The plugin currently maps these markets:

- `match-winner` to `h2h`.
- `over-under` to `totals`.
- `handicap` to `spreads`.

The API fetcher matches the requested event against home and away team names. If no event is supplied, it uses the first returned event.

### Source URL Scraper

The scraper is included for the assignment's scraping requirement and as a fallback path. It tries three parsing strategies:

- Embedded JSON or application state in script tags.
- DOM elements with bookmaker and odds data attributes.
- Oddschecker-style visible text and image alt text.

The scraper also checks for Cloudflare block pages. When a block page is detected, the provider stores a clear error message instead of caching bad or empty odds as valid live data.

### Demo Rows

When no API key and no source URL are configured, the plugin returns deterministic demo rows. This keeps the block, shortcode, and styling testable without external credentials.

## Caching

Caching is handled with WordPress transients.

- API data uses `Odds_Provider::API_CACHE_SECONDS`, currently two hours.
- Scraper/demo data uses the admin-configured cache duration in minutes.
- Empty scraper/API failures are not cached as successful live data, so a later request can retry.

The cache key includes the selected bookmakers, market, event label, source URL, API key presence, API sport, and API regions.

## Admin Settings

The settings page is available at **Settings > Odds Comparison**.

Administrators can configure:

- The Odds API key.
- API sport key.
- API regions.
- Fallback/source URL.
- Cache duration.
- Bookmakers to display.
- Affiliate or bookmaker links.
- Markets to enable.

All submitted values are sanitized before saving.

## Gutenberg Block

The block is registered as `advanced-odds-comparison/odds-table`.

Block attributes:

- `bookmakers`: selected bookmaker keys.
- `market`: selected market key.
- `event`: event label or search text.
- `oddsFormat`: `decimal`, `fractional`, or `american`.
- `sourceUrl`: optional source URL override.

The block uses `ServerSideRender` in the editor and a PHP render callback on the front end.

## Shortcode

```text
[advanced_odds_comparison bookmakers="bet365,skybet,betfair" market="match-winner" event="Arsenal vs Chelsea" format="fractional"]
```

Supported attributes:

- `bookmakers`
- `market`
- `event`
- `format`
- `source_url`

## REST API

Endpoint:

```text
GET /wp-json/aoc/v1/odds
```

Query parameters:

- `bookmakers`: comma-separated bookmaker keys.
- `market`: market key.
- `event`: event search text.
- `source_url`: optional source URL override.

The response includes enabled bookmakers, enabled markets, and normalized odds rows.

## Normalized Odds Row

Every data source is normalized to this shape:

```php
array(
	'bookmaker_key'  => 'bet365',
	'bookmaker_name' => 'Bet365',
	'selection'      => 'Arsenal',
	'decimal_odds'   => 1.91,
	'updated_at'     => '2026-05-15 10:30:00',
	'link'           => 'https://www.bet365.com/',
)
```

The renderer groups these rows by `bookmaker_key`, so one bookmaker can show multiple selections and odds in the same table row.

## Extension Points

Use `aoc_pre_fetch_odds` to replace all built-in data fetching with a custom source:

```php
add_filter( 'aoc_pre_fetch_odds', function ( $rows, $bookmakers, $market, $event, $source_url ) {
	return array(
		array(
			'bookmaker_key'  => 'bet365',
			'bookmaker_name' => 'Bet365',
			'selection'      => 'Arsenal',
			'decimal_odds'   => 1.91,
			'updated_at'     => current_time( 'mysql' ),
			'link'           => 'https://www.bet365.com/',
		),
	);
}, 10, 5 );
```

Use `aoc_scraped_odds_rows` to extend or replace rows parsed from source URL HTML:

```php
add_filter( 'aoc_scraped_odds_rows', function ( $rows, $html, $bookmakers, $market, $event, $source_url ) {
	// Add site-specific parsing here when the source HTML is available.
	return $rows;
}, 10, 6 );
```

## Scraping Limitation

Scraping could not be fully implemented as a dependable live-data method because Cloudflare blocked automated server-side requests and treated them as bot traffic. The scraper class therefore remains isolated and defensive:

- It sends browser-like request headers.
- It checks for known Cloudflare block-page markers.
- It avoids returning fake scraped rows when the page is blocked.
- It allows custom parser filters for environments where valid HTML is available.

This design keeps the plugin usable with a real API now and leaves a clean place to add a compliant data feed later.
