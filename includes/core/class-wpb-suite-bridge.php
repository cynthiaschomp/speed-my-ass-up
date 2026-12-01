<?php
/**
 * Boss Suite Cross-Plugin Event Bus & Diagnostics Bridge.
 *
 * Lets any custom plugin emit structured events (leads, orders, bookings, support tickets)
 * to installed Boss Suite plugins (CRM Boss, Support Boss, Marketing Boss, etc.)
 * with zero hard dependencies if those plugins are not installed.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_Suite_Bridge' ) ) {

	class WPB_Standard_Suite_Bridge {

		/** @var array<string,array> */
		private static $registered = array();

		/** @var bool */
		private static $booted = false;

		public static function register( array $cfg ) {
			$slug = (string) ( $cfg['slug'] ?? '' );
			if ( '' === $slug ) {
				return;
			}
			self::$registered[ $slug ] = $cfg;

			if ( ! self::$booted ) {
				self::$booted = true;
				add_filter( 'wpb_suite_diagnostics', array( __CLASS__, 'append_diagnostics' ) );
			}
		}

		/**
		 * Emit a cross-plugin event that CRM Boss, Support Boss, or other Boss plugins can listen to.
		 *
		 * @param string $event   Event name (e.g. 'lead_captured', 'order_created', 'support_submitted').
		 * @param array  $payload Event data payload.
		 * @param string $source  Source plugin slug.
		 */
		public static function emit( $event, array $payload = array(), $source = '' ) {
			$event = sanitize_key( (string) $event );
			if ( '' === $event ) {
				return;
			}
			$envelope = array(
				'event'     => $event,
				'source'    => (string) $source,
				'site_url'  => home_url(),
				'timestamp' => gmdate( 'c' ),
				'data'      => $payload,
			);

			do_action( 'wpb_suite_event', $event, $envelope );
			do_action( 'wpb_suite_event_' . $event, $envelope );
		}

		/**
		 * Expose standardized plugin inventory for Support Boss / diagnostics tooling.
		 *
		 * @param array $diagnostics Existing diagnostics map.
		 * @return array
		 */
		public static function append_diagnostics( $diagnostics ) {
			if ( ! is_array( $diagnostics ) ) {
				$diagnostics = array();
			}
			foreach ( self::$registered as $slug => $cfg ) {
				$diagnostics['wpb_plugins'][ $slug ] = array(
					'name'    => (string) ( $cfg['name'] ?? $slug ),
					'version' => (string) ( $cfg['version'] ?? '1.0.0' ),
					'product' => (string) ( $cfg['product_slug'] ?? $slug ),
				);
			}
			return $diagnostics;
		}
	}
}
