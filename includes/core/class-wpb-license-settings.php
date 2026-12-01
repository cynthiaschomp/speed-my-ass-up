<?php
/**
 * Web Presence Boss Standardized License Settings Page & Form Handlers.
 *
 * Modular UI component (<190 LOC): hidden license key once active, accurate state badges
 * (Active / Grace Period / Demo / Expired / Inactive), server-side transient flash messages,
 * deactivate confirmation, and classic WordPress admin styling.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_License_Settings' ) ) {

	class WPB_Standard_License_Settings {

		/** @var array<string,bool> */
		private static $booted = array();

		public static function boot( $slug, array $cfg ) {
			$opt_key = (string) ( $cfg['option_key'] ?? $slug );
			if ( ! empty( self::$booted[ $opt_key ] ) ) {
				return;
			}
			self::$booted[ $opt_key ] = true;

			add_action( 'admin_menu', function () use ( $slug, $cfg ) {
				add_options_page(
					$cfg['name'] . ' License',
					$cfg['name'] . ' License',
					'manage_options',
					(string) $cfg['settings_page_slug'],
					function () use ( $slug ) {
						self::render( $slug );
					}
				);
			}, 99 );

			add_action( 'admin_post_wpb_activate_' . sanitize_key( $opt_key ), function () use ( $slug ) {
				self::handle_activate( $slug );
			} );

			add_action( 'admin_post_wpb_deactivate_' . sanitize_key( $opt_key ), function () use ( $slug ) {
				self::handle_deactivate( $slug );
			} );
		}

		public static function render( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_key  = (string) $cfg['option_key'];
			$opt_slug = sanitize_key( $opt_key );
			$state    = get_option( $opt_key, array() );
			$state    = is_array( $state ) ? $state : array();
			$has_key  = ! empty( $state['key'] );
			$is_valid = WPB_Standard_License_Gate::has_valid_license( $slug, ! empty( $_GET['recheck'] ) );
			$in_grace = WPB_Standard_License_Gate::is_in_grace( $slug );
			$accent   = class_exists( 'WPB_Standard_Branding' ) ? WPB_Standard_Branding::accent_color( $cfg ) : '#2271b1';
			$flash    = self::pop_flash( $opt_slug );

			// Determine accurate primary status label & color
			if ( $in_grace ) {
				$status_label = 'Grace Period Active (ends ' . gmdate( 'F j, Y', strtotime( (string) $state['grace_until'] ) ) . ')';
				$status_color = '#b26200';
			} elseif ( $is_valid ) {
				$status_label = 'Licensed & Active';
				$status_color = '#00a32a';
			} elseif ( ! empty( $cfg['demo_expires_at'] ) && ! WPB_Standard_License_Gate::is_demo_expired( $slug ) ) {
				$status_label = 'Demo Active (expires ' . gmdate( 'F j, Y', strtotime( (string) $cfg['demo_expires_at'] ) ) . ')';
				$status_color = '#b26200';
			} elseif ( ! empty( $cfg['demo_expires_at'] ) ) {
				$status_label = 'Demo Expired — License Required';
				$status_color = '#d63638';
			} else {
				$status_label = 'Inactive';
				$status_color = '#d63638';
			}

			$card_info   = WPB_Standard_License_Gate::get_card_status( $slug );
			$card_colors = array( 'ok' => '#00a32a', 'expiring_soon' => '#b26200', 'none' => '#b26200', 'expired' => '#d63638', 'failed' => '#d63638' );
			$card_color  = $card_colors[ $card_info['alert'] ] ?? '#b26200';
			$valid_ts    = WPB_Standard_License_Gate::get_support_valid_through_ts( $slug );
			$valid_label = WPB_Standard_License_Gate::get_support_valid_through_label( $slug, 'F j, Y' );
			$upkeep_ok   = $is_valid && time() <= $valid_ts;
			$price       = (string) ( $cfg['annual_support_price'] ?? '$197/year' );
			?>
			<div class="wrap" style="max-width:820px;">
				<h1><?php echo esc_html( $cfg['name'] ); ?> — License &amp; Annual Support</h1>

				<?php if ( $flash ) : ?>
					<div class="notice notice-<?php echo esc_attr( $flash['type'] ); ?> is-dismissible"><p><?php echo esc_html( $flash['msg'] ); ?></p></div>
				<?php endif; ?>

				<?php if ( ! $is_valid && ! empty( $state['last_error'] ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $state['last_error'] ); ?></p></div>
				<?php endif; ?>

				<div class="card" style="max-width:100%;padding:20px;margin-top:16px;">
					<h2 style="margin-top:0;">
						Status: <span style="color:<?php echo esc_attr( $status_color ); ?>;"><?php echo esc_html( $status_label ); ?></span>
					</h2>

					<?php if ( $is_valid ) : ?>
						<div style="background:<?php echo $upkeep_ok ? '#edfaef' : '#fcf0f1'; ?>;border-left:4px solid <?php echo $upkeep_ok ? '#00a32a' : '#d63638'; ?>;padding:12px 14px;margin:16px 0;">
							<p style="margin:0 0 6px;">
								<strong>Annual Support License:</strong>
								<span style="color:<?php echo $upkeep_ok ? '#00a32a' : '#d63638'; ?>;font-weight:600;">
									<?php echo esc_html( ( $upkeep_ok ? 'Valid Through ' : 'Expired on ' ) . $valid_label ); ?>
								</span>
							</p>
							<p style="margin:0 0 10px;">
								<strong>Payment Method:</strong>
								<span style="color:<?php echo esc_attr( $card_color ); ?>;font-weight:600;"><?php echo esc_html( $card_info['label'] ); ?></span>
							</p>
							<a href="<?php echo esc_url( $cfg['payment_details_url'] ); ?>" target="_blank" rel="noopener" class="button button-secondary" style="margin-right:8px;">Add or Update Payment Details</a>
							<a href="<?php echo esc_url( $cfg['offer_page_url'] ); ?>" target="_blank" rel="noopener" class="button button-link">Annual Developer Support (<?php echo esc_html( $price ); ?>)</a>
						</div>
					<?php else : ?>
						<div style="background:#f6f7f7;border-left:4px solid <?php echo esc_attr( $accent ); ?>;padding:12px 14px;margin:16px 0;">
							<p style="margin:0 0 8px;">Activate a license key below to unlock automatic updates and annual developer support.</p>
							<?php if ( ! empty( $cfg['checkout_url'] ) ) : ?>
								<a href="<?php echo esc_url( $cfg['checkout_url'] ); ?>" target="_blank" rel="noopener" class="button button-secondary">Get a License Key</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<hr />

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="var b=this.querySelector('[type=submit]');if(b){b.disabled=true;}">
						<?php wp_nonce_field( 'wpb_lic_' . $opt_slug, 'wpb_lic_nonce' ); ?>
						<input type="hidden" name="action" value="wpb_activate_<?php echo esc_attr( $opt_slug ); ?>" />
						<?php if ( $is_valid ) : ?>
							<p style="margin:12px 0 16px;color:#00a32a;font-weight:600;">
								&#10003; Your license is active on <code><?php echo esc_html( WPB_Standard_License_Gate::current_domain() ); ?></code>. For security, your license key is hidden.
							</p>
							<?php submit_button( 'Re-Verify License', 'primary', 'submit', false ); ?>
						<?php else : ?>
							<table class="form-table">
								<tr>
									<th scope="row"><label for="wpb_license_key">License Key</label></th>
									<td>
										<input type="text" id="wpb_license_key" name="license_key" value="" class="regular-text" placeholder="Enter your license key" autocomplete="off" required />
									</td>
								</tr>
							</table>
							<?php submit_button( 'Activate License Key', 'primary', 'submit', false ); ?>
						<?php endif; ?>
					</form>

					<?php if ( $has_key ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;" onsubmit="return confirm('Deactivate this license on this site? Licensed features will stop working until reactivated.');">
							<?php wp_nonce_field( 'wpb_lic_' . $opt_slug, 'wpb_lic_nonce' ); ?>
							<input type="hidden" name="action" value="wpb_deactivate_<?php echo esc_attr( $opt_slug ); ?>" />
							<?php submit_button( 'Deactivate License on This Site', 'delete', 'submit', false ); ?>
						</form>
					<?php endif; ?>
				</div>

				<?php
				if ( class_exists( 'WPB_Standard_Promotions' ) ) {
					WPB_Standard_Promotions::render_promo_section( $cfg );
				}
				if ( class_exists( 'WPB_Standard_Support_Desk' ) ) {
					WPB_Standard_Support_Desk::render_plugin_support_panel( $cfg );
				}
				?>
			</div>
			<?php
		}

		public static function handle_activate( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Unauthorized' );
			}
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_key  = (string) $cfg['option_key'];
			$opt_slug = sanitize_key( $opt_key );
			check_admin_referer( 'wpb_lic_' . $opt_slug, 'wpb_lic_nonce' );

			$existing = get_option( $opt_key, array() );
			$existing = is_array( $existing ) ? $existing : array();
			$key      = isset( $_POST['license_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) ) : '';
			if ( '' === $key && ! empty( $existing['key'] ) ) {
				$key = (string) $existing['key'];
			}
			if ( '' === $key ) {
				self::redirect_with_flash( $slug, 'Please enter a valid license key.', 'error' );
			}

			$resp = WPB_Standard_License_Gate::api_post(
				(string) $cfg['api_base'],
				'/activate',
				array(
					'license_key' => $key,
					'site_url'    => home_url(),
					'product'     => (string) ( $cfg['product_slug'] ?? $slug ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				self::redirect_with_flash( $slug, 'We could not reach the licensing service right now. Please try again in a minute.', 'error' );
			}

			$existing['key'] = $key;
			$state           = WPB_Standard_License_Gate::sync_state_from_response( $existing, $resp, WPB_Standard_License_Gate::current_domain() );
			update_option( $opt_key, $state, false );
			WPB_Standard_License_Gate::clear_memo( $slug );

			$ok = 'active' === $state['status'] || ! empty( $state['in_grace'] );
			if ( $ok ) {
				// Immediately pull full support/card metadata via /check so nothing is blank after activation.
				WPB_Standard_License_Gate::has_valid_license( $slug, true );
				self::redirect_with_flash( $slug, 'License activated and verified!', 'success' );
			}
			self::redirect_with_flash( $slug, 'Activation failed: ' . $state['last_error'], 'error' );
		}

		public static function handle_deactivate( $slug ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Unauthorized' );
			}
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_key  = (string) $cfg['option_key'];
			$opt_slug = sanitize_key( $opt_key );
			check_admin_referer( 'wpb_lic_' . $opt_slug, 'wpb_lic_nonce' );

			$state = get_option( $opt_key, array() );
			if ( ! empty( $state['key'] ) ) {
				WPB_Standard_License_Gate::api_post(
					(string) $cfg['api_base'],
					'/deactivate',
					array(
						'license_key' => $state['key'],
						'site_url'    => home_url(),
						'product'     => (string) ( $cfg['product_slug'] ?? $slug ),
					)
				);
			}
			delete_option( $opt_key );
			WPB_Standard_License_Gate::clear_memo( $slug );
			self::redirect_with_flash( $slug, 'License deactivated for this site.', 'info' );
		}

		private static function flash_key( $opt_slug ) {
			return 'wpb_flash_' . $opt_slug . '_' . get_current_user_id();
		}

		private static function pop_flash( $opt_slug ) {
			$key = self::flash_key( $opt_slug );
			$val = get_transient( $key );
			if ( is_array( $val ) && ! empty( $val['msg'] ) ) {
				delete_transient( $key );
				return $val;
			}
			return null;
		}

		private static function redirect_with_flash( $slug, $msg, $type = 'info' ) {
			$cfg      = WPB_Standard_License_Gate::get_config( $slug );
			$opt_slug = sanitize_key( (string) $cfg['option_key'] );
			set_transient( self::flash_key( $opt_slug ), array( 'msg' => $msg, 'type' => $type ), 60 );
			wp_safe_redirect( admin_url( 'options-general.php?page=' . rawurlencode( (string) $cfg['settings_page_slug'] ) ) );
			exit;
		}
	}
}
