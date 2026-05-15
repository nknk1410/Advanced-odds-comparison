<?php
/**
 * Cached odds provider.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches live odds data and normalizes it for display.
 */
class Odds_Provider {
	/**
	 * The Odds API refresh interval, in seconds.
	 */
	const API_CACHE_SECONDS = 7200;

	/**
	 * Bookmaker repository.
	 *
	 * @var Bookmaker_Repository
	 */
	private $bookmakers;

	/**
	 * Odds comparison scraper.
	 *
	 * @var Odds_Scraper
	 */
	private $scraper;

	/**
	 * Most recent provider failure reason.
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * Constructor.
	 *
	 * @param Bookmaker_Repository $bookmakers Bookmaker repository.
	 */
	public function __construct( Bookmaker_Repository $bookmakers ) {
		$this->bookmakers = $bookmakers;
		$this->scraper    = new Odds_Scraper();
	}

	/**
	 * Returns cached odds, fetching fresh data on cache miss.
	 *
	 * @param array<int,string> $bookmaker_keys Bookmaker keys.
	 * @param string            $market Market key.
	 * @param string            $event Event name.
	 * @param string            $source_url Optional source URL override.
	 * @return array<int,array<string,string|float>>
	 */
	public function get_odds( array $bookmaker_keys, $market, $event = '', $source_url = '' ) {
		$this->last_error = '';
		$settings       = $this->bookmakers->get_settings();
		$enabled        = $this->bookmakers->get_enabled_bookmakers();
		$bookmaker_keys = array_values( array_intersect( $bookmaker_keys, array_keys( $enabled ) ) );

		if ( empty( $bookmaker_keys ) ) {
			$bookmaker_keys = array_keys( $enabled );
		}

		$source_url = $source_url ? $source_url : $settings['source_url'];
		$cache_key  = 'aoc_odds_' . md5(
			implode( '|', $bookmaker_keys )
			. $market
			. $event
			. $source_url
			. ( $settings['api_key'] ? 'the_odds_api' : '' )
			. $settings['api_sport']
			. $settings['api_regions']
		);
		$cached     = get_transient( $cache_key );

		if ( false !== $cached && is_array( $cached ) && ( ! empty( $cached ) || ( ! $source_url && empty( $settings['api_key'] ) ) ) ) {
			return $cached;
		}

		$odds = $this->fetch_odds( $bookmaker_keys, $market, $event, $source_url );

		if ( ! empty( $odds ) || ( ! $source_url && empty( $settings['api_key'] ) ) ) {
			set_transient( $cache_key, $odds, $this->get_cache_duration( $settings ) );
		}

		return $odds;
	}

	/**
	 * Returns the most recent provider failure reason.
	 *
	 * @return string
	 */
	public function get_last_error() {
		return $this->last_error;
	}

	/**
	 * Returns the cache lifetime for the current data source.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 * @return int
	 */
	private function get_cache_duration( array $settings ) {
		if ( ! empty( $settings['api_key'] ) ) {
			return self::API_CACHE_SECONDS;
		}

		return max( 1, absint( $settings['cache_minutes'] ) ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Fetches and normalizes odds.
	 *
	 * Sites can block scraping or change markup frequently, so this method exposes
	 * filters that let production installs switch to an API or custom parser.
	 *
	 * @param array<int,string> $bookmaker_keys Bookmaker keys.
	 * @param string            $market Market key.
	 * @param string            $event Event name.
	 * @param string            $source_url Source URL.
	 * @return array<int,array<string,string|float>>
	 */
	private function fetch_odds( array $bookmaker_keys, $market, $event, $source_url ) {
		$settings = $this->bookmakers->get_settings();
		$preloaded = apply_filters( 'aoc_pre_fetch_odds', null, $bookmaker_keys, $market, $event, $source_url );

		// Give production installs the first chance to supply stable API/feed data.
		if ( is_array( $preloaded ) ) {
			return $this->normalize_rows( $preloaded, $bookmaker_keys );
		}

		// The Odds API is preferred because protected comparison pages may block scraping.
		if ( ! empty( $settings['api_key'] ) ) {
			$api_rows = $this->fetch_the_odds_api_rows( $settings, $bookmaker_keys, $market, $event, $source_url );
			$api_rows = $this->normalize_rows( $api_rows, $bookmaker_keys );

			if ( ! empty( $api_rows ) ) {
				return $api_rows;
			}

			if ( ! $source_url ) {
				return array();
			}
		}

		// Scraping is kept as a fallback/reference path and reports block reasons cleanly.
		if ( $source_url ) {
			$scraped_rows = $this->scraper->scrape( $source_url, $bookmaker_keys, $market, $event );
			$scraped_rows = $this->normalize_rows( $scraped_rows, $bookmaker_keys );

			if ( ! empty( $scraped_rows ) ) {
				return $scraped_rows;
			}

			$this->last_error = $this->scraper->get_last_error();

			if ( ! $this->last_error ) {
				$this->last_error = __( 'The source URL did not return any usable odds for the selected bookmakers.', 'advanced-odds-comparison' );
			}

			return array();
		}

		return $this->demo_rows( $bookmaker_keys, $event );
	}

	/**
	 * Fetches rows from The Odds API.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 * @param array<int,string>   $bookmaker_keys Bookmaker keys.
	 * @param string              $market Market key.
	 * @param string              $event Event name.
	 * @param string              $source_url Optional source URL.
	 * @return array<int,array<string,mixed>>
	 */
	private function fetch_the_odds_api_rows( array $settings, array $bookmaker_keys, $market, $event, $source_url ) {
		$api_market = $this->map_market_to_api_market( $market );

		if ( ! $api_market ) {
			$this->last_error = __( 'The selected market is not available from The Odds API featured markets.', 'advanced-odds-comparison' );
			return array();
		}

		$sport   = ! empty( $settings['api_sport'] ) ? sanitize_key( $settings['api_sport'] ) : 'soccer_epl';
		$regions = ! empty( $settings['api_regions'] ) ? $this->sanitize_comma_list( $settings['api_regions'] ) : 'uk';
		$url     = add_query_arg(
			array(
				'apiKey'     => $settings['api_key'],
				'regions'    => $regions,
				'markets'    => $api_market,
				'oddsFormat' => 'decimal',
				'dateFormat' => 'iso',
			),
			'https://api.the-odds-api.com/v4/sports/' . rawurlencode( $sport ) . '/odds'
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return array();
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$body          = wp_remote_retrieve_body( $response );
		$payload       = json_decode( $body, true );

		if ( 200 !== $response_code ) {
			$this->last_error = $this->format_api_error( $response_code, $payload );
			return array();
		}

		if ( ! is_array( $payload ) ) {
			$this->last_error = __( 'The Odds API returned an invalid JSON response.', 'advanced-odds-comparison' );
			return array();
		}

		$matched_event = $this->find_api_event( $payload, $event ? $event : $this->event_from_source_url( $source_url ) );

		if ( ! $matched_event ) {
			$this->last_error = __( 'The Odds API did not return a matching event for the current sport and market.', 'advanced-odds-comparison' );
			return array();
		}

		return $this->rows_from_api_event( $matched_event, $api_market, $bookmaker_keys );
	}

	/**
	 * Maps plugin market keys to The Odds API featured market keys.
	 *
	 * @param string $market Plugin market key.
	 * @return string
	 */
	private function map_market_to_api_market( $market ) {
		$map = array(
			'match-winner' => 'h2h',
			'over-under'   => 'totals',
			'handicap'     => 'spreads',
		);

		return isset( $map[ $market ] ) ? $map[ $market ] : '';
	}

	/**
	 * Converts The Odds API bookmaker keys to plugin bookmaker keys.
	 *
	 * @param string $api_key API bookmaker key.
	 * @return string
	 */
	private function plugin_bookmaker_key_from_api_key( $api_key ) {
		$map = array(
			'bet365'        => 'bet365',
			'paddypower'    => 'paddypower',
			'williamhill'   => 'williamhill',
			'ladbrokes'     => 'ladbrokes',
			'ladbrokes_uk'  => 'ladbrokes',
			'coral'         => 'coral',
			'skybet'        => 'skybet',
			'betfair'       => 'betfair',
			'betfair_sb_uk' => 'betfair',
			'betfair_ex_uk' => 'betfair',
			'unibet'        => 'unibet',
			'unibet_uk'     => 'unibet',
			'betvictor'     => 'betvictor',
			'boylesports'   => 'boylesports',
			'betfred_uk'    => 'betfred',
			'sport888'      => '888sport',
			'betway'        => 'betway',
			'matchbook'     => 'matchbook',
			'virginbet'     => 'virginbet',
		);

		$api_key = sanitize_key( $api_key );

		return isset( $map[ $api_key ] ) ? $map[ $api_key ] : $api_key;
	}

	/**
	 * Finds a matching event from The Odds API response.
	 *
	 * @param array<int,array<string,mixed>> $events API events.
	 * @param string                         $event Event search text.
	 * @return array<string,mixed>|null
	 */
	private function find_api_event( array $events, $event ) {
		if ( '' === trim( (string) $event ) ) {
			return isset( $events[0] ) && is_array( $events[0] ) ? $events[0] : null;
		}

		$needle = $this->normalize_event_text( $event );

		foreach ( $events as $api_event ) {
			if ( ! is_array( $api_event ) ) {
				continue;
			}

			$home  = isset( $api_event['home_team'] ) ? $api_event['home_team'] : '';
			$away  = isset( $api_event['away_team'] ) ? $api_event['away_team'] : '';
			$label = $this->normalize_event_text( $home . ' ' . $away );

			if ( $this->event_names_match( $needle, $label ) ) {
				return $api_event;
			}
		}

		return null;
	}

	/**
	 * Builds normalized rows from one API event.
	 *
	 * @param array<string,mixed> $event API event.
	 * @param string              $api_market API market key.
	 * @param array<int,string>   $bookmaker_keys Selected bookmaker keys.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows_from_api_event( array $event, $api_market, array $bookmaker_keys ) {
		$bookmakers = $this->bookmakers->get_enabled_bookmakers();
		$rows       = array();
		$updated_at = isset( $event['commence_time'] ) ? $event['commence_time'] : current_time( 'mysql' );

		if ( empty( $event['bookmakers'] ) || ! is_array( $event['bookmakers'] ) ) {
			$this->last_error = __( 'The matched event does not currently include bookmaker odds.', 'advanced-odds-comparison' );
			return array();
		}

		foreach ( $event['bookmakers'] as $bookmaker ) {
			if ( ! is_array( $bookmaker ) ) {
				continue;
			}

			$key = $this->plugin_bookmaker_key_from_api_key( $bookmaker['key'] ?? '' );

			if ( ! in_array( $key, $bookmaker_keys, true ) || ! isset( $bookmakers[ $key ] ) || empty( $bookmaker['markets'] ) || ! is_array( $bookmaker['markets'] ) ) {
				continue;
			}

			foreach ( $bookmaker['markets'] as $market_data ) {
				if ( ! is_array( $market_data ) || ( $market_data['key'] ?? '' ) !== $api_market || empty( $market_data['outcomes'] ) || ! is_array( $market_data['outcomes'] ) ) {
					continue;
				}

				foreach ( $market_data['outcomes'] as $outcome ) {
					if ( ! is_array( $outcome ) || ! isset( $outcome['price'] ) ) {
						continue;
					}

					$rows[] = array(
						'bookmaker_key'  => $key,
						'bookmaker_name' => isset( $bookmaker['title'] ) ? $bookmaker['title'] : $bookmakers[ $key ]['name'],
						'selection'      => isset( $outcome['name'] ) ? $outcome['name'] : __( 'Main selection', 'advanced-odds-comparison' ),
						'decimal_odds'   => (float) $outcome['price'],
						'updated_at'     => $this->format_api_updated_time( isset( $bookmaker['last_update'] ) ? $bookmaker['last_update'] : $updated_at ),
						'link'           => $bookmakers[ $key ]['link'],
					);
				}
			}
		}

		if ( empty( $rows ) ) {
			$this->last_error = __( 'The Odds API response did not include odds for the selected bookmakers.', 'advanced-odds-comparison' );
		}

		return $rows;
	}

	/**
	 * Formats an API timestamp for display.
	 *
	 * @param string $timestamp ISO timestamp.
	 * @return string
	 */
	private function format_api_updated_time( $timestamp ) {
		$time = strtotime( (string) $timestamp );

		if ( ! $time ) {
			return current_time( 'mysql' );
		}

		return function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s', $time ) : gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * Formats The Odds API error responses.
	 *
	 * @param int                 $response_code HTTP response code.
	 * @param array<string,mixed> $payload Decoded JSON body.
	 * @return string
	 */
	private function format_api_error( $response_code, $payload ) {
		$message = is_array( $payload ) && ! empty( $payload['message'] ) ? $payload['message'] : __( 'Unknown API error.', 'advanced-odds-comparison' );

		return sprintf(
			/* translators: 1: HTTP status code. 2: API error message. */
			__( 'The Odds API returned HTTP %1$d: %2$s', 'advanced-odds-comparison' ),
			(int) $response_code,
			sanitize_text_field( $message )
		);
	}

	/**
	 * Builds an event label from a fallback Oddschecker-style URL.
	 *
	 * @param string $source_url Source URL.
	 * @return string
	 */
	private function event_from_source_url( $source_url ) {
		$path = wp_parse_url( $source_url, PHP_URL_PATH );

		if ( ! $path ) {
			return '';
		}

		$parts = array_values( array_filter( explode( '/', trim( $path, '/' ) ) ) );

		if ( empty( $parts ) ) {
			return '';
		}

		$slug = count( $parts ) > 1 && 'winner' === end( $parts ) ? $parts[ count( $parts ) - 2 ] : end( $parts );
		$slug = str_replace( '-v-', ' vs ', $slug );
		$slug = str_replace( '-', ' ', $slug );

		return ucwords( $slug );
	}

	/**
	 * Normalizes event text for matching.
	 *
	 * @param string $value Event text.
	 * @return string
	 */
	private function normalize_event_text( $value ) {
		$value = strtolower( (string) $value );
		$value = preg_replace( '/\b(v|vs|versus)\b/', ' ', $value );
		$value = preg_replace( '/[^a-z0-9]+/', ' ', $value );

		return trim( preg_replace( '/\s+/', ' ', $value ) );
	}

	/**
	 * Checks if event search text matches an API event label.
	 *
	 * @param string $needle Search text.
	 * @param string $label API event label.
	 * @return bool
	 */
	private function event_names_match( $needle, $label ) {
		$needle_parts = array_filter( explode( ' ', $needle ) );

		if ( empty( $needle_parts ) ) {
			return true;
		}

		foreach ( $needle_parts as $part ) {
			if ( false === strpos( $label, $part ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Sanitizes a comma-separated API parameter list.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function sanitize_comma_list( $value ) {
		$items = array_filter( array_map( 'sanitize_key', explode( ',', (string) $value ) ) );

		return implode( ',', array_unique( $items ) );
	}

	/**
	 * Normalizes arbitrary odds rows.
	 *
	 * @param array<int,array<string,mixed>> $rows Raw rows.
	 * @param array<int,string>              $bookmaker_keys Bookmaker keys.
	 * @return array<int,array<string,string|float>>
	 */
	private function normalize_rows( array $rows, array $bookmaker_keys ) {
		$bookmakers = $this->bookmakers->get_enabled_bookmakers();
		$normalized = array();

		foreach ( $rows as $row ) {
			$key = isset( $row['bookmaker_key'] ) ? sanitize_key( $row['bookmaker_key'] ) : '';

			if ( ! in_array( $key, $bookmaker_keys, true ) || ! isset( $bookmakers[ $key ] ) ) {
				continue;
			}

			$normalized[] = array(
				'bookmaker_key'  => $key,
				'bookmaker_name' => sanitize_text_field( $row['bookmaker_name'] ?? $bookmakers[ $key ]['name'] ),
				'selection'      => sanitize_text_field( $row['selection'] ?? __( 'Main selection', 'advanced-odds-comparison' ) ),
				'decimal_odds'   => max( 1.01, (float) ( $row['decimal_odds'] ?? 2 ) ),
				'updated_at'     => sanitize_text_field( $row['updated_at'] ?? current_time( 'mysql' ) ),
				'link'           => esc_url_raw( $row['link'] ?? $bookmakers[ $key ]['link'] ),
			);
		}

		return $normalized;
	}

	/**
	 * Provides deterministic demo rows when no source URL has been configured.
	 *
	 * @param array<int,string> $bookmaker_keys Bookmaker keys.
	 * @param string            $event Event name.
	 * @return array<int,array<string,string|float>>
	 */
	private function demo_rows( array $bookmaker_keys, $event ) {
		$bookmakers = $this->bookmakers->get_enabled_bookmakers();
		$rows       = array();
		$base       = 1.74;

		foreach ( $bookmaker_keys as $index => $key ) {
			if ( ! isset( $bookmakers[ $key ] ) ) {
				continue;
			}

			$rows[] = array(
				'bookmaker_key'  => $key,
				'bookmaker_name' => $bookmakers[ $key ]['name'],
				'selection'      => $event ? $event : __( 'Main selection', 'advanced-odds-comparison' ),
				'decimal_odds'   => round( $base + ( $index * 0.07 ), 2 ),
				'updated_at'     => current_time( 'mysql' ),
				'link'           => $bookmakers[ $key ]['link'],
			);
		}

		return $rows;
	}
}
