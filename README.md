# Advanced Odds Comparison

Advanced Odds Comparison is a WordPress plugin that displays bookmaker odds in a dynamic Gutenberg block and shortcode.

## Features

- Admin settings page under **Settings > Odds Comparison**.
- Ten default bookmaker records with configurable display status and links.
- Configurable markets.
- Cached odds fetching through WordPress transients.
- Oddschecker-style source URL scraping through a dedicated scraper class.
- Dynamic Gutenberg block: **Odds Comparison**.
- Shortcode: `[advanced_odds_comparison]`.
- Decimal, fractional, and American odds conversion.
- Grouped output so each bookmaker is displayed in a single row, with multiple selections and odds stacked inside the same row.
- Filters for replacing the scraper with a production API or custom parser.

## Setup

1. Copy the `advanced-odds-comparison` folder into `wp-content/plugins`.
2. Activate **Advanced Odds Comparison** from the WordPress plugins screen.
3. Open **Settings > Odds Comparison**.
4. Add an Oddschecker comparison page URL in **Source URL**.
5. Select bookmakers and markets, update links, and save.
6. Add the **Odds Comparison** block to a post or page.

## Shortcode Example

```text
[advanced_odds_comparison bookmakers="bet365,skybet,betfair" market="match-winner" event="Arsenal vs Chelsea" format="fractional"]
```

## Extending Data Fetching

Use the `aoc_pre_fetch_odds` filter to provide normalized odds from an API:

```php
add_filter( 'aoc_pre_fetch_odds', function ( $rows, $bookmakers, $market, $event, $source_url ) {
	return array(
		array(
			'bookmaker_key'  => 'bet365',
			'bookmaker_name' => 'Bet365',
			'selection'      => $event,
			'decimal_odds'   => 1.91,
			'updated_at'     => current_time( 'mysql' ),
			'link'           => 'https://www.bet365.com/',
		),
	);
}, 10, 5 );
```

Scraping public sites can be brittle because markup and access rules change. For production, an official feed or custom parser hooked through these filters is recommended.

To follow the assignment's scraping path, enter an Oddschecker comparison page URL in **Source URL**.

Because bookmaker rows are grouped together, the front-end table now shows one row per bookmaker and displays multiple selections and odds for that bookmaker within the same row.
