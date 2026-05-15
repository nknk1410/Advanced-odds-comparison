<?php
/**
 * Main plugin bootstrap.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates plugin services and WordPress hooks.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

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
	 * Returns the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Creates service objects.
	 */
	private function __construct() {
		$this->bookmakers    = new Bookmaker_Repository();
		$this->odds_provider = new Odds_Provider( $this->bookmakers );
	}

	/**
	 * Registers all plugin hooks.
	 *
	 * @return void
	 */
	public function init() {
		( new Settings_Page( $this->bookmakers ) )->register();
		( new Rest_Controller( $this->bookmakers, $this->odds_provider ) )->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_shortcode( 'advanced_odds_comparison', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Registers the dynamic Gutenberg block.
	 *
	 * @return void
	 */
	public function register_block() {
		wp_register_script(
			'aoc-block',
			AOC_PLUGIN_URL . 'assets/block.js',
			array( 'wp-blocks', 
			'wp-element', 
			'wp-components', 
			'wp-block-editor', 
			'wp-server-side-render' ),
			AOC_VERSION,
			true
		);

		wp_register_style(
			'aoc-frontend',
			AOC_PLUGIN_URL . 'assets/frontend.css',
			array(),
			AOC_VERSION
		);

		wp_localize_script(
			'aoc-block',
			'aocBlockData',
			array(
				'bookmakers' => $this->bookmakers->get_enabled_bookmakers(),
				'markets'    => $this->bookmakers->get_enabled_markets(),
			)
		);

		register_block_type(
			'advanced-odds-comparison/odds-table',
			array(
				'api_version'     => 2,
				'editor_script'   => 'aoc-block',
				'style'           => 'aoc-frontend',
				'render_callback' => array( $this, 'render_block' ),
				'attributes'      => array(
					'bookmakers'  => array(
						'type'    => 'array',
						'default' => array(),
					),
					'market'      => array(
						'type'    => 'string',
						'default' => 'match-winner',
					),
					'event'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'oddsFormat'  => array(
						'type'    => 'string',
						'default' => 'decimal',
					),
					'sourceUrl'   => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Renders the shortcode.
	 *
	 * @param array<string,string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'bookmakers' => '',
				'market'     => 'match-winner',
				'event'      => '',
				'format'     => 'decimal',
				'source_url' => '',
			),
			$atts,
			'advanced_odds_comparison'
		);

		return $this->render_block(
			array(
				'bookmakers' => array_filter( array_map( 'sanitize_key', explode( ',', $atts['bookmakers'] ) ) ),
				'market'     => sanitize_key( $atts['market'] ),
				'event'      => sanitize_text_field( $atts['event'] ),
				'oddsFormat' => sanitize_key( $atts['format'] ),
				'sourceUrl'  => esc_url_raw( $atts['source_url'] ),
			)
		);
	}

	/**
	 * Renders the odds comparison table.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$selected_bookmakers = ! empty( $attributes['bookmakers'] ) ? array_map( 'sanitize_key', (array) $attributes['bookmakers'] ) : array_keys( $this->bookmakers->get_enabled_bookmakers() );
		$market              = ! empty( $attributes['market'] ) ? sanitize_key( $attributes['market'] ) : 'match-winner';
		$event               = ! empty( $attributes['event'] ) ? sanitize_text_field( $attributes['event'] ) : '';
		$format              = ! empty( $attributes['oddsFormat'] ) ? sanitize_key( $attributes['oddsFormat'] ) : 'decimal';
		$source_url          = ! empty( $attributes['sourceUrl'] ) ? esc_url_raw( $attributes['sourceUrl'] ) : '';
		$odds                = $this->odds_provider->get_odds( $selected_bookmakers, $market, $event, $source_url );
		$bookmaker_rows      = $this->group_odds_by_bookmaker( $odds );

		wp_enqueue_style( 'aoc-frontend' );

		ob_start();
		?>
		<div class="aoc-table-wrap" style="width:100%; max-width:100% !important;">
			<div class="aoc-table-heading">
				<strong><?php echo esc_html( $event ? $event : __( 'Odds Comparison', 'advanced-odds-comparison' ) ); ?></strong>
				<span><?php echo esc_html( $this->bookmakers->get_market_label( $market ) ); ?></span>
			</div>
			<table class="aoc-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Bookmaker', 'advanced-odds-comparison' ); ?></th>
						<th><?php esc_html_e( 'Selection', 'advanced-odds-comparison' ); ?></th>
						<th><?php esc_html_e( 'Odds', 'advanced-odds-comparison' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'advanced-odds-comparison' ); ?></th>
						<th><?php esc_html_e( 'Bet Link', 'advanced-odds-comparison' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $bookmaker_rows ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No odds are available yet.', 'advanced-odds-comparison' ); ?></td></tr>
					<?php endif; ?>

					<?php foreach ( $bookmaker_rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['bookmaker_name'] ); ?></td>
							<td><?php echo wp_kses_post( implode( '<br>', array_map( 'esc_html', $row['selections'] ) ) ); ?></td>
							<td class="aoc-odds-cell"><?php echo wp_kses_post( implode( '<br>', array_map( 'esc_html', $this->format_odds_list( $row['odds'], $format ) ) ) ); ?></td>
							<td><?php echo esc_html( $row['updated_at'] ); ?></td>
							<td>
								<?php if ( ! empty( $row['link'] ) ) : ?>
									<a class="aoc-bet-link" href="<?php echo esc_url( $row['link'] ); ?>" rel="nofollow sponsored" target="_blank">
										<?php esc_html_e( 'Open', 'advanced-odds-comparison' ); ?>
									</a>
								<?php else : ?>
									<span aria-hidden="true">-</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * Groups odds rows by bookmaker so each bookmaker appears on one table row.
	 *
	 * @param array<int,array<string,mixed>> $odds Raw odds rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function group_odds_by_bookmaker( array $odds ) {
		$grouped = array();

		foreach ( $odds as $row ) {
			$bookmaker_key = isset( $row['bookmaker_key'] ) ? sanitize_key( $row['bookmaker_key'] ) : sanitize_key( $row['bookmaker_name'] );

			// Keep one visible table row per bookmaker while preserving each selection/price.
			if ( ! isset( $grouped[ $bookmaker_key ] ) ) {
				$grouped[ $bookmaker_key ] = array(
					'bookmaker_name' => $row['bookmaker_name'],
					'updated_at'     => $row['updated_at'],
					'link'           => $row['link'] ?? '',
					'selections'     => array(),
					'odds'           => array(),
				);
			}

			$grouped[ $bookmaker_key ]['selections'][] = $row['selection'];
			$grouped[ $bookmaker_key ]['odds'][]       = $row['decimal_odds'];

			if ( strtotime( $row['updated_at'] ) > strtotime( $grouped[ $bookmaker_key ]['updated_at'] ) ) {
				$grouped[ $bookmaker_key ]['updated_at'] = $row['updated_at'];
			}

			if ( empty( $grouped[ $bookmaker_key ]['link'] ) && ! empty( $row['link'] ) ) {
				$grouped[ $bookmaker_key ]['link'] = $row['link'];
			}
		}

		return array_values( $grouped );
	}

	/**
	 * Formats a list of odds values for output.
	 *
	 * @param array<int,float> $odds Raw decimal odds values.
	 * @param string $format Output format.
	 * @return array<int,string>
	 */
	private function format_odds_list( array $odds, $format ) {
		return array_map( static function( $decimal ) use ( $format ) {
			return Odds_Converter::convert( $decimal, $format );
		}, $odds );
	}
}
