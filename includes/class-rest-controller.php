<?php
/**
 * REST endpoints for editor previews and integrations.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers odds-related REST routes.
 */
class Rest_Controller {
	/**
	 * Bookmaker repository.
	 *
	 * @var Bookmaker_Repository
	 */
	private $bookmakers;

	/**
	 * Odds provider.
	 *
	 * @var Odds_Provider
	 */
	private $odds_provider;

	/**
	 * Constructor.
	 *
	 * @param Bookmaker_Repository $bookmakers Bookmaker repository.
	 * @param Odds_Provider        $odds_provider Odds provider.
	 */
	public function __construct( Bookmaker_Repository $bookmakers, Odds_Provider $odds_provider ) {
		$this->bookmakers    = $bookmakers;
		$this->odds_provider = $odds_provider;
	}

	/**
	 * Registers REST hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'aoc/v1',
			'/odds',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_odds' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'bookmakers' => array(
						'type' => 'string',
					),
					'market'     => array(
						'type'    => 'string',
						'default' => 'match-winner',
					),
					'event'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'source_url' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Handles odds requests.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return array<string,mixed>
	 */
	public function get_odds( WP_REST_Request $request ) {
		$bookmakers = array_filter( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'bookmakers' ) ) ) );
		$market     = sanitize_key( $request->get_param( 'market' ) );
		$event      = sanitize_text_field( $request->get_param( 'event' ) );
		$source_url = esc_url_raw( $request->get_param( 'source_url' ) );

		return array(
			'bookmakers' => $this->bookmakers->get_enabled_bookmakers(),
			'markets'    => $this->bookmakers->get_enabled_markets(),
			'odds'       => $this->odds_provider->get_odds( $bookmakers, $market, $event, $source_url ),
		);
	}
}
