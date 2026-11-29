<?php
/**
 * TLDers Domain Marketplace uninstall.
 *
 * Listings, offers and settings are kept unless "Delete a TLDers plugin's data when the plugin is deleted" is ticked on the TLDers dashboard.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;


if ( ! get_option( 'tlders_delete_data' ) ) {
	return;
}

global $wpdb;
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'tlders_listing' ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_delete_post( (int) $id, true );
}
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'tlders_offer' ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_delete_post( (int) $id, true );
}
delete_option( 'tlders_marketplace' );
foreach ( get_terms( array( 'taxonomy' => 'tlders_listing_cat', 'hide_empty' => false, 'fields' => 'ids' ) ) ?: array() as $t ) {
	wp_delete_term( (int) $t, 'tlders_listing_cat' );
}
