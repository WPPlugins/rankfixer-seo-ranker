<?php
/**
 * Moves data saved by plugin versions before 1.2 (srf_ prefix) to the seorafi_ names.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version 1.2 renamed the plugin's stored data from the srf_ prefix to seorafi_. Sites that ran an
 * earlier version keep their connection key, their change history (so Undo still works) and the
 * values already applied to their pages.
 */
class SEORAFI_Migrate {

	/**
	 * Runs once per site; afterwards only reads one autoloaded option.
	 */
	public static function run() {
		if ( get_option( 'seorafi_db_version' ) ) {
			return;
		}
		global $wpdb;
		foreach ( array( 'connection_key', 'changes', 'home' ) as $name ) {
			$old = get_option( 'srf_' . $name, null );
			if ( null !== $old && false === get_option( 'seorafi_' . $name, false ) ) {
				update_option( 'seorafi_' . $name, self::rename_keys( $old ), 'home' === $name );
			}
			delete_option( 'srf_' . $name );
		}
		foreach ( array( 'title', 'description', 'schema', 'faq', 'alts', 'article_id' ) as $field ) {
			// One-time rename of this plugin's own meta keys; WordPress has no function for it.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_seorafi_' . $field ), array( 'meta_key' => '_srf_' . $field ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$wpdb->update( $wpdb->termmeta, array( 'meta_key' => '_seorafi_' . $field ), array( 'meta_key' => '_srf_' . $field ) );
		}
		wp_cache_flush();
		update_option( 'seorafi_db_version', SEORAFI_VERSION, true );
	}

	/**
	 * The old names inside stored change records (which meta key or option each change wrote).
	 *
	 * @param mixed $value A stored value.
	 * @return mixed The same value with old names replaced.
	 */
	public static function rename_keys( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'rename_keys' ), $value );
		}
		if ( is_string( $value ) ) {
			if ( 'srf_home' === $value ) {
				return 'seorafi_home';
			}
			if ( 0 === strpos( $value, '_srf_' ) ) {
				return '_seorafi_' . substr( $value, 5 );
			}
		}
		return $value;
	}
}
