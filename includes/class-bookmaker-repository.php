<?php
/**
 * Bookmaker configuration repository.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads configured bookmakers and markets from WordPress options.
 */
class Bookmaker_Repository {
	const OPTION_NAME = 'aoc_settings';

	/**
	 * Returns default bookmaker records.
	 *
	 * @return array<string,array<string,string|bool>>
	 */
	public function get_default_bookmakers() {
		return array(
			'bet365'        => array( 'name' => 'Bet365', 'enabled' => true, 'link' => 'https://www.bet365.com/' ),
			'paddypower'    => array( 'name' => 'Paddy Power', 'enabled' => true, 'link' => 'https://www.paddypower.com/' ),
			'williamhill'   => array( 'name' => 'William Hill', 'enabled' => true, 'link' => 'https://sports.williamhill.com/' ),
			'ladbrokes'     => array( 'name' => 'Ladbrokes', 'enabled' => true, 'link' => 'https://sports.ladbrokes.com/' ),
			'coral'         => array( 'name' => 'Coral', 'enabled' => true, 'link' => 'https://sports.coral.co.uk/' ),
			'skybet'        => array( 'name' => 'Sky Bet', 'enabled' => true, 'link' => 'https://m.skybet.com/' ),
			'betfair'       => array( 'name' => 'Betfair', 'enabled' => true, 'link' => 'https://www.betfair.com/' ),
			'unibet'        => array( 'name' => 'Unibet', 'enabled' => true, 'link' => 'https://www.unibet.com/' ),
			'betvictor'     => array( 'name' => 'BetVictor', 'enabled' => true, 'link' => 'https://www.betvictor.com/' ),
			'boylesports'   => array( 'name' => 'BoyleSports', 'enabled' => true, 'link' => 'https://www.boylesports.com/' ),
			'betfred'       => array( 'name' => 'Betfred', 'enabled' => true, 'link' => 'https://www.betfred.com/' ),
			'888sport'      => array( 'name' => '888sport', 'enabled' => true, 'link' => 'https://www.888sport.com/' ),
			'betway'        => array( 'name' => 'Betway', 'enabled' => true, 'link' => 'https://betway.com/' ),
			'matchbook'     => array( 'name' => 'Matchbook', 'enabled' => true, 'link' => 'https://www.matchbook.com/' ),
			'virginbet'     => array( 'name' => 'Virgin Bet', 'enabled' => true, 'link' => 'https://www.virginbet.com/' ),
		);
	}

	/**
	 * Returns default market records.
	 *
	 * @return array<string,string>
	 */
	public function get_default_markets() {
		return array(
			'match-winner' => __( 'Match Winner', 'advanced-odds-comparison' ),
			'over-under'   => __( 'Over/Under', 'advanced-odds-comparison' ),
			'handicap'     => __( 'Handicap', 'advanced-odds-comparison' ),
			'both-teams'   => __( 'Both Teams To Score', 'advanced-odds-comparison' ),
		);
	}

	/**
	 * Returns merged settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_settings() {
		$defaults = array(
			'bookmakers'    => $this->get_default_bookmakers(),
			'markets'       => array_keys( $this->get_default_markets() ),
			'api_key'       => '',
			'api_sport'     => 'soccer_epl',
			'api_regions'   => 'uk',
			'source_url'    => '',
			'cache_minutes' => 120,
		);

		$settings = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $settings ) ) {
			return $defaults;
		}

		$settings['bookmakers'] = isset( $settings['bookmakers'] ) && is_array( $settings['bookmakers'] )
			? array_replace_recursive( $defaults['bookmakers'], $settings['bookmakers'] )
			: $defaults['bookmakers'];

		$settings['markets']       = isset( $settings['markets'] ) && is_array( $settings['markets'] ) ? array_map( 'sanitize_key', $settings['markets'] ) : $defaults['markets'];
		$settings['api_key']       = isset( $settings['api_key'] ) ? sanitize_text_field( $settings['api_key'] ) : '';
		$settings['api_sport']     = isset( $settings['api_sport'] ) ? sanitize_key( $settings['api_sport'] ) : $defaults['api_sport'];
		$settings['api_regions']   = isset( $settings['api_regions'] ) ? sanitize_text_field( $settings['api_regions'] ) : $defaults['api_regions'];
		$settings['source_url']    = isset( $settings['source_url'] ) ? esc_url_raw( $settings['source_url'] ) : '';
		$settings['cache_minutes'] = isset( $settings['cache_minutes'] ) ? max( 1, absint( $settings['cache_minutes'] ) ) : 120;

		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Returns enabled bookmakers.
	 *
	 * @return array<string,array<string,string|bool>>
	 */
	public function get_enabled_bookmakers() {
		$settings = $this->get_settings();

		return array_filter(
			$settings['bookmakers'],
			static function ( $bookmaker ) {
				return ! empty( $bookmaker['enabled'] );
			}
		);
	}

	/**
	 * Returns configured markets.
	 *
	 * @return array<string,string>
	 */
	public function get_enabled_markets() {
		$settings = $this->get_settings();
		$defaults = $this->get_default_markets();
		$markets  = array();

		foreach ( $settings['markets'] as $market ) {
			if ( isset( $defaults[ $market ] ) ) {
				$markets[ $market ] = $defaults[ $market ];
			}
		}

		return $markets;
	}

	/**
	 * Returns a market label.
	 *
	 * @param string $market Market key.
	 * @return string
	 */
	public function get_market_label( $market ) {
		$markets = $this->get_default_markets();

		return isset( $markets[ $market ] ) ? $markets[ $market ] : $market;
	}
}
