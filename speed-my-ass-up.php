<?php
/**
 * Plugin Name: Speed My A$$ Up
 * Plugin URI: https://securemyass.com/speed-my-ass-up
 * Description: Zero-bloat, security-aware web performance & Core Web Vitals hyper-optimizer for WordPress. Sub-0.5ms pre-boot page caching, local pure-PHP CSS/HTML minifier, W3C Speculation Rules pre-rendering, LCP Turbo priority elevation, CLS zero-shift armor, and native Security Sentinel Suite synergy.
 * Version: 1.0.2
 * Update URI: https://webpresenceboss.com/wp-json/wpb-license/v1/
 * Author: Cynthia Schomp
 * Author URI: https://cynthiaschomp.com
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: speed-my-ass-up
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package Speed_My_Ass_Up
 * @author Cynthia Schomp
 *
 * Built from wpb-plugin-base v1.0.0 (cynthiaschomp/wpb-plugin-base).
 * Feature code lives in includes/features/ and loads only when the WPB
 * license gate unlocks it (or while a demo is active). With no demo cutoff
 * set in plugin-config.php, existing installs keep running unlocked.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function () {
	$plugin_file = __FILE__;
	$plugin_dir  = plugin_dir_path( $plugin_file );

	$config                = require $plugin_dir . 'plugin-config.php';
	$config['plugin_file'] = plugin_basename( $plugin_file );
	$config['plugin_dir']  = $plugin_dir;

	// SMAU constants — the version comes from the config (single source of truth).
	if ( ! defined( 'SMAU_VERSION' ) )    define( 'SMAU_VERSION', (string) $config['version'] );
	if ( ! defined( 'SMAU_FILE' ) )       define( 'SMAU_FILE', __FILE__ );
	if ( ! defined( 'SMAU_PATH' ) )       define( 'SMAU_PATH', $plugin_dir );
	if ( ! defined( 'SMAU_URL' ) )        define( 'SMAU_URL', plugin_dir_url( __FILE__ ) );
	if ( ! defined( 'SMAU_PLUGIN_URL' ) ) define( 'SMAU_PLUGIN_URL', SMAU_URL );
	if ( ! defined( 'SMAU_SLUG' ) )       define( 'SMAU_SLUG', (string) $config['slug'] );

	$core_files = array(
		'class-wpb-branding.php',
		'class-wpb-db.php',
		'class-wpb-suite-bridge.php',
		'class-wpb-license-notices.php',
		'class-wpb-license-settings.php',
		'class-wpb-license-gate.php',
		'class-wpb-self-updater.php',
		'class-wpb-promotions.php',
		'class-wpb-support-desk.php',
	);
	foreach ( $core_files as $core_file ) {
		require_once $plugin_dir . 'includes/core/' . $core_file;
	}

	register_activation_hook( $plugin_file, static function () use ( $config ) {
		WPB_Standard_DB::maybe_migrate( $config );
	} );
	add_action( 'plugins_loaded', static function () use ( $config ) {
		WPB_Standard_DB::maybe_migrate( $config );
	}, 5 );

	// SMAU activation / deactivation — behaviour unchanged from pre-migration.
	// The cache engine class is required here because the feature files (which
	// normally load it) only load when the license gate unlocks.
	register_activation_hook( $plugin_file, static function () use ( $config ) {
		require_once $config['plugin_dir'] . 'includes/class-smau-cache-engine.php';
		smau_activate();
	} );
	register_deactivation_hook( $plugin_file, static function () use ( $config ) {
		require_once $config['plugin_dir'] . 'includes/class-smau-cache-engine.php';
		smau_deactivate();
	} );

	WPB_Standard_Suite_Bridge::register( $config );
	WPB_Standard_License_Gate::register( $config );
	WPB_Standard_Self_Updater::register( $config );
	WPB_Standard_Support_Desk::register( $config );

	// Boot feature modules only when license is unlocked (or active demo).
	if ( WPB_Standard_License_Gate::is_unlocked( $config['slug'] ) ) {
		$feature_files = glob( $plugin_dir . 'includes/features/*.php' );
		if ( is_array( $feature_files ) ) {
			foreach ( $feature_files as $feature_file ) {
				require_once $feature_file;
			}
		}
	}
} )();

/**
 * Plugin Activation — verbatim from the pre-migration plugin.
 */
function smau_activate() {
    $default_settings = [
        "page_cache_enabled"        => true,
        "speculation_rules_enabled" => true,
        "hover_preload_enabled"     => true,
        "dns_prefetch_enabled"      => true,
        "lcp_turbo_enabled"         => true,
        "cls_armor_enabled"         => true,
        "lazy_load_enabled"         => true,
        "video_facades_enabled"     => true,
        "async_css_enabled"         => true,
        "delay_js_enabled"          => true,
        "minify_html_enabled"       => true,
        "cdn_cname_enabled"         => false,
        "cdn_cname_domain"          => "",
        "cloudflare_zone_id"        => "",
        "cloudflare_api_token"      => ""
    ];

    if (!get_option("smau_settings")) {
        update_option("smau_settings", $default_settings);
    }

    SMAU_Cache_Engine::instance()->install_advanced_cache();

    if (!wp_next_scheduled("smau_db_maintenance_cron")) {
        wp_schedule_event(time() + 3600, "weekly", "smau_db_maintenance_cron");
    }
}

/**
 * Plugin Deactivation — verbatim from the pre-migration plugin.
 */
function smau_deactivate() {
    SMAU_Cache_Engine::instance()->remove_advanced_cache();
    wp_clear_scheduled_hook("smau_db_maintenance_cron");
}
