<?php
/**
 * Checks that a REST request really comes from SEO Rank Fixer.
 *
 * Every request is signed with the site's connection key (HMAC-SHA256) over the method, the REST
 * route, a timestamp, a one-time nonce and the SHA-256 of the body. Requests older than five
 * minutes, with a nonce seen before, or with a wrong signature are refused. The signature is
 * compared in constant time.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request signature checks.
 */
class SEORAFI_Auth {

	/** Option that holds the connection key (not autoloaded). */
	const OPTION = 'seorafi_connection_key';

	/** How far a request's timestamp may be from this server's clock, in seconds. */
	const MAX_SKEW = 300;

	/** How long a nonce is remembered, in seconds (longer than the allowed skew both ways). */
	const NONCE_TTL = 900;

	/**
	 * Whether a string is a well-formed connection key.
	 *
	 * @param string $key The key.
	 * @return bool
	 */
	public static function is_valid_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^srfwp1_[A-Za-z0-9_-]{43}$/', $key );
	}

	/**
	 * The saved connection key, or an empty string.
	 *
	 * @return string
	 */
	public static function key() {
		$key = get_option( self::OPTION, '' );
		return self::is_valid_key( $key ) ? $key : '';
	}

	/**
	 * The text that is signed.
	 *
	 * @param string $method    HTTP method.
	 * @param string $route     REST route, such as /seo-rank-fixer/v1/apply.
	 * @param string $timestamp Unix time in seconds.
	 * @param string $nonce     One-time value.
	 * @param string $body      Raw request body.
	 * @return string
	 */
	public static function canonical( $method, $route, $timestamp, $nonce, $body ) {
		return implode( "\n", array( strtoupper( $method ), $route, $timestamp, $nonce, hash( 'sha256', $body ) ) );
	}

	/**
	 * The signature for a request with this key.
	 *
	 * @param string $key       Connection key.
	 * @param string $canonical Text from canonical().
	 * @return string
	 */
	public static function sign( $key, $canonical ) {
		return 'v1=' . hash_hmac( 'sha256', $canonical, $key );
	}

	/**
	 * REST permission callback: true for a valid signed request, a WP_Error otherwise.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function check( $request ) {
		$key = self::key();
		if ( '' === $key ) {
			return new WP_Error( 'seorafi_not_configured', __( 'The SEO Rank Fixer plugin has no connection key yet. Paste the key from SEO Rank Fixer under Settings, SEO Rank Fixer.', 'rankfixer-seo-ranker' ), array( 'status' => 401 ) );
		}

		$timestamp = (string) $request->get_header( 'x_srf_timestamp' );
		$nonce     = (string) $request->get_header( 'x_srf_nonce' );
		$signature = (string) $request->get_header( 'x_srf_signature' );

		if ( 1 !== preg_match( '/^\d{9,11}$/', $timestamp ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) || '' === $signature ) {
			return new WP_Error( 'seorafi_bad_signature', __( 'The request is not signed.', 'rankfixer-seo-ranker' ), array( 'status' => 401 ) );
		}
		if ( abs( time() - (int) $timestamp ) > self::MAX_SKEW ) {
			return new WP_Error( 'seorafi_expired', __( 'The request is too old, or this server clock is wrong.', 'rankfixer-seo-ranker' ), array( 'status' => 401 ) );
		}

		$expected = self::sign( $key, self::canonical( $request->get_method(), $request->get_route(), $timestamp, $nonce, (string) $request->get_body() ) );
		if ( ! hash_equals( $expected, $signature ) ) {
			return new WP_Error( 'seorafi_bad_signature', __( 'The request signature does not match the connection key.', 'rankfixer-seo-ranker' ), array( 'status' => 401 ) );
		}

		// A signed request is used once. Claiming its nonce is a single INSERT on the options table's
		// unique option_name, so of two simultaneous copies of the same request only one can win.
		if ( ! self::claim_nonce( $nonce ) ) {
			return new WP_Error( 'seorafi_replay', __( 'This request was already used.', 'rankfixer-seo-ranker' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/** Prefix of the option rows that remember used nonces. */
	const NONCE_PREFIX = 'seorafi_nonce_';

	/**
	 * Records a nonce as used, atomically. True when this call recorded it, false when it was already used.
	 *
	 * The row holds the time after which it can be deleted; requests that old are refused by the
	 * timestamp check, so an expired row is never needed again.
	 *
	 * @param string $nonce The request's nonce.
	 * @return bool
	 */
	public static function claim_nonce( $nonce ) {
		global $wpdb;

		$name = self::NONCE_PREFIX . md5( $nonce );
		// A direct query is required: INSERT IGNORE is atomic against the unique key, which
		// get/set_transient and add_option (check, then write) are not. Never cached on purpose.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) ( time() + self::NONCE_TTL ) ) );

		// Now and then, clear rows that have expired.
		if ( 1 === wp_rand( 1, 50 ) ) {
			self::purge_nonces();
		}

		return 1 === $inserted;
	}

	/**
	 * Deletes used-nonce rows. Expired ones only, unless $all.
	 *
	 * @param bool $all Delete every row (on uninstall).
	 * @return void
	 */
	public static function purge_nonces( $all = false ) {
		global $wpdb;

		$like = $wpdb->esc_like( self::NONCE_PREFIX ) . '%';
		if ( $all ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $like, time() ) );
	}
}
