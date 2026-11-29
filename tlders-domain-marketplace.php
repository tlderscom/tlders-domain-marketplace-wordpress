<?php
/**
 * Plugin Name:       TLDers Domain Marketplace
 * Plugin URI:        https://tlders.com/
 * Description:       Buy, sell and list domain names: listing pages with buy-now prices and offers, seller submissions with DNS ownership verification. Shortcodes: [tlders_marketplace] [tlders_submit_domain]
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  tlders-core
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-domain-marketplace
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'tlders_core_loaded',
	static function (): void {
		if ( version_compare( TLDERS_CORE_VERSION, '0.2.0', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Domain Marketplace needs TLDers Core 0.2.0 or newer. Please update TLDers Core.', 'tlders-domain-marketplace' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Listing.php';
		require_once __DIR__ . '/src/Module.php';
		( new TLDers\Marketplace\Module( __FILE__ ) )->boot();
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		update_option( 'tlders_flush_marketplace', 1 );
	}
);

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

add_action(
	'admin_notices',
	static function (): void {
		if ( ! did_action( 'tlders_core_loaded' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Domain Marketplace requires the TLDers Core plugin.', 'tlders-domain-marketplace' ) . '</p></div>';
		}
	}
);
