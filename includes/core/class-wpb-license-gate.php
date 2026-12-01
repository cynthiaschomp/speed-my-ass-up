<?php
/**
 * Web Presence Boss Standardized License State, Auto-Claim & API Engine.
 *
 * Modular core (<200 LOC):
 * - Automatic domain claiming (/claim-domain) when customer already paid
 * - Fast 5-minute re-check TTL whenever an alert/renewal state is active
 * - Per-request memoization & 15-minute negative caching (prevents HTTP DoS)
 * - Grace periods, annual support dates, and failed/expiring/expired card status
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_License_Gate' ) ) {

	class WPB_Standard_License_Gate {

		const CHECK_TTL     = 21600; // 6 hours when healthy.
		const ALERT_TTL     = 300;   // 5 minutes when in grace/card-alert/renewal window (clears fast after paying).
		const NEGATIVE_TTL  = 900;   // 15 minutes for invalid/unclaimed checks.
		const NETWORK_GRACE = 86400; // 24 hours offline grace for previously verified keys.

		/** @var array<string,array> */
		private static $configs = array();

		/** @var array<string,bool> */
		private static $memo = array();

		public static function register( array $config ) {
			$slug = (string) ( $config['slug'] ?? '' );
			if ( '' === $slug ) {
				return;
			}
			self::$configs[ $slug ] = $config;

			if ( class_exists( 'WPB_Standard_License_Notices' ) ) {
				WPB_Standard_License_Notices::boot( $slug, $config );
			}
			if ( class_exists( 'WPB_Standard_License_Settings' ) ) {
				WPB_Standard_License_Settings::boot( $slug, $config );
			}
		}

		public static function get_config( $slug ) {
			return self::$configs[ $slug ] ?? array();
		}

		public static function current_domain() {
			$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		}

		public static function is_demo_expired( $slug ) {
			$cfg = self::get_config( $slug );
			return ! empty( $cfg['demo_expires_at'] ) && time() >= strtotime( (string) $cfg['demo_expires_at'] );
		}

		public static function is_unlocked( $slug, $force_remote = false ) {
			if ( self::has_valid_license( $slug, $force_remote ) ) {
				return true;
			}
			return ! self::is_demo_expired( $slug );
		}

		/**
		 * Auto-discover if this domain already has a paid license on webpresenceboss.com
		 * (eliminates "I already paid, why does the banner still say pay?" tickets).
		 */
		public static function maybe_auto_claim_domain( $slug, $force = false ) {
			if ( ! $force && ! is_admin() ) {
				return false;
			}
			$cfg        = self::get_config( $slug );
			$opt        = (string) ( $cfg['option_key'] ?? '' );
			$claim_tkey = 'wpb_claim_' . md5( $slug . '|' . self::current_domain() );

			if ( ! $force && false !== get_site_transient( $claim_tkey ) ) {
				return false;
			}
			set_site_transient( $claim_tkey, '1', self::NEGATIVE_TTL );

			$resp = self::api_post(
				(string) $cfg['api_base'],
				'/claim-domain',
				array(
					'site_url' => home_url(),
					'product'  => (string) ( $cfg['product_slug'] ?? $slug ),
					'version'  => (string) ( $cfg['version'] ?? '1.0.0' ),
				)
			);

			if ( is_wp_error( $resp ) || empty( $resp['claimed'] ) || empty( $resp['license_key'] ) ) {
				return false;
			}

			$state = array( 'key' => sanitize_text_field( (string) $resp['license_key'] ) );
			$state = self::sync_state_from_response( $state, $resp, self::current_domain() );
			update_option( $opt, $state, false );
			delete_site_transient( $claim_tkey );
			unset( self::$memo[ $slug ] );
			return 'active' === $state['status'] || ! empty( $state['in_grace'] );
		}

		public static function has_valid_license( $slug, $force_remote = false ) {
			if ( ! $force_remote && array_key_exists( $slug, self::$memo ) ) {
				return self::$memo[ $slug ];
			}

			$cfg   = self::get_config( $slug );
			$opt   = (string) ( $cfg['option_key'] ?? '' );
			$state = $opt ? get_option( $opt, array() ) : array();

			if ( ! is_array( $state ) || empty( $state['key'] ) ) {
				$claimed = self::maybe_auto_claim_domain( $slug, $force_remote );
				return self::$memo[ $slug ] = $claimed;
			}

			$domain     = self::current_domain();
			$checked_at = (int) ( $state['checked_at'] ?? 0 );
			$status     = (string) ( $state['status'] ?? '' );
			$in_grace   = 'past_due' === $status && ! empty( $state['grace_until'] ) && strtotime( (string) $state['grace_until'] ) > time();
			$is_active  = 'active' === $status || $in_grace;
			$same_host  = ! empty( $state['domain'] ) && $state['domain'] === $domain;

			// Shorten cache to 5 min whenever any payment/card/renewal alert is active so paying clears banners fast.
			$has_alert = $in_grace || ! empty( $state['payment_failed'] )
				|| in_array( (string) ( $state['card_status'] ?? '' ), array( 'failed', 'expired', 'expiring_soon' ), true )
				|| self::is_within_renewal_window( $slug );
			$ttl       = ! $is_active ? self::NEGATIVE_TTL : ( $has_alert ? self::ALERT_TTL : self::CHECK_TTL );

			if ( ! $force_remote && $same_host && $checked_at > 0 && ( time() - $checked_at ) < $ttl ) {
				return self::$memo[ $slug ] = $is_active;
			}

			$resp = self::api_post(
				(string) $cfg['api_base'],
				'/check',
				array(
					'license_key' => $state['key'],
					'site_url'    => home_url(),
					'version'     => (string) ( $cfg['version'] ?? '1.0.0' ),
					'product'     => (string) ( $cfg['product_slug'] ?? $slug ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return self::$memo[ $slug ] = ( $is_active && $same_host && ( time() - $checked_at ) < self::NETWORK_GRACE );
			}

			$state = self::sync_state_from_response( $state, $resp, $domain );
			update_option( $opt, $state, false );
			return self::$memo[ $slug ] = ( 'active' === $state['status'] || ! empty( $state['in_grace'] ) );
		}

		public static function sync_state_from_response( array $state, array $resp, $domain ) {
			if ( ! empty( $resp['new_license_key'] ) ) {
				$state['key'] = sanitize_text_field( (string) $resp['new_license_key'] );
			}
			$resp_status          = sanitize_text_field( (string) ( $resp['status'] ?? '' ) );
			$resp_grace_until     = array_key_exists( 'grace_until', $resp ) ? sanitize_text_field( (string) $resp['grace_until'] ) : (string) ( $state['grace_until'] ?? '' );
			$resp_in_grace        = ! empty( $resp['in_grace'] ) || ( 'past_due' === $resp_status && $resp_grace_until && strtotime( $resp_grace_until ) > time() );
			$valid                = ! empty( $resp['valid'] ) || ! empty( $resp['success'] ) || ! empty( $resp['claimed'] ) || $resp_in_grace;
			$state['status']      = '' !== $resp_status ? $resp_status : ( $valid ? 'active' : 'invalid' );
			$state['in_grace']    = $resp_in_grace;
			$state['grace_until'] = $resp_grace_until;
			$state['checked_at']  = time();
			$state['domain']      = $domain;
			$state['last_error']  = $valid ? '' : sanitize_text_field( (string) ( $resp['error'] ?? $resp['message'] ?? 'Your license could not be verified.' ) );

			foreach ( array( 'expires_at', 'support_valid_through', 'card_brand', 'card_last4', 'card_status' ) as $f ) {
				if ( array_key_exists( $f, $resp ) ) {
					$state[ $f ] = null === $resp[ $f ] ? '' : sanitize_text_field( (string) $resp[ $f ] );
				}
			}
			foreach ( array( 'card_exp_month', 'card_exp_year' ) as $int_f ) {
				if ( array_key_exists( $int_f, $resp ) ) {
					$state[ $int_f ] = (int) $resp[ $int_f ];
				}
			}
			if ( array_key_exists( 'card_on_file', $resp ) ) {
				$state['card_on_file'] = ! empty( $resp['card_on_file'] );
			}
			if ( array_key_exists( 'payment_failed', $resp ) ) {
				$state['payment_failed'] = ! empty( $resp['payment_failed'] );
			}
			return $state;
		}

		public static function is_in_grace( $slug ) {
			$cfg   = self::get_config( $slug );
			$state = ! empty( $cfg['option_key'] ) ? get_option( $cfg['option_key'], array() ) : array();
			return is_array( $state ) && ! empty( $state['in_grace'] ) && ! empty( $state['grace_until'] ) && strtotime( (string) $state['grace_until'] ) > time();
		}

		public static function get_support_valid_through_ts( $slug ) {
			$cfg   = self::get_config( $slug );
			$state = ! empty( $cfg['option_key'] ) ? get_option( $cfg['option_key'], array() ) : array();
			if ( is_array( $state ) && ! empty( $state['support_valid_through'] ) ) {
				$ts = strtotime( (string) $state['support_valid_through'] );
				if ( $ts ) {
					return $ts;
				}
			}
			$fallback = ! empty( $cfg['default_upkeep_until'] ) ? (string) $cfg['default_upkeep_until'] : '2027-12-31 23:59:59 UTC';
			return (int) strtotime( $fallback );
		}

		public static function get_support_valid_through_label( $slug, $format = 'F j, Y' ) {
			return gmdate( $format, self::get_support_valid_through_ts( $slug ) );
		}

		public static function is_within_renewal_window( $slug ) {
			$cfg    = self::get_config( $slug );
			$months = max( 1, (int) ( $cfg['renewal_lead_months'] ?? 3 ) );
			return time() >= strtotime( "-{$months} months", self::get_support_valid_through_ts( $slug ) );
		}

		public static function get_card_status( $slug ) {
			$cfg      = self::get_config( $slug );
			$state    = ! empty( $cfg['option_key'] ) ? get_option( $cfg['option_key'], array() ) : array();
			$state    = is_array( $state ) ? $state : array();
			$has_card = ! empty( $state['card_on_file'] );
			$failed   = ! empty( $state['payment_failed'] ) || 'failed' === (string) ( $state['card_status'] ?? '' );

			if ( ! $has_card ) {
				return $failed
					? array( 'has_card' => false, 'alert' => 'failed', 'exp' => '', 'label' => 'Last payment failed — please add a payment method' )
					: array( 'has_card' => false, 'alert' => 'none', 'exp' => '', 'label' => 'No payment method saved (manual renewal)' );
			}

			$brand = ! empty( $state['card_brand'] ) ? (string) $state['card_brand'] : 'Card';
			$last4 = ! empty( $state['card_last4'] ) ? ' •••• ' . (string) $state['card_last4'] : '';
			$m     = (int) ( $state['card_exp_month'] ?? 0 );
			$y     = (int) ( $state['card_exp_year'] ?? 0 );
			$exp   = ( $m > 0 && $y > 0 ) ? sprintf( '%02d/%d', $m, $y ) : '';
			$alert = $failed ? 'failed' : sanitize_key( (string) ( $state['card_status'] ?? 'ok' ) );

			if ( 'failed' !== $alert && $m > 0 && $y > 0 ) {
				$exp_ts = strtotime( sprintf( '%04d-%02d-01 +1 month -1 second', $y, $m ) );
				if ( $exp_ts && $exp_ts < time() ) {
					$alert = 'expired';
				} elseif ( $exp_ts && $exp_ts <= strtotime( '+60 days' ) ) {
					$alert = 'expiring_soon';
				}
			}

			$base   = trim( $brand . $last4 );
			$labels = array(
				'failed'        => $base . ' — Payment Failed (update required)',
				'expired'       => $base . ' — Expired' . ( $exp ? " ({$exp})" : '' ),
				'expiring_soon' => $base . ' — Expiring Soon' . ( $exp ? " ({$exp})" : '' ),
			);
			return array( 'has_card' => true, 'alert' => $alert, 'exp' => $exp, 'label' => $labels[ $alert ] ?? ( $base . ' on file' . ( $exp ? " (exp {$exp})" : '' ) ) );
		}

		public static function clear_memo( $slug ) {
			unset( self::$memo[ $slug ] );
		}

		public static function api_post( $api_base, $endpoint, array $body ) {
			$resp = wp_remote_post(
				rtrim( $api_base, '/' ) . $endpoint,
				array(
					'timeout' => 10,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$decoded = json_decode( wp_remote_retrieve_body( $resp ), true );
			return is_array( $decoded ) ? $decoded : new WP_Error( 'invalid_response', 'Could not reach the licensing service.' );
		}
	}
}
