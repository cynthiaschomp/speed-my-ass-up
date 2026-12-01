<?php
/**
 * Speed My A$$ Up - Clean Uninstaller
 *
 * Purges static disk caches, removes drop-ins, and deletes options upon uninstallation.
 * Multi-plugin safe (wpb-plugin-base): step 5 deletes ONLY this plugin's own
 * license options and namespaced transients, so sibling base-built plugins
 * are never affected.
 *
 * @package Speed_My_Ass_Up
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1. Remove advanced-cache.php drop-in
$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
if (file_exists($dropin)) {
    @unlink($dropin);
}

// 2. Recursively delete disk cache directory
$cache_dir = WP_CONTENT_DIR . '/cache/smau';
if (is_dir($cache_dir)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cache_dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($cache_dir);
}

// 3. Delete options and transients
delete_option('smau_settings');
delete_option('smau_dns_prefetch_domains');
// NOTE (migration 2026-11-30): the pre-migration uninstaller did NOT delete
// the encrypted AI CSS scanner key (smau_ai_api_key_enc) — uninstalling left
// a live API key in the database. It is deleted here now.
delete_option('smau_ai_api_key_enc');
delete_transient('smau_last_cache_purge');
delete_transient('smau_cache_generations');
delete_transient('smau_last_preload_count');
delete_transient('smau_last_db_clean');

// 4. Clear scheduled crons
wp_clear_scheduled_hook('smau_db_maintenance_cron');
wp_clear_scheduled_hook('smau_sitemap_preload_cron');

// 5. WPB base namespaced cleanup — this plugin's license state only.
$cfg = require __DIR__ . '/plugin-config.php';

if ( ! empty( $cfg['option_key'] ) ) {
	delete_option( (string) $cfg['option_key'] );
}
if ( ! empty( $cfg['dismiss_option_key'] ) ) {
	delete_option( (string) $cfg['dismiss_option_key'] );
}
if ( ! empty( $cfg['slug'] ) ) {
	$slug     = (string) $cfg['slug'];
	$api_base = rtrim( (string) ( $cfg['api_base'] ?? '' ), '/' );
	$host     = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$domain   = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	delete_option( sanitize_key( $slug ) . '_db_version' );
	delete_site_transient( 'wpb_upd_' . md5( $slug ) );
	delete_site_transient( 'wpb_promo_' . md5( $api_base . '|' . $slug ) );
	delete_site_transient( 'wpb_claim_' . md5( $slug . '|' . $domain ) );
}
