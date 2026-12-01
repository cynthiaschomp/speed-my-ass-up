<?php
/**
 * Web Presence Boss Standardized Self-Hosted Updater & Plugins-Page Row Meta.
 *
 * Modular (<190 LOC): per-plugin namespaced transients, negative caching,
 * license key sent via header (never in GET query string), white-label brand hooks,
 * and accurate active/expired/inactive status on the WordPress Plugins screen.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_Self_Updater' ) ) {

	class WPB_Standard_Self_Updater {

		/** @var array<string,array> */
		private static $plugins = array();

		/** @var bool */
		private static $booted = false;

		public static function register( array $config ) {
			if ( empty( $config['plugin_file'] ) || empty( $config['slug'] ) ) {
				return;
			}
			self::$plugins[ $config['plugin_file'] ] = $config;

			if ( ! self::$booted ) {
				self::$booted = true;
				add_filter( 'http_request_args', array( __CLASS__, 'exclude_from_wp_org_check' ), 10, 2 );
				add_filter( 'update_plugins_webpresenceboss.com', array( __CLASS__, 'filter_update_uri_check' ), 10, 4 );
				add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_updates_into_transient' ), 99 );
				add_filter( 'plugins_api', array( __CLASS__, 'filter_plugins_api' ), 99, 3 );
				add_filter( 'plugin_row_meta', array( __CLASS__, 'filter_plugin_row_meta' ), 99, 2 );
			}

			add_filter( 'plugin_action_links_' . $config['plugin_file'], static function ( $links ) use ( $config ) {
				if ( ! empty( $config['settings_page_slug'] ) ) {
					$url = admin_url( 'options-general.php?page=' . rawurlencode( (string) $config['settings_page_slug'] ) );
					array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'License & Support', 'wpb' ) ) );
				}
				return $links;
			} );
		}

		public static function transient_key( $slug ) {
			return 'wpb_upd_' . md5( (string) $slug );
		}

		public static function get_remote_release( array $cfg, $force = false ) {
			$slug        = (string) $cfg['slug'];
			$tkey        = self::transient_key( $slug );
			$force_check = ! empty( $_GET['force-check'] ) && function_exists( 'current_user_can' ) && current_user_can( 'update_plugins' );

			if ( ! $force && ! $force_check ) {
				$cached = get_site_transient( $tkey );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}

			$state = ! empty( $cfg['option_key'] ) ? get_option( $cfg['option_key'], array() ) : array();
			$key   = is_array( $state ) && ! empty( $state['key'] ) ? (string) $state['key'] : '';
			$url   = add_query_arg(
				array(
					'slug'     => $slug,
					'site_url' => home_url(),
				),
				rtrim( (string) $cfg['api_base'], '/' ) . '/update-check'
			);

			$headers = array();
			if ( '' !== $key ) {
				$headers['X-WPB-License-Key'] = $key;
			}

			$resp = wp_remote_get( $url, array( 'timeout' => 8, 'headers' => $headers ) );
			if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
				set_site_transient( $tkey, array(), 300 ); // Negative cache 5 min.
				return array();
			}

			$data = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( ! is_array( $data ) || empty( $data['new_version'] ) || empty( $data['package'] ) ) {
				set_site_transient( $tkey, array(), 300 );
				return array();
			}

			set_site_transient( $tkey, $data, 1800 );
			return $data;
		}

		public static function exclude_from_wp_org_check( $args, $url ) {
			if ( false === strpos( $url, 'api.wordpress.org/plugins/update-check' ) || empty( $args['body']['plugins'] ) ) {
				return $args;
			}
			$decoded = json_decode( $args['body']['plugins'], true );
			if ( is_array( $decoded ) ) {
				foreach ( array_keys( self::$plugins ) as $basename ) {
					unset( $decoded['plugins'][ $basename ] );
					if ( ! empty( $decoded['active'] ) && is_array( $decoded['active'] ) ) {
						$decoded['active'] = array_values( array_diff( $decoded['active'], array( $basename ) ) );
					}
				}
				$args['body']['plugins'] = wp_json_encode( $decoded );
			}
			return $args;
		}

		public static function filter_update_uri_check( $update, $plugin_data, $plugin_file, $locales ) {
			if ( empty( self::$plugins[ $plugin_file ] ) ) {
				return $update;
			}
			$cfg    = self::$plugins[ $plugin_file ];
			$remote = self::get_remote_release( $cfg );
			$local  = ! empty( $plugin_data['Version'] ) ? $plugin_data['Version'] : $cfg['version'];
			if ( empty( $remote['new_version'] ) || ! version_compare( $remote['new_version'], $local, '>' ) ) {
				return false;
			}
			return array(
				'id'           => rtrim( (string) $cfg['api_base'], '/' ) . '/' . $cfg['slug'],
				'slug'         => $cfg['slug'],
				'plugin'       => $plugin_file,
				'version'      => $remote['new_version'],
				'url'          => WPB_Standard_Branding::brand_url( $cfg ),
				'package'      => $remote['package'],
				'tested'       => get_bloginfo( 'version' ),
				'requires_php' => ! empty( $remote['requires_php'] ) ? $remote['requires_php'] : ( $cfg['requires_php'] ?? '7.4' ),
			);
		}

		public static function inject_updates_into_transient( $transient ) {
			if ( ! is_object( $transient ) ) {
				$transient = new stdClass();
			}
			foreach ( self::$plugins as $plugin_file => $cfg ) {
				$remote = self::get_remote_release( $cfg );
				if ( ! empty( $remote['new_version'] ) && version_compare( $remote['new_version'], $cfg['version'], '>' ) ) {
					$transient->response[ $plugin_file ] = (object) array(
						'id'           => rtrim( (string) $cfg['api_base'], '/' ) . '/' . $cfg['slug'],
						'slug'         => $cfg['slug'],
						'plugin'       => $plugin_file,
						'new_version'  => $remote['new_version'],
						'url'          => WPB_Standard_Branding::brand_url( $cfg ),
						'package'      => $remote['package'],
						'tested'       => get_bloginfo( 'version' ),
						'requires_php' => ! empty( $remote['requires_php'] ) ? $remote['requires_php'] : '7.4',
					);
					unset( $transient->no_update[ $plugin_file ] );
				}
			}
			return $transient;
		}

		public static function filter_plugins_api( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || empty( $args->slug ) ) {
				return $result;
			}
			foreach ( self::$plugins as $cfg ) {
				if ( $cfg['slug'] !== $args->slug ) {
					continue;
				}
				$remote     = self::get_remote_release( $cfg );
				$brand_name = WPB_Standard_Branding::brand_name( $cfg );
				$brand_url  = WPB_Standard_Branding::brand_url( $cfg );
				return (object) array(
					'name'          => $cfg['name'],
					'slug'          => $cfg['slug'],
					'version'       => ! empty( $remote['new_version'] ) ? $remote['new_version'] : $cfg['version'],
					'author'        => sprintf( '<a href="%s">%s</a>', esc_url( $brand_url ), esc_html( $brand_name ) ),
					'homepage'      => $brand_url,
					'requires'      => ! empty( $remote['requires'] ) ? $remote['requires'] : ( $cfg['requires_wp'] ?? '6.0' ),
					'tested'        => get_bloginfo( 'version' ),
					'requires_php'  => ! empty( $remote['requires_php'] ) ? $remote['requires_php'] : ( $cfg['requires_php'] ?? '7.4' ),
					'download_link' => ! empty( $remote['package'] ) ? $remote['package'] : '',
					'sections'      => array(
						'description' => (string) ( $cfg['description'] ?? '' ),
						'changelog'   => (string) ( $remote['changelog'] ?? '' ),
					),
				);
			}
			return $result;
		}

		public static function filter_plugin_row_meta( $links, $plugin_file ) {
			if ( empty( self::$plugins[ $plugin_file ] ) ) {
				return $links;
			}
			$cfg = self::$plugins[ $plugin_file ];
			foreach ( $links as $idx => $link ) {
				if ( false !== strpos( $link, 'wordpress.org/plugins/' ) ) {
					unset( $links[ $idx ] );
				}
			}

			$slug     = (string) $cfg['slug'];
			$is_valid = class_exists( 'WPB_Standard_License_Gate' ) && WPB_Standard_License_Gate::has_valid_license( $slug );
			$accent   = WPB_Standard_Branding::accent_color( $cfg );

			if ( $is_valid ) {
				$valid_ts = WPB_Standard_License_Gate::get_support_valid_through_ts( $slug );
				$label    = WPB_Standard_License_Gate::get_support_valid_through_label( $slug, 'M j, Y' );
				$expired  = time() > $valid_ts;
				$links[]  = sprintf(
					'<span style="color:%s;font-weight:600;">%s</span>',
					$expired ? '#d63638' : '#00a32a',
					esc_html( ( $expired ? 'Annual Support expired ' : 'Annual Support valid through ' ) . $label )
				);
			} else {
				$links[] = '<span style="color:#d63638;font-weight:600;">License inactive</span>';
			}

			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener" style="font-weight:600;color:%s;">%s</a>',
				esc_url( (string) $cfg['offer_page_url'] ),
				esc_attr( $accent ),
				esc_html( sprintf( 'Annual Developer Support (%s)', (string) ( $cfg['annual_support_price'] ?? '$197/yr' ) ) )
			);
			return $links;
		}
	}
}
