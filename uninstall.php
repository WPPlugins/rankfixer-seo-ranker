<?php
/**
 * Removes everything this plugin stored when it is deleted from the Plugins screen.
 *
 * Titles and descriptions saved into Yoast SEO, Rank Math or SEOPress fields stay: they are that
 * plugin's fields now, and removing them would change your pages. Undo them first if you want the
 * old values back.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'seorafi_connection_key' );
delete_option( 'seorafi_changes' );
delete_option( 'seorafi_home' );
delete_option( 'seorafi_db_version' );

// Used-nonce rows (see SEORAFI_Auth::claim_nonce()).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'seorafi_nonce_' ) . '%' ) );

foreach ( array( '_seorafi_title', '_seorafi_description', '_seorafi_schema', '_seorafi_faq', '_seorafi_alts', '_seorafi_article_id' ) as $seorafi_meta_key ) {
	delete_metadata( 'post', 0, $seorafi_meta_key, '', true );
	delete_metadata( 'term', 0, $seorafi_meta_key, '', true );
}
