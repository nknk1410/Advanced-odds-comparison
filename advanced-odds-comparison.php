<?php
/**
 * Plugin Name: Advanced Odds Comparison
 * Description: Fetches, caches, converts, and displays bookmaker odds through an admin settings page and Gutenberg block.
 * Version: 1.0.0
 * Author: Nitin Kumar
 * Text Domain: advanced-odds-comparison
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AOC_VERSION', '1.0.0' );
define( 'AOC_PLUGIN_FILE', __FILE__ );
define( 'AOC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AOC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once AOC_PLUGIN_DIR . 'includes/class-odds-converter.php';
require_once AOC_PLUGIN_DIR . 'includes/class-bookmaker-repository.php';
require_once AOC_PLUGIN_DIR . 'includes/class-odds-scraper.php';
require_once AOC_PLUGIN_DIR . 'includes/class-odds-provider.php';
require_once AOC_PLUGIN_DIR . 'includes/class-settings-page.php';
require_once AOC_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once AOC_PLUGIN_DIR . 'includes/class-plugin.php';

Advanced_Odds_Comparison\Plugin::instance()->init();
