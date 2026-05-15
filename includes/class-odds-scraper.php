<?php
/**
 * Odds comparison site scraper.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

use DOMDocument;
use DOMXPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scrapes odds rows from an Oddschecker-style comparison page.
 */
class Odds_Scraper {
	/**
	 * Most recent scrape failure reason.
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * Scrapes a source URL and returns raw normalized row candidates.
	 *
	 * @param string            $source_url Source page URL.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @param string            $market Market key.
	 * @param string            $event Event search text.
	 * @return array<int,array<string,mixed>>
	 */
	public function scrape( $source_url, array $bookmaker_keys, $market, $event = '' ) {
		$this->last_error = '';

		$response = wp_remote_get(
			$source_url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => array(
					'accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
					'accept-language' => 'en-GB,en;q=0.9',
					'cache-control'   => 'no-cache',
				),
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return array();
		}

		$html          = wp_remote_retrieve_body( $response );
		$response_code = wp_remote_retrieve_response_code( $response );

		// Cloudflare block pages can return HTML, but they are not usable odds pages.
		if ( $this->is_cloudflare_block_page( $html ) ) {
			$this->last_error = __( 'Oddschecker blocked the server request with Cloudflare, so WordPress did not receive the odds page.', 'advanced-odds-comparison' );
			return array();
		}

		if ( 200 !== $response_code ) {
			$this->last_error = sprintf(
				/* translators: %d: HTTP response code. */
				__( 'The odds source returned HTTP %d.', 'advanced-odds-comparison' ),
				$response_code
			);
			return array();
		}

		if ( ! $html ) {
			$this->last_error = __( 'The odds source returned an empty response.', 'advanced-odds-comparison' );
			return array();
		}

		// Try generic JSON/DOM extraction first, then the Oddschecker-specific text layout.
		$rows = array_merge(
			$this->extract_script_json_rows( $html, $bookmaker_keys, $event ),
			$this->extract_dom_rows( $html, $bookmaker_keys, $event ),
			$this->extract_oddschecker_text_rows( $html, $bookmaker_keys, $event )
		);

		/**
		 * Allows a site-specific parser to add or replace scraped odds rows.
		 *
		 * @param array<int,array<string,mixed>> $rows Scraped row candidates.
		 * @param string                         $html Source HTML.
		 * @param array<int,string>              $bookmaker_keys Allowed bookmaker keys.
		 * @param string                         $market Market key.
		 * @param string                         $event Event search text.
		 * @param string                         $source_url Source URL.
		 */
		$rows = apply_filters( 'aoc_scraped_odds_rows', $rows, $html, $bookmaker_keys, $market, $event, $source_url );

		$rows = $this->unique_rows( $rows );

		if ( empty( $rows ) ) {
			$this->last_error = __( 'No matching bookmaker odds were found in the source page.', 'advanced-odds-comparison' );
		}

		return $rows;
	}

	/**
	 * Returns the most recent scrape failure reason.
	 *
	 * @return string
	 */
	public function get_last_error() {
		return $this->last_error;
	}

	/**
	 * Extracts odds from embedded JSON, including common app state payloads.
	 *
	 * @param string            $html HTML document.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @param string            $event Event search text.
	 * @return array<int,array<string,mixed>>
	 */
	private function extract_script_json_rows( $html, array $bookmaker_keys, $event ) {
		$rows = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $rows;
		}

		libxml_use_internal_errors( true );
		$document = new DOMDocument();
		$document->loadHTML( $html );
		$xpath = new DOMXPath( $document );

		foreach ( $xpath->query( '//script' ) as $script ) {
			$text = trim( html_entity_decode( $script->textContent, ENT_QUOTES, 'UTF-8' ) );

			if ( '' === $text || false === strpos( $text, '{' ) ) {
				continue;
			}

			$json = $this->extract_json_from_script_text( $text );

			if ( ! $json ) {
				continue;
			}

			$payload = json_decode( $json, true );

			if ( ! is_array( $payload ) ) {
				continue;
			}

			$rows = array_merge( $rows, $this->walk_json_for_odds( $payload, $bookmaker_keys, $event ) );
		}

		return $rows;
	}

	/**
	 * Extracts the JSON part of a script tag.
	 *
	 * @param string $text Script content.
	 * @return string
	 */
	private function extract_json_from_script_text( $text ) {
		if ( 0 === strpos( $text, '{' ) || 0 === strpos( $text, '[' ) ) {
			return $text;
		}

		if ( preg_match( '/(?:__NEXT_DATA__|window\.__INITIAL_STATE__|window\.__APOLLO_STATE__|window\.__data)\s*=\s*({.*});?/s', $text, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Recursively searches JSON for bookmaker/outcome/odds records.
	 *
	 * @param mixed             $node Current JSON node.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @param string            $event Event search text.
	 * @return array<int,array<string,mixed>>
	 */
	private function walk_json_for_odds( $node, array $bookmaker_keys, $event ) {
		$rows = array();

		if ( ! is_array( $node ) ) {
			return $rows;
		}

		$row = $this->row_from_json_node( $node, $bookmaker_keys, $event );

		if ( $row ) {
			$rows[] = $row;
		}

		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				$rows = array_merge( $rows, $this->walk_json_for_odds( $child, $bookmaker_keys, $event ) );
			}
		}

		return $rows;
	}

	/**
	 * Builds a row from a JSON object when it contains bookmaker and odds fields.
	 *
	 * @param array<string,mixed> $node JSON object.
	 * @param array<int,string>   $bookmaker_keys Allowed bookmaker keys.
	 * @param string              $event Event search text.
	 * @return array<string,mixed>|null
	 */
	private function row_from_json_node( array $node, array $bookmaker_keys, $event ) {
		$bookmaker_name = $this->first_string_value(
			$node,
			array( 'bookmakerName', 'bookmaker_name', 'bookmaker', 'bookieName', 'providerName', 'operatorName', 'brandName', 'name' )
		);
		$bookmaker_key  = $this->first_string_value(
			$node,
			array( 'bookmakerKey', 'bookmaker_key', 'bookie', 'bookieKey', 'provider', 'operator', 'brand', 'code', 'key' )
		);

		if ( isset( $node['bookmaker'] ) && is_array( $node['bookmaker'] ) ) {
			$bookmaker_name = $bookmaker_name ? $bookmaker_name : $this->first_string_value( $node['bookmaker'], array( 'title', 'name' ) );
			$bookmaker_key  = $bookmaker_key ? $bookmaker_key : $this->first_string_value( $node['bookmaker'], array( 'key', 'code', 'id' ) );
		}

		$matched_key = $this->match_bookmaker_key( $bookmaker_key ? $bookmaker_key : $bookmaker_name, $bookmaker_keys );

		if ( ! $matched_key ) {
			return null;
		}

		$odds = $this->first_string_value(
			$node,
			array( 'decimalOdds', 'decimal_odds', 'priceDecimal', 'bestPriceDecimal', 'price', 'odds', 'fractionalOdds', 'fractional', 'value' )
		);

		if ( ! $odds ) {
			return null;
		}

		$decimal_odds = $this->odds_to_decimal( $odds );

		if ( $decimal_odds <= 1 ) {
			return null;
		}

		$selection = $this->first_string_value(
			$node,
			array( 'selection', 'selectionName', 'outcomeName', 'outcome', 'runnerName', 'participantName', 'teamName', 'label' )
		);

		if ( ! $selection ) {
			$selection = $event ? $event : __( 'Main selection', 'advanced-odds-comparison' );
		}

		$link = $this->first_string_value( $node, array( 'link', 'url', 'href', 'betUrl', 'affiliateUrl', 'deepLink' ) );

		return array(
			'bookmaker_key'  => $matched_key,
			'bookmaker_name' => $bookmaker_name ? $bookmaker_name : $matched_key,
			'selection'      => $selection,
			'decimal_odds'   => $decimal_odds,
			'updated_at'     => current_time( 'mysql' ),
			'link'           => $link,
		);
	}

	/**
	 * Extracts odds from common bookmaker grid attributes.
	 *
	 * @param string            $html HTML document.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @param string            $event Event search text.
	 * @return array<int,array<string,mixed>>
	 */
	private function extract_dom_rows( $html, array $bookmaker_keys, $event ) {
		$rows = array();

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $rows;
		}

		libxml_use_internal_errors( true );
		$document = new DOMDocument();
		$document->loadHTML( $html );
		$xpath = new DOMXPath( $document );
		$query = '//*[@data-bookmaker or @data-bookie or @data-bookie-code or @data-operator or @data-brand or @data-provider]';

		foreach ( $xpath->query( $query ) as $node ) {
			$bookmaker_value = $this->first_attribute_value(
				$node,
				array( 'data-bookmaker', 'data-bookie', 'data-bookie-code', 'data-operator', 'data-brand', 'data-provider' )
			);
			$bookmaker_key = $this->match_bookmaker_key( $bookmaker_value, $bookmaker_keys );

			if ( ! $bookmaker_key ) {
				continue;
			}

			$odds_value = $this->first_attribute_value( $node, array( 'data-odds', 'data-price', 'data-decimal-odds', 'data-best-price' ) );
			$odds_value = $odds_value ? $odds_value : trim( $node->textContent );
			$decimal    = $this->odds_to_decimal( $odds_value );

			if ( $decimal <= 1 ) {
				continue;
			}

			$selection = $this->first_attribute_value( $node, array( 'data-selection', 'data-outcome', 'aria-label', 'title' ) );
			$link      = 'a' === strtolower( $node->nodeName ) ? $node->getAttribute( 'href' ) : '';

			$rows[] = array(
				'bookmaker_key'  => $bookmaker_key,
				'bookmaker_name' => $bookmaker_value,
				'selection'      => $selection ? $selection : ( $event ? $event : __( 'Main selection', 'advanced-odds-comparison' ) ),
				'decimal_odds'   => $decimal,
				'updated_at'     => current_time( 'mysql' ),
				'link'           => $link,
			);
		}

		return $rows;
	}

	/**
	 * Extracts odds from Oddschecker's rendered text/image-alt layout.
	 *
	 * Oddschecker currently exposes bookmaker names through image alt text and
	 * odds through grouped text blocks. This parser preserves every sportsbook
	 * column position, then only returns rows for the enabled bookmakers.
	 *
	 * @param string            $html HTML document.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @param string            $event Event search text.
	 * @return array<int,array<string,mixed>>
	 */
	private function extract_oddschecker_text_rows( $html, array $bookmaker_keys, $event ) {
		if ( false === stripos( $html, 'oddschecker' ) || ! class_exists( 'DOMDocument' ) ) {
			return array();
		}

		libxml_use_internal_errors( true );
		$document = new DOMDocument();
		$document->loadHTML( $html );

		$tokens = array();
		$this->collect_dom_tokens( $document->documentElement, $tokens );
		$tokens = $this->normalize_tokens( $tokens );

		$quickbet_index = $this->find_token_index( $tokens, 'QuickBet' );
		$sports_index   = $this->find_token_index( $tokens, 'Sportsbooks', $quickbet_index ? $quickbet_index : 0 );
		$first_odds     = $this->find_token_index( $tokens, 'Odds', $sports_index ? $sports_index : 0 );

		if ( false === $sports_index || false === $first_odds ) {
			return array();
		}

		$outcomes = $this->extract_oddschecker_outcomes( $tokens, $quickbet_index, $sports_index, $event );
		$slots    = $this->extract_oddschecker_bookmaker_slots( $tokens, $sports_index, $first_odds, $bookmaker_keys );

		if ( empty( $outcomes ) || empty( $slots ) ) {
			return array();
		}

		$odds_groups = $this->extract_oddschecker_odds_groups( $tokens, $first_odds, count( $slots ) );
		$rows        = array();

		foreach ( array_slice( $outcomes, 0, count( $odds_groups ) ) as $outcome_index => $selection ) {
			foreach ( $slots as $slot_index => $slot ) {
				if ( empty( $odds_groups[ $outcome_index ][ $slot_index ] ) || ! in_array( $slot['key'], $bookmaker_keys, true ) ) {
					continue;
				}

				$decimal = $this->odds_to_decimal( $odds_groups[ $outcome_index ][ $slot_index ] );

				if ( $decimal <= 1 ) {
					continue;
				}

				$rows[] = array(
					'bookmaker_key'  => $slot['key'],
					'bookmaker_name' => $slot['name'],
					'selection'      => $selection,
					'decimal_odds'   => $decimal,
					'updated_at'     => current_time( 'mysql' ),
					'link'           => '',
				);
			}
		}

		return $rows;
	}

	/**
	 * Collects visible text and useful image labels in document order.
	 *
	 * @param \DOMNode          $node Current node.
	 * @param array<int,string> $tokens Output tokens.
	 * @return void
	 */
	private function collect_dom_tokens( $node, array &$tokens ) {
		if ( XML_TEXT_NODE === $node->nodeType || XML_CDATA_SECTION_NODE === $node->nodeType ) {
			$value = $this->clean_token( $node->nodeValue );

			if ( '' !== $value ) {
				$tokens[] = $value;
			}
		}

		if ( XML_ELEMENT_NODE === $node->nodeType && method_exists( $node, 'hasAttribute' ) ) {
			foreach ( array( 'alt', 'aria-label', 'title' ) as $attribute ) {
				if ( $node->hasAttribute( $attribute ) ) {
					$value = $this->clean_token( $node->getAttribute( $attribute ) );

					if ( '' !== $value ) {
						$tokens[] = $value;
					}
				}
			}
		}

		if ( $node->hasChildNodes() ) {
			foreach ( $node->childNodes as $child ) {
				$this->collect_dom_tokens( $child, $tokens );
			}
		}
	}

	/**
	 * Extracts the outcome labels that precede the first sportsbook grid.
	 *
	 * @param array<int,string> $tokens Tokens.
	 * @param int|false         $start Start index.
	 * @param int               $end End index.
	 * @param string            $event Event fallback.
	 * @return array<int,string>
	 */
	private function extract_oddschecker_outcomes( array $tokens, $start, $end, $event ) {
		$candidates = array();
		$start      = false === $start ? 0 : $start;

		for ( $index = $start; $index < $end; $index++ ) {
			$token = $tokens[ $index ];

			if ( $this->is_ignored_oddschecker_token( $token ) || $this->is_odds_token( $token ) || preg_match( '/^\d+(?:\.\d+)?%$/', $token ) ) {
				continue;
			}

			$candidates[] = $token;
		}

		$candidates = array_slice( $candidates, -3 );

		if ( count( $candidates ) >= 2 ) {
			return $candidates;
		}

		if ( $event && false !== stripos( $event, ' vs ' ) ) {
			$teams = array_map( 'trim', preg_split( '/\s+vs\s+/i', $event ) );

			if ( 2 === count( $teams ) ) {
				return array( $teams[1], $teams[0], __( 'Draw', 'advanced-odds-comparison' ) );
			}
		}

		return array();
	}

	/**
	 * Extracts sportsbook columns from tokens between Sportsbooks and Odds.
	 *
	 * @param array<int,string> $tokens Tokens.
	 * @param int               $start Start index.
	 * @param int               $end End index.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @return array<int,array<string,string>>
	 */
	private function extract_oddschecker_bookmaker_slots( array $tokens, $start, $end, array $bookmaker_keys ) {
		$slots            = array();
		$last_key         = '';
		$all_known_keys   = array_unique( array_merge( $bookmaker_keys, array_keys( $this->oddschecker_bookmaker_names() ) ) );
		$bookmaker_names  = $this->oddschecker_bookmaker_names();

		for ( $index = $start; $index < $end; $index++ ) {
			$key = $this->match_bookmaker_key( $tokens[ $index ], $all_known_keys );

			if ( ! $key || $key === $last_key ) {
				continue;
			}

			$slots[]  = array(
				'key'  => $key,
				'name' => isset( $bookmaker_names[ $key ] ) ? $bookmaker_names[ $key ] : $tokens[ $index ],
			);
			$last_key = $key;
		}

		return $slots;
	}

	/**
	 * Extracts full sportsbook odds groups, skipping smaller exchange groups.
	 *
	 * @param array<int,string> $tokens Tokens.
	 * @param int               $start Start index.
	 * @param int               $slot_count Number of sportsbook columns.
	 * @return array<int,array<int,string>>
	 */
	private function extract_oddschecker_odds_groups( array $tokens, $start, $slot_count ) {
		$groups = array();

		for ( $index = $start; $index < count( $tokens ); $index++ ) {
			if ( 'Odds' !== $tokens[ $index ] ) {
				continue;
			}

			$odds = array();

			for ( $next = $index + 1; $next < count( $tokens ) && count( $odds ) < $slot_count; $next++ ) {
				if ( ! $this->append_odds_from_token( $tokens[ $next ], $odds ) && ! empty( $odds ) ) {
					break;
				}
			}

			if ( count( $odds ) >= $slot_count ) {
				$groups[] = array_slice( $odds, 0, $slot_count );
			}

			if ( count( $groups ) >= 3 ) {
				break;
			}
		}

		return $groups;
	}

	/**
	 * Appends odds values parsed from one token.
	 *
	 * @param string            $token Token.
	 * @param array<int,string> $odds Odds list.
	 * @return bool Whether the token contained odds.
	 */
	private function append_odds_from_token( $token, array &$odds ) {
		if ( ! preg_match_all( '/(?:[+-]\d+|\d+\s*\/\s*\d+|\d+\.\d+)/', $token, $matches ) ) {
			return false;
		}

		foreach ( $matches[0] as $value ) {
			$odds[] = preg_replace( '/\s+/', '', $value );
		}

		return true;
	}

	/**
	 * Finds a token index.
	 *
	 * @param array<int,string> $tokens Tokens.
	 * @param string            $needle Token to find.
	 * @param int               $start Start index.
	 * @return int|false
	 */
	private function find_token_index( array $tokens, $needle, $start = 0 ) {
		for ( $index = max( 0, (int) $start ); $index < count( $tokens ); $index++ ) {
			if ( $needle === $tokens[ $index ] ) {
				return $index;
			}
		}

		return false;
	}

	/**
	 * Cleans a text token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private function clean_token( $token ) {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $token ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Normalizes and deduplicates empty tokens.
	 *
	 * @param array<int,string> $tokens Raw tokens.
	 * @return array<int,string>
	 */
	private function normalize_tokens( array $tokens ) {
		$normalized = array();

		foreach ( $tokens as $token ) {
			$token = $this->clean_token( $token );

			if ( '' !== $token ) {
				$normalized[] = $token;
			}
		}

		return $normalized;
	}

	/**
	 * Returns the first scalar value for the given field names.
	 *
	 * @param array<string,mixed> $node Source array.
	 * @param array<int,string>   $keys Field names.
	 * @return string
	 */
	private function first_string_value( array $node, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $node[ $key ] ) && is_scalar( $node[ $key ] ) && '' !== (string) $node[ $key ] ) {
				return (string) $node[ $key ];
			}
		}

		return '';
	}

	/**
	 * Returns the first available attribute value.
	 *
	 * @param \DOMNode          $node DOM node.
	 * @param array<int,string> $attributes Attribute names.
	 * @return string
	 */
	private function first_attribute_value( $node, array $attributes ) {
		foreach ( $attributes as $attribute ) {
			if ( method_exists( $node, 'hasAttribute' ) && $node->hasAttribute( $attribute ) ) {
				return $node->getAttribute( $attribute );
			}
		}

		return '';
	}

	/**
	 * Matches scraped bookmaker text to a configured bookmaker key.
	 *
	 * @param string            $value Scraped bookmaker value.
	 * @param array<int,string> $bookmaker_keys Allowed bookmaker keys.
	 * @return string
	 */
	private function match_bookmaker_key( $value, array $bookmaker_keys ) {
		$value = sanitize_key( $value );

		if ( '' === $value ) {
			return '';
		}

		foreach ( $bookmaker_keys as $key ) {
			$normalized_key = sanitize_key( $key );
			$aliases        = $this->bookmaker_aliases( $normalized_key );

			if ( in_array( $value, $aliases, true ) || false !== strpos( $value, $normalized_key ) || false !== strpos( $normalized_key, $value ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Returns common bookmaker aliases used by comparison sites.
	 *
	 * @param string $key Bookmaker key.
	 * @return array<int,string>
	 */
	private function bookmaker_aliases( $key ) {
		$aliases = array(
			'bet365'        => array( 'bet365', 'bet-365', 'b365' ),
			'paddypower'    => array( 'paddypower', 'paddy-power', 'paddypoweruk', 'pp' ),
			'williamhill'   => array( 'williamhill', 'william-hill', 'willhill', 'wh' ),
			'ladbrokes'     => array( 'ladbrokes', 'lads' ),
			'coral'         => array( 'coral' ),
			'skybet'        => array( 'skybet', 'sky-bet' ),
			'betfair'       => array( 'betfair', 'betfair-sportsbook', 'betfairexchange', 'betfair-exchange' ),
			'unibet'        => array( 'unibet' ),
			'betvictor'     => array( 'betvictor', 'bet-victor', 'bv' ),
			'boylesports'   => array( 'boylesports', 'boyle-sports', 'boyle', 'boylesport', 'boyle-sport' ),
			'betfred'       => array( 'betfred' ),
			'888sport'      => array( '888sport', '888-sport' ),
			'spreadex'      => array( 'spreadex', 'spread-ex' ),
			'betmgm'        => array( 'betmgm', 'betmgm-uk', 'bet-mgm', 'bet-mgm-uk' ),
			'10bet'         => array( '10bet', 'tenbet' ),
			'starsports'    => array( 'starsports', 'star-sports' ),
			'pricedup'      => array( 'pricedup', 'priced-up' ),
			'sportingindex' => array( 'sportingindex', 'sporting-index' ),
			'betgoodwin'    => array( 'betgoodwin', 'bet-goodwin' ),
			'virginbet'     => array( 'virginbet', 'virgin-bet' ),
			'quinnbet'      => array( 'quinnbet', 'quinn-bet' ),
			'betway'        => array( 'betway' ),
			'bettom'        => array( 'bettom', 'bet-tom' ),
			'bresbet'       => array( 'bresbet', 'bres-bet' ),
			'akbets'        => array( 'akbets', 'ak-bets' ),
			'matchbook'     => array( 'matchbook' ),
		);

		return isset( $aliases[ $key ] ) ? $aliases[ $key ] : array( $key );
	}

	/**
	 * Returns known Oddschecker bookmaker display names.
	 *
	 * @return array<string,string>
	 */
	private function oddschecker_bookmaker_names() {
		return array(
			'bet365'        => 'Bet365',
			'paddypower'    => 'Paddy Power',
			'williamhill'   => 'William Hill',
			'ladbrokes'     => 'Ladbrokes',
			'coral'         => 'Coral',
			'skybet'        => 'Sky Bet',
			'betfair'       => 'Betfair',
			'unibet'        => 'Unibet',
			'betvictor'     => 'BetVictor',
			'boylesports'   => 'BoyleSports',
			'betfred'       => 'Betfred',
			'888sport'      => '888sport',
			'spreadex'      => 'Spreadex',
			'betmgm'        => 'BetMGM UK',
			'10bet'         => '10bet',
			'starsports'    => 'Star Sports',
			'pricedup'      => 'PricedUp',
			'sportingindex' => 'Sporting Index',
			'betgoodwin'    => 'BetGoodwin',
			'virginbet'     => 'Virgin Bet',
			'quinnbet'      => 'QuinnBet',
			'betway'        => 'Betway',
			'bettom'        => 'BetTom',
			'bresbet'       => 'BresBet',
			'akbets'        => 'AK Bets',
			'matchbook'     => 'Matchbook',
		);
	}

	/**
	 * Checks whether a token should be ignored while finding selections.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	private function is_ignored_oddschecker_token( $token ) {
		$ignored = array(
			'QuickBet',
			'Sportsbooks',
			'Exchanges',
			'Best Odds',
			'Shortening',
			'Drifting',
			'Sign up offers',
			'Special offers',
			'Compare All Odds',
			'Win Market',
		);

		if ( in_array( $token, $ignored, true ) ) {
			return true;
		}

		return false !== stripos( $token, 'icon' ) || false !== stripos( $token, 'quick-bets' );
	}

	/**
	 * Checks whether a token contains only odds values.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	private function is_odds_token( $token ) {
		$without_odds = trim( preg_replace( '/(?:[+-]\d+|\d+\s*\/\s*\d+|\d+\.\d+)/', '', $token ) );

		return '' === $without_odds;
	}

	/**
	 * Detects Cloudflare block pages.
	 *
	 * @param string $html HTML response.
	 * @return bool
	 */
	private function is_cloudflare_block_page( $html ) {
		if ( '' === (string) $html ) {
			return false;
		}

		return false !== stripos( $html, 'Attention Required! | Cloudflare' )
			|| false !== stripos( $html, 'Sorry, you have been blocked' )
			|| false !== stripos( $html, 'cf-error-details' );
	}

	/**
	 * Converts scraped fractional, decimal, or American odds to decimal odds.
	 *
	 * @param string|float|int $odds Odds value.
	 * @return float
	 */
	private function odds_to_decimal( $odds ) {
		$odds = trim( (string) $odds );

		if ( preg_match( '/(\d+)\s*\/\s*(\d+)/', $odds, $matches ) && (int) $matches[2] > 0 ) {
			return round( ( (int) $matches[1] / (int) $matches[2] ) + 1, 2 );
		}

		if ( preg_match( '/^[+-]\d+$/', $odds ) ) {
			$american = (int) $odds;

			if ( $american > 0 ) {
				return round( ( $american / 100 ) + 1, 2 );
			}

			return round( ( 100 / abs( $american ) ) + 1, 2 );
		}

		if ( preg_match( '/\d+(?:\.\d+)?/', $odds, $matches ) ) {
			return (float) $matches[0];
		}

		return 0;
	}

	/**
	 * Removes duplicate rows from repeated app state payloads.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function unique_rows( array $rows ) {
		$seen   = array();
		$unique = array();

		foreach ( $rows as $row ) {
			$key = md5( wp_json_encode( array( $row['bookmaker_key'] ?? '', $row['selection'] ?? '', $row['decimal_odds'] ?? '' ) ) );

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$unique[]     = $row;
		}

		return $unique;
	}
}
