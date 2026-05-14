# Advanced Odds Comparison Documentation

## Structure

- `advanced-odds-comparison.php` bootstraps constants, class files, and the plugin singleton.
- `includes/class-plugin.php` registers the block, shortcode, settings page, REST controller, and render callback.
- `includes/class-bookmaker-repository.php` centralizes bookmaker, market, and option access.
- `includes/class-odds-provider.php` fetches odds, parses available data, normalizes rows, and caches results.
- `includes/class-odds-scraper.php` scrapes Oddschecker-style comparison pages from the configured source URL.
- `includes/class-odds-converter.php` converts decimal odds to decimal, fractional, and American formats.
- `includes/class-settings-page.php` renders and sanitizes the admin dashboard.
- `includes/class-rest-controller.php` exposes `/wp-json/aoc/v1/odds`.
- `assets/block.js` registers the Gutenberg block.
- `assets/frontend.css` and `assets/admin.css` style the front end and settings page.

## Data Flow

1. An editor inserts the Odds Comparison block and selects event, market, format, source URL, and bookmakers.
2. WordPress calls the PHP render callback because the block is dynamic.
3. `Odds_Provider::get_odds()` checks a transient cache using the bookmaker, market, event, and source URL as key inputs.
4. On a cache miss, `Odds_Provider` runs `aoc_pre_fetch_odds`, uses `Odds_Scraper` for source URL scraping, then falls back to deterministic demo rows when no source URL is configured.
5. Rows are normalized and rendered in the block table.

## Caching

The cache duration is configurable in the admin screen. Cached data is stored with `set_transient()` to keep repeated page views fast and reduce remote requests.

## Odds Conversion

The plugin stores normalized odds as decimal values. Display conversion happens at render time:

- Decimal: `2.50`
- Fractional: `3/2`
- American: `+150` or `-120`

## Extension Points

Use `aoc_pre_fetch_odds` to replace scraping with an API integration.

Use `aoc_scraped_odds_rows` to append rows from a custom HTML parser while keeping the cache and rendering layers unchanged.


Each row should include:

- `bookmaker_key`
- `bookmaker_name`
- `selection`
- `decimal_odds`
- `updated_at`
- `link`

## Notes On Scraping

Odds comparison websites often use client-side rendering, bot protection, and changing markup. This plugin isolates fetching and parsing in `Odds_Provider` so a production project can swap in a stable API feed without changing the block, admin UI, or front-end rendering.
