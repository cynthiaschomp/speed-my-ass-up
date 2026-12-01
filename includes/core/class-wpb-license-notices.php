<?php
/**
 * Web Presence Boss Admin Notice Banners (Grace Period, Card Alerts, Demo Expiry & 3-Month Renewal).
 *
 * Includes 1-click "Already paid? Refresh Status" button on every alert banner
 * so customers never see a stale banner after paying or updating their card.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_License_Notices' ) ) {

	class WPB_Standard_License_Notices {

		/** @var array<string,bool> */
		private static $booted = array();

		public static function boot( $slug, array $cfg ) {
			$opt_key  = (string) ( $cfg['option_key'] ?? $slug );
			$opt_slug = sanitize_key( $opt_key );
			if ( ! empty( self::$booted[ $opt_key ] ) ) {
				return;
			}
			self::$booted[ $opt_key ] = true;

			add_action( 'admin_notices', static function () use ( $slug ) {
				self::render( $slug );
			} );

			add_action( 'wp_ajax_wpb_dismiss_upkeep_' . $opt_slug, static function () use ( $slug ) {
				self::handle_dismiss( $slug );
			} );

			add_action( 'admin_post_wpb_refresh_' . $opt_slug, static function () use ( $slug ) {
				self::handle_refresh_status( $slug );
			} );
		}

		private static function refresh_url( array $cfg ) {
			$opt_slug = sanitize_key( (string) $cfg['option_key'] );
			return wp_nonce_url(
				admin_url( 'admin-post.php?action=wpb_refresh_' . $opt_slug ),
				'wpb_refresh_' . $opt_slug
			);
		}

		public static function render( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$cfg = WPB_Standard_License_Gate::get_config( $slug );
			if ( empty( $cfg ) ) {
				return;
			}

			$refresh_link = self::refresh_url( $cfg );
			$portal_url   = add_query_arg( 'domain', WPB_Standard_License_Gate::current_domain(), (string) $cfg['payment_details_url'] );

			// Unlicensed demo expired banner
			if ( ! WPB_Standard_License_Gate::has_valid_license( $slug ) ) {
				if ( WPB_Standard_License_Gate::is_demo_expired( $slug ) ) {
					$settings_url = admin_url( 'options-general.php?page=' . rawurlencode( (string) $cfg['settings_page_slug'] ) );
					?>
					<div class="notice notice-error" style="padding:12px 16px;border-left-width:4px;">
						<p style="margin:0 0 8px;font-size:13px;">
							<strong><?php echo esc_html( $cfg['name'] ); ?> — Demo Period Ended:</strong>
							Enter your license key (or click Refresh Status if you already completed checkout) to unlock all features.
						</p>
						<p style="margin:0;">
							<a href="<?php echo esc_url( $settings_url ); ?>" class="button button-primary" style="margin-right:8px;">Enter License Key</a>
							<a href="<?php echo esc_url( $refresh_link ); ?>" class="button button-secondary">Already Paid? Refresh Status</a>
						</p>
					</div>
					<?php
				}
				return;
			}

			// Priority 1: Grace period active after failed payment
			if ( WPB_Standard_License_Gate::is_in_grace( $slug ) ) {
				$state       = get_option( (string) $cfg['option_key'], array() );
				$grace_label = gmdate( 'F j, Y', strtotime( (string) $state['grace_until'] ) );
				?>
				<div class="notice notice-error" style="padding:12px 16px;border-left-width:4px;">
					<p style="margin:0 0 8px;font-size:13px;">
						<strong><?php echo esc_html( $cfg['name'] ); ?> — Payment Failed (Grace Period Active):</strong>
						Your payment method on file failed. Your plugin stays active through <strong><?php echo esc_html( $grace_label ); ?></strong> while you update your payment details.
					</p>
					<p style="margin:0;">
						<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener" class="button button-primary" style="margin-right:8px;">Add or Update Payment Details</a>
						<a href="<?php echo esc_url( $refresh_link ); ?>" class="button button-secondary">Already Updated? Refresh Status</a>
					</p>
				</div>
				<?php
				return;
			}

			// Priority 2: Failed, expired, or expiring card on file
			$card = WPB_Standard_License_Gate::get_card_status( $slug );
			if ( in_array( $card['alert'], array( 'failed', 'expired', 'expiring_soon' ), true ) ) {
				$cls   = in_array( $card['alert'], array( 'failed', 'expired' ), true ) ? 'notice notice-error' : 'notice notice-warning';
				$title = 'failed' === $card['alert']
					? 'Payment Method Failed'
					: ( 'expired' === $card['alert'] ? 'Payment Method Expired' : 'Payment Method Expiring Soon' );
				?>
				<div class="<?php echo esc_attr( $cls ); ?>" style="padding:12px 16px;border-left-width:4px;">
					<p style="margin:0 0 8px;font-size:13px;">
						<strong><?php echo esc_html( $cfg['name'] ); ?> — <?php echo esc_html( $title ); ?>:</strong>
						<?php echo esc_html( $card['label'] ); ?>. Please update your payment details to avoid interruption.
					</p>
					<p style="margin:0;">
						<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener" class="button button-primary" style="margin-right:8px;">Add or Update Payment Details</a>
						<a href="<?php echo esc_url( $refresh_link ); ?>" class="button button-secondary">Already Updated? Refresh Status</a>
					</p>
				</div>
				<?php
				return;
			}

			// Priority 3: 3-month annual support renewal reminder (30-day snooze)
			if ( ! WPB_Standard_License_Gate::is_within_renewal_window( $slug ) ) {
				return;
			}
			if ( (int) get_option( (string) $cfg['dismiss_option_key'], 0 ) > time() ) {
				return;
			}

			$opt_slug    = sanitize_key( (string) $cfg['option_key'] );
			$nonce       = wp_create_nonce( 'wpb_dismiss_' . $opt_slug );
			$notice_id   = 'wpb-upkeep-notice-' . $opt_slug;
			$valid_until = WPB_Standard_License_Gate::get_support_valid_through_label( $slug, 'F j, Y' );
			$next_year   = (int) gmdate( 'Y', WPB_Standard_License_Gate::get_support_valid_through_ts( $slug ) ) + 1;
			$price       = (string) ( $cfg['annual_support_price'] ?? '$197/year' );
			?>
			<div id="<?php echo esc_attr( $notice_id ); ?>" class="notice notice-info is-dismissible" style="padding:12px 16px;border-left-width:4px;">
				<p style="margin:0 0 6px;font-size:13px;">
					<strong><?php echo esc_html( $cfg['name'] ); ?> — <?php echo esc_html( (string) $next_year ); ?> Annual Support Renewal Reminder:</strong>
					<?php if ( $card['has_card'] ) : ?>
						Your annual developer support is valid through <strong><?php echo esc_html( $valid_until ); ?></strong> and will renew automatically using your card on file (<?php echo esc_html( $price ); ?>).
					<?php else : ?>
						Your annual developer support is valid through <strong><?php echo esc_html( $valid_until ); ?></strong>. To keep receiving updates and security patches in <?php echo esc_html( (string) $next_year ); ?>, renew your annual support (<?php echo esc_html( $price ); ?>).
					<?php endif; ?>
				</p>
				<p style="margin:0 0 10px;font-size:13px;">
					<strong>Payment Status:</strong>
					<span style="font-weight:600;color:<?php echo $card['has_card'] ? '#00a32a' : '#b26200'; ?>;"><?php echo esc_html( $card['label'] ); ?></span>
				</p>
				<p style="margin:0;">
					<?php if ( $card['has_card'] ) : ?>
						<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener" class="button button-primary" style="margin-right:8px;">Add or Update Payment Details</a>
						<a href="<?php echo esc_url( $cfg['offer_page_url'] ); ?>" target="_blank" rel="noopener" class="button button-secondary" style="margin-right:8px;">View Support Details</a>
					<?php else : ?>
						<a href="<?php echo esc_url( $cfg['offer_page_url'] ); ?>" target="_blank" rel="noopener" class="button button-primary" style="margin-right:8px;">Purchase <?php echo esc_html( (string) $next_year ); ?> Support (<?php echo esc_html( $price ); ?>)</a>
						<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener" class="button button-secondary" style="margin-right:8px;">Add or Update Payment Details</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( $refresh_link ); ?>" class="button button-link">Already Renewed? Refresh Status</a>
				</p>
			</div>
			<script>
			(function(){
				var el = document.getElementById('<?php echo esc_js( $notice_id ); ?>');
				if (!el) return;
				el.addEventListener('click', function(e){
					if (e.target && e.target.closest && e.target.closest('.notice-dismiss')) {
						var b = new URLSearchParams();
						b.append('action', 'wpb_dismiss_upkeep_<?php echo esc_js( $opt_slug ); ?>');
						b.append('nonce', '<?php echo esc_js( $nonce ); ?>');
						fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: b });
					}
				});
			})();
			</script>
			<?php
		}

		public static function handle_refresh_status( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Unauthorized' );
			}
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_slug = sanitize_key( (string) $cfg['option_key'] );
			check_admin_referer( 'wpb_refresh_' . $opt_slug );

			WPB_Standard_License_Gate::clear_memo( $slug );
			WPB_Standard_License_Gate::has_valid_license( $slug, true );

			$back = wp_get_referer() ? wp_get_referer() : admin_url( 'options-general.php?page=' . rawurlencode( (string) $cfg['settings_page_slug'] ) );
			wp_safe_redirect( $back );
			exit;
		}

		public static function handle_dismiss( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
			}
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_slug = sanitize_key( (string) $cfg['option_key'] );
			check_ajax_referer( 'wpb_dismiss_' . $opt_slug, 'nonce' );

			$days  = max( 1, (int) ( $cfg['dismiss_days'] ?? 30 ) );
			$until = time() + ( $days * DAY_IN_SECONDS );
			update_option( (string) $cfg['dismiss_option_key'], $until, false );
			wp_send_json_success( array( 'dismissed_until' => $until ) );
		}
	}
}
