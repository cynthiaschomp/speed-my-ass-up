<?php
/**
 * Web Presence Boss White-Label & Brand Filter Layer.
 *
 * Defaults to clean, classic WordPress admin styling (no hardcoded brand pink).
 * Owned brands (Web Presence Boss, Eden, Schomp) or agencies using White Label Boss
 * can override any value cleanly via WordPress filters or plugin-config.php.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_Branding' ) ) {

	class WPB_Standard_Branding {

		public static function brand_name( array $cfg = array() ) {
			$default = ! empty( $cfg['brand_name'] ) ? (string) $cfg['brand_name'] : 'Web Presence Boss';
			return sanitize_text_field( (string) apply_filters( 'wpb_brand_name', $default, $cfg ) );
		}

		public static function brand_url( array $cfg = array() ) {
			$default = ! empty( $cfg['brand_url'] ) ? (string) $cfg['brand_url'] : 'https://webpresenceboss.com';
			$url     = esc_url_raw( (string) apply_filters( 'wpb_brand_url', $default, $cfg ) );
			return '' !== $url ? $url : 'https://webpresenceboss.com';
		}

		public static function support_email( array $cfg = array() ) {
			$default = ! empty( $cfg['support_email'] ) ? (string) $cfg['support_email'] : 'support@webpresenceboss.com';
			$email   = sanitize_email( (string) apply_filters( 'wpb_support_email', $default, $cfg ) );
			return is_email( $email ) ? $email : 'support@webpresenceboss.com';
		}

		public static function accent_color( array $cfg = array() ) {
			// Classic WordPress admin blue by default; sanitized to strict hex to prevent CSS injection.
			$default = ! empty( $cfg['accent_color'] ) ? (string) $cfg['accent_color'] : '#2271b1';
			$raw     = (string) apply_filters( 'wpb_accent_color', $default, $cfg );
			$clean   = function_exists( 'sanitize_hex_color' ) ? sanitize_hex_color( $raw ) : ( preg_match( '/^#[0-9a-fA-F]{3,6}$/', $raw ) ? $raw : '' );
			return $clean ? $clean : '#2271b1';
		}

		public static function show_promotions( array $cfg = array() ) {
			$default = array_key_exists( 'show_promotions', $cfg ) ? (bool) $cfg['show_promotions'] : true;
			return (bool) apply_filters( 'wpb_show_promotions', $default, $cfg );
		}
	}
}
