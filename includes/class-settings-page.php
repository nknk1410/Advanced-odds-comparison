<?php
/**
 * Admin settings page.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the WordPress admin settings UI.
 */
class Settings_Page {
	/**
	 * Bookmaker repository.
	 *
	 * @var Bookmaker_Repository
	 */
	private $bookmakers;

	/**
	 * Constructor.
	 *
	 * @param Bookmaker_Repository $bookmakers Bookmaker repository.
	 */
	public function __construct( Bookmaker_Repository $bookmakers ) {
		$this->bookmakers = $bookmakers;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Adds the settings page.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_options_page(
			__( 'Advanced Odds Comparison', 'advanced-odds-comparison' ),
			__( 'Odds Comparison', 'advanced-odds-comparison' ),
			'manage_options',
			'advanced-odds-comparison',
			array( $this, 'render' )
		);
	}

	/**
	 * Registers settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'aoc_settings_group',
			Bookmaker_Repository::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->bookmakers->get_settings(),
			)
		);
	}

	/**
	 * Enqueues admin CSS.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_advanced-odds-comparison' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'aoc-admin', AOC_PLUGIN_URL . 'assets/admin.css', array(), AOC_VERSION );
	}

	/**
	 * Sanitizes settings submitted by administrators.
	 *
	 * @param array<string,mixed> $input Raw settings.
	 * @return array<string,mixed>
	 */
	public function sanitize_settings( $input ) {
		$defaults = $this->bookmakers->get_default_bookmakers();
		$output   = array(
			'bookmakers'    => array(),
			'markets'       => array(),
			'api_key'       => isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '',
			'api_sport'     => isset( $input['api_sport'] ) ? sanitize_key( $input['api_sport'] ) : 'soccer_epl',
			'api_regions'   => isset( $input['api_regions'] ) ? $this->sanitize_comma_list( $input['api_regions'] ) : 'uk',
			'source_url'    => isset( $input['source_url'] ) ? esc_url_raw( $input['source_url'] ) : '',
			'cache_minutes' => isset( $input['cache_minutes'] ) ? max( 1, absint( $input['cache_minutes'] ) ) : 120,
		);

		foreach ( $defaults as $key => $bookmaker ) {
			$output['bookmakers'][ $key ] = array(
				'name'    => $bookmaker['name'],
				'enabled' => ! empty( $input['bookmakers'][ $key ]['enabled'] ),
				'link'    => isset( $input['bookmakers'][ $key ]['link'] ) ? esc_url_raw( $input['bookmakers'][ $key ]['link'] ) : $bookmaker['link'],
			);
		}

		$allowed_markets = array_keys( $this->bookmakers->get_default_markets() );
		$markets         = isset( $input['markets'] ) && is_array( $input['markets'] ) ? $input['markets'] : array();

		foreach ( $markets as $market ) {
			$market = sanitize_key( $market );

			if ( in_array( $market, $allowed_markets, true ) ) {
				$output['markets'][] = $market;
			}
		}

		return $output;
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
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render() {
		$settings   = $this->bookmakers->get_settings();
		$markets    = $this->bookmakers->get_default_markets();
		$bookmakers = $settings['bookmakers'];
		?>
		<div class="wrap aoc-admin-wrap">
			<h1><?php esc_html_e( 'Advanced Odds Comparison', 'advanced-odds-comparison' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'aoc_settings_group' ); ?>

				<h2><?php esc_html_e( 'Data Source', 'advanced-odds-comparison' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aoc-api-key"><?php esc_html_e( 'The Odds API Key', 'advanced-odds-comparison' ); ?></label></th>
						<td>
							<input class="regular-text" id="aoc-api-key" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[api_key]" type="password" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off">
							<p class="description"><?php esc_html_e( 'When set, live odds are loaded from the-odds-api.com before trying the fallback source URL.', 'advanced-odds-comparison' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aoc-api-sport"><?php esc_html_e( 'API Sport Key', 'advanced-odds-comparison' ); ?></label></th>
						<td>
							<input class="regular-text" id="aoc-api-sport" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[api_sport]" type="text" value="<?php echo esc_attr( $settings['api_sport'] ); ?>" placeholder="soccer_epl">
							<p class="description"><?php esc_html_e( 'Use soccer_epl for English Premier League. Other sport keys come from The Odds API sports endpoint.', 'advanced-odds-comparison' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aoc-api-regions"><?php esc_html_e( 'API Regions', 'advanced-odds-comparison' ); ?></label></th>
						<td>
							<input class="regular-text" id="aoc-api-regions" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[api_regions]" type="text" value="<?php echo esc_attr( $settings['api_regions'] ); ?>" placeholder="uk">
							<p class="description"><?php esc_html_e( 'Comma-separated regions such as uk, eu, us, au. Each region affects API quota usage.', 'advanced-odds-comparison' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aoc-source-url"><?php esc_html_e( 'Source URL', 'advanced-odds-comparison' ); ?></label></th>
						<td>
							<input class="regular-text" id="aoc-source-url" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[source_url]" type="url" value="<?php echo esc_attr( $settings['source_url'] ); ?>" placeholder="https://www.oddschecker.com/...">
							<p class="description"><?php esc_html_e( 'Optional fallback/source reference. Scraping can be blocked, so API data is preferred.', 'advanced-odds-comparison' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aoc-cache-minutes"><?php esc_html_e( 'Cache Duration', 'advanced-odds-comparison' ); ?></label></th>
						<td>
							<input id="aoc-cache-minutes" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[cache_minutes]" type="number" min="1" value="<?php echo esc_attr( $settings['cache_minutes'] ); ?>"> <?php esc_html_e( 'minutes', 'advanced-odds-comparison' ); ?>
							<p class="description"><?php esc_html_e( 'Set this to 120 minutes to refresh API odds every two hours.', 'advanced-odds-comparison' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Bookmakers', 'advanced-odds-comparison' ); ?></h2>
				<table class="widefat striped aoc-bookmakers">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Display', 'advanced-odds-comparison' ); ?></th>
							<th><?php esc_html_e( 'Bookmaker', 'advanced-odds-comparison' ); ?></th>
							<th><?php esc_html_e( 'Affiliate / Bookmaker Link', 'advanced-odds-comparison' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bookmakers as $key => $bookmaker ) : ?>
							<tr>
								<td><input type="checkbox" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME . '[bookmakers][' . $key . '][enabled]' ); ?>" value="1" <?php checked( ! empty( $bookmaker['enabled'] ) ); ?>></td>
								<td><?php echo esc_html( $bookmaker['name'] ); ?></td>
								<td><input class="large-text" type="url" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME . '[bookmakers][' . $key . '][link]' ); ?>" value="<?php echo esc_attr( $bookmaker['link'] ); ?>"></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Markets', 'advanced-odds-comparison' ); ?></h2>
				<div class="aoc-market-grid">
					<?php foreach ( $markets as $key => $label ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Bookmaker_Repository::OPTION_NAME ); ?>[markets][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $settings['markets'], true ) ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
