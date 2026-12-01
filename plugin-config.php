<?php
/**
 * Speed My A$$ Up — Standardized Plugin Configuration.
 *
 * Built from cynthiaschomp/wpb-plugin-base v1.0.0.
 * Edit ONLY this file to change the plugin's identity, version, or licensing.
 *
 * LICENSE-GATE NOTE (read before shipping): `demo_expires_at` is EMPTY, so
 * `WPB_Standard_License_Gate::is_unlocked()` returns true for every install,
 * licensed or not — existing installs keep running exactly as before, with no
 * lock and no nag banner. The gate only becomes a lock on the day a demo
 * cutoff date is put here. That date is a decision for Cynthia, not a default.
 *
 * @package Speed_My_Ass_Up
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Core plugin identity
	'slug'                  => 'speed-my-ass-up',
	'name'                  => 'Speed My A$$ Up',
	'version'               => '1.0.2',
	'description'           => 'Zero-bloat, security-aware web performance & Core Web Vitals hyper-optimizer for WordPress.',

	// Licensing & update server (webpresenceboss.com)
	'api_base'              => 'https://webpresenceboss.com/wp-json/wpb-license/v1',
	'product_slug'          => 'speed-my-ass-up',
	'option_key'            => 'speed_my_ass_up_license',
	'dismiss_option_key'    => 'speed_my_ass_up_upkeep_dismissed_until',
	'settings_page_slug'    => 'speed-my-ass-up-license',

	// White-label & brand defaults (classic WordPress admin styling until overridden)
	'brand_name'            => 'Web Presence Boss',
	'brand_url'             => 'https://webpresenceboss.com',
	'accent_color'          => '#2271b1',
	'show_promotions'       => true,
	'db_version'            => '1.0.2',

	// Annual developer upkeep, support & portal links
	// NOTE: offer_page_url points at the products listing for now — there is no
	// per-plugin support page for Speed My A$$ Up yet. Decide the real URL
	// before the license settings page is shown to paying customers.
	'offer_page_url'        => 'https://webpresenceboss.com/products/',
	'checkout_url'          => 'https://webpresenceboss.com/pricing/',
	'payment_details_url'   => 'https://webpresenceboss.com/portal',
	'support_email'         => 'support@webpresenceboss.com',
	'annual_support_price'  => '$197/year',
	'default_upkeep_until'  => '2027-12-31 23:59:59 UTC',
	'renewal_lead_months'   => 3,
	'dismiss_days'          => 30,

	// Optional demo cutoff (leave empty string '' if no demo paywall).
	// EMPTY ON PURPOSE for v1.0.2: existing installs stay unlocked.
	'demo_expires_at'       => '',
	'requires_wp'           => '6.0',
	'requires_php'          => '7.4',
);
