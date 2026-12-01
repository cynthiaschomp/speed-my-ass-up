<?php
/**
 * Web Presence Boss Built-In Support Desk (Dashboard Home Widget + In-Plugin Support Panel).
 *
 * 100% white-label safe via WPB_Standard_Branding, multi-plugin aware (plugin selector
 * when >1 plugin is active), server-side redirect calculation, and Boss Suite event emission.
 *
 * @package WPB_Plugin_Base
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPB_Standard_Support_Desk' ) ) {

	class WPB_Standard_Support_Desk {

		/** @var array<string,array> */
		private static $configs = array();

		/** @var bool */
		private static $booted = false;

		public static function register( array $config ) {
			$slug = (string) ( $config['slug'] ?? '' );
			if ( '' === $slug ) {
				return;
			}
			self::$configs[ $slug ] = $config;

			if ( ! self::$booted ) {
				self::$booted = true;
				add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
				add_action( 'admin_post_wpb_submit_support_request', array( __CLASS__, 'handle_submit' ) );
			}
		}

		public static function register_dashboard_widget() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$first_cfg = array_values( self::$configs )[0] ?? array();
			$brand     = WPB_Standard_Branding::brand_name( $first_cfg );
			wp_add_dashboard_widget(
				'wpb_standard_support_widget',
				esc_html( $brand . ' — Plugin Support' ),
				array( __CLASS__, 'render_dashboard_widget' )
			);
		}

		public static function render_dashboard_widget() {
			$first_cfg = array_values( self::$configs )[0] ?? array();
			$to_email  = WPB_Standard_Branding::support_email( $first_cfg );
			self::render_status_banner( $to_email );
			self::render_support_form( 'dashboard', $first_cfg );
		}

		public static function render_plugin_support_panel( array $cfg ) {
			$to_email = WPB_Standard_Branding::support_email( $cfg );
			?>
			<div class="card" style="max-width:100%;padding:20px;margin-top:16px;">
				<h2 style="margin-top:0;">Need Help? Submit a Support Request</h2>
				<p style="margin-top:0;color:#50575e;">
					Messages go directly to <strong><?php echo esc_html( $to_email ); ?></strong> along with your site URL, plugin version, and WordPress/PHP diagnostics so we can help faster.
				</p>
				<?php self::render_status_banner( $to_email ); ?>
				<?php self::render_support_form( 'plugin_page', $cfg ); ?>
			</div>
			<?php
		}

		private static function render_status_banner( $to_email ) {
			$status = isset( $_GET['wpb_support_sent'] ) ? sanitize_text_field( wp_unslash( $_GET['wpb_support_sent'] ) ) : '';
			if ( '1' === $status ) {
				echo '<div class="notice notice-success inline" style="margin:0 0 12px;"><p>Support request sent to <strong>' . esc_html( $to_email ) . '</strong>. We will reply shortly.</p></div>';
			} elseif ( '0' === $status ) {
				echo '<div class="notice notice-error inline" style="margin:0 0 12px;"><p>Your website could not send this message automatically. Please email <strong>' . esc_html( $to_email ) . '</strong> directly from your inbox.</p></div>';
			}
		}

		private static function render_support_form( $context, array $cfg ) {
			$user     = wp_get_current_user();
			$email    = $user && ! empty( $user->user_email ) ? $user->user_email : get_option( 'admin_email' );
			$slug     = (string) ( $cfg['slug'] ?? 'wpb-plugin' );
			$to_email = WPB_Standard_Branding::support_email( $cfg );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="var b=this.querySelector('[type=submit]');if(b){b.disabled=true;}">
				<?php wp_nonce_field( 'wpb_support_request', 'wpb_support_nonce' ); ?>
				<input type="hidden" name="action" value="wpb_submit_support_request" />
				<input type="hidden" name="support_context" value="<?php echo esc_attr( $context ); ?>" />

				<?php if ( 'dashboard' === $context && count( self::$configs ) > 1 ) : ?>
					<p style="margin:0 0 10px;">
						<label for="wpb_sup_plugin_<?php echo esc_attr( $context ); ?>" style="display:block;font-weight:600;margin-bottom:4px;">Plugin</label>
						<select id="wpb_sup_plugin_<?php echo esc_attr( $context ); ?>" name="plugin_slug" class="widefat">
							<?php foreach ( self::$configs as $c_slug => $c_cfg ) : ?>
								<option value="<?php echo esc_attr( $c_slug ); ?>"><?php echo esc_html( $c_cfg['name'] ?? $c_slug ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php else : ?>
					<input type="hidden" name="plugin_slug" value="<?php echo esc_attr( $slug ); ?>" />
				<?php endif; ?>

				<p style="margin:0 0 10px;">
					<label for="wpb_sup_email_<?php echo esc_attr( $context ); ?>" style="display:block;font-weight:600;margin-bottom:4px;">Your Email</label>
					<input type="email" id="wpb_sup_email_<?php echo esc_attr( $context ); ?>" name="reply_email" value="<?php echo esc_attr( $email ); ?>" class="widefat" required />
				</p>
				<p style="margin:0 0 10px;">
					<label for="wpb_sup_subject_<?php echo esc_attr( $context ); ?>" style="display:block;font-weight:600;margin-bottom:4px;">Subject</label>
					<input type="text" id="wpb_sup_subject_<?php echo esc_attr( $context ); ?>" name="subject" class="widefat" placeholder="Brief summary of what you need help with" required />
				</p>
				<p style="margin:0 0 12px;">
					<label for="wpb_sup_msg_<?php echo esc_attr( $context ); ?>" style="display:block;font-weight:600;margin-bottom:4px;">Message</label>
					<textarea id="wpb_sup_msg_<?php echo esc_attr( $context ); ?>" name="message" rows="<?php echo 'dashboard' === $context ? '4' : '5'; ?>" class="widefat" placeholder="Describe the issue or question..." required></textarea>
				</p>
				<?php submit_button( 'Send to ' . $to_email, 'primary', 'submit', false ); ?>
			</form>
			<?php
		}

		public static function handle_submit() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Unauthorized' );
			}
			check_admin_referer( 'wpb_support_request', 'wpb_support_nonce' );

			$reply_email = isset( $_POST['reply_email'] ) ? sanitize_email( wp_unslash( $_POST['reply_email'] ) ) : '';
			$subject     = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : 'Plugin Support Request';
			$message     = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
			$slug        = isset( $_POST['plugin_slug'] ) ? sanitize_key( wp_unslash( $_POST['plugin_slug'] ) ) : '';
			$context     = isset( $_POST['support_context'] ) ? sanitize_key( wp_unslash( $_POST['support_context'] ) ) : 'dashboard';

			$cfg   = self::$configs[ $slug ] ?? ( array_values( self::$configs )[0] ?? array() );
			$brand = WPB_Standard_Branding::brand_name( $cfg );
			$to    = WPB_Standard_Branding::support_email( $cfg );

			$redirect = ( 'plugin_page' === $context && ! empty( $cfg['settings_page_slug'] ) )
				? admin_url( 'options-general.php?page=' . rawurlencode( (string) $cfg['settings_page_slug'] ) )
				: admin_url( 'index.php' );

			$plugin_list = array();
			foreach ( self::$configs as $c ) {
				$plugin_list[] = sprintf( '%s (v%s)', $c['name'] ?? $c['slug'], $c['version'] ?? '?' );
			}

			$body = sprintf(
				"Support Request from WordPress Dashboard\n" .
				"========================================\n" .
				"From: %s\n" .
				"Site: %s\n" .
				"WordPress: %s | PHP: %s\n" .
				"Active Plugins: %s\n\n" .
				"Message:\n%s\n",
				$reply_email,
				home_url(),
				get_bloginfo( 'version' ),
				PHP_VERSION,
				implode( ', ', $plugin_list ),
				$message
			);

			$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
			if ( is_email( $reply_email ) ) {
				$headers[] = 'Reply-To: ' . $reply_email;
			}

			$mail_subject = sprintf( '[%s Support: %s] %s', $brand, wp_parse_url( home_url(), PHP_URL_HOST ), $subject );
			$sent         = wp_mail( $to, $mail_subject, $body, $headers );

			if ( class_exists( 'WPB_Standard_Suite_Bridge' ) ) {
				WPB_Standard_Suite_Bridge::emit(
					'support_submitted',
					array(
						'reply_email' => $reply_email,
						'subject'     => $subject,
						'sent'        => (bool) $sent,
					),
					$slug
				);
			}

			wp_safe_redirect( add_query_arg( 'wpb_support_sent', $sent ? '1' : '0', $redirect ) );
			exit;
		}
	}
}
