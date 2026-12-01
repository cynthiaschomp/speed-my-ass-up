<?php
/**
 * Standardized Database Schema & Migration Runner.
 *
 * Runs cleanly on plugin activation and version upgrades via WordPress dbDelta().
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_DB' ) ) {

	class WPB_Standard_DB {

		/**
		 * Run plugin table creation / schema migrations if version changed.
		 *
		 * @param array    $cfg        Plugin configuration array.
		 * @param callable $schema_cb  Optional callback returning array of SQL CREATE TABLE statements.
		 */
		public static function maybe_migrate( array $cfg, $schema_cb = null ) {
			$slug       = sanitize_key( (string) ( $cfg['slug'] ?? 'wpb_plugin' ) );
			$target_ver = (string) ( $cfg['db_version'] ?? $cfg['version'] ?? '1.0.0' );
			$opt_key    = $slug . '_db_version';
			$current    = (string) get_option( $opt_key, '' );

			if ( $current === $target_ver ) {
				return;
			}

			if ( is_callable( $schema_cb ) ) {
				global $wpdb;
				$charset_collate = $wpdb->get_charset_collate();
				$statements      = (array) call_user_func( $schema_cb, $wpdb, $charset_collate );

				if ( ! empty( $statements ) ) {
					require_once ABSPATH . 'wp-admin/includes/upgrade.php';
					foreach ( $statements as $sql ) {
						dbDelta( $sql );
					}
				}
			}

			update_option( $opt_key, $target_ver, false );
		}
	}
}
