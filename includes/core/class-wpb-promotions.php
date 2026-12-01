<?php
/**
 * Web Presence Boss Centralized Promotions & Deals Feed.
 *
 * Fetches active monthly promotions and Black Friday deals from
 * /wpb-license/v1/promotions using per-plugin namespaced transients (6h cache).
 * Respects WPB_Standard_Branding::show_promotions() for white-label builds.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_Promotions' ) ) {

	class WPB_Standard_Promotions {

		const CACHE_TTL = 21600; // 6 hours.

		public static function transient_key( $api_base, $slug ) {
			return 'wpb_promo_' . md5( rtrim( (string) $api_base, '/' ) . '|' . (string) $slug );
		}

		public static function get_promotions( $api_base, $slug = '' ) {
			$tkey   = self::transient_key( $api_base, $slug );
			$cached = get_site_transient( $tkey );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$url  = add_query_arg( array( 'plugin' => $slug ), rtrim( (string) $api_base, '/' ) . '/promotions' );
			$resp = wp_remote_get( $url, array( 'timeout' => 6 ) );

			if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
				set_site_transient( $tkey, array(), 1800 );
				return array();
			}

			$decoded = json_decode( wp_remote_retrieve_body( $resp ), true );
			$promos  = ( is_array( $decoded ) && ! empty( $decoded['promotions'] ) && is_array( $decoded['promotions'] ) )
				? $decoded['promotions']
				: array();

			set_site_transient( $tkey, $promos, self::CACHE_TTL );
			return $promos;
		}

		public static function render_promo_section( array $cfg ) {
			if ( class_exists( 'WPB_Standard_Branding' ) && ! WPB_Standard_Branding::show_promotions( $cfg ) ) {
				return;
			}
			$promos = self::get_promotions( (string) ( $cfg['api_base'] ?? '' ), (string) ( $cfg['slug'] ?? '' ) );
			if ( empty( $promos ) ) {
				return;
			}

			$brand        = WPB_Standard_Branding::brand_name( $cfg );
			$accent       = WPB_Standard_Branding::accent_color( $cfg );
			$fallback_url = ! empty( $cfg['checkout_url'] ) ? (string) $cfg['checkout_url'] : WPB_Standard_Branding::brand_url( $cfg );
			?>
			<div class="card" style="max-width:100%;padding:20px;margin-top:16px;border-left:4px solid <?php echo esc_attr( $accent ); ?>;">
				<h2 style="margin-top:0;"><?php echo esc_html( $brand ); ?> — Current Deals &amp; Monthly Promotions</h2>
				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:12px;">
					<?php foreach ( $promos as $promo ) : ?>
						<?php
						$badge = sanitize_text_field( (string) ( $promo['badge'] ?? 'Special Offer' ) );
						$title = sanitize_text_field( (string) ( $promo['title'] ?? '' ) );
						$desc  = sanitize_text_field( (string) ( $promo['description'] ?? '' ) );
						$cta   = sanitize_text_field( (string) ( $promo['cta_label'] ?? 'View Offer' ) );
						$url   = ! empty( $promo['cta_url'] ) ? (string) $promo['cta_url'] : $fallback_url;
						if ( '' === $title ) {
							continue;
						}
						?>
						<div style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:16px;">
							<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:<?php echo esc_attr( $accent ); ?>;margin-bottom:6px;">
								<?php echo esc_html( $badge ); ?>
							</div>
							<h3 style="margin:0 0 8px;font-size:15px;"><?php echo esc_html( $title ); ?></h3>
							<?php if ( $desc ) : ?>
								<p style="margin:0 0 12px;color:#50575e;font-size:13px;"><?php echo esc_html( $desc ); ?></p>
							<?php endif; ?>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" class="button button-primary">
								<?php echo esc_html( $cta ); ?> &rarr;
							</a>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		}
	}
}
