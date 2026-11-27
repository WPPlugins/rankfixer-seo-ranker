<?php
/**
 * The REST endpoints SEO Rank Fixer's server calls. All are POST, all need a signed request
 * (SEORAFI_Auth::check), and none runs code sent to it: only the fields listed in SEORAFI_Changes::plan()
 * are written, after cleaning, and an article's HTML is cleaned with wp_kses_post (SEORAFI_Publish).
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes under /seo-rank-fixer/v1.
 */
class SEORAFI_Rest {

	const NS = 'seo-rank-fixer/v1';

	/**
	 * Register the routes.
	 */
	public static function register_routes() {
		$routes = array(
			'/status'    => 'status',
			'/read'      => 'read',
			'/apply'     => 'apply',
			'/undo'      => 'undo',
			'/publish'   => 'publish',
			'/unpublish' => 'unpublish',
		);
		foreach ( $routes as $route => $method ) {
			register_rest_route(
				self::NS,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $method ),
					'permission_callback' => array( 'SEORAFI_Auth', 'check' ),
				)
			);
		}
	}

	/**
	 * The JSON body as an array.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function body( $request ) {
		$body = json_decode( (string) $request->get_body(), true );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Plugin, WordPress and SEO plugin versions.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		global $wp_version;
		return rest_ensure_response(
			array(
				'ok'             => true,
				'plugin_version' => SEORAFI_VERSION,
				'wp_version'     => $wp_version,
				'php_version'    => PHP_VERSION,
				'home_url'       => home_url( '/' ),
				'site_name'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'seo_plugin'     => SEORAFI_Store::seo_plugin(),
			)
		);
	}

	/**
	 * What a page has today.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function read( $request ) {
		$body = self::body( $request );
		$url  = isset( $body['url'] ) ? (string) $body['url'] : '';
		$out  = SEORAFI_Changes::read( $url );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	/**
	 * Apply changes to a page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply( $request ) {
		$body    = self::body( $request );
		$url     = isset( $body['url'] ) ? (string) $body['url'] : '';
		$changes = isset( $body['changes'] ) ? $body['changes'] : null;
		$ref     = isset( $body['ref'] ) ? (string) $body['ref'] : '';
		$out     = SEORAFI_Changes::apply( $url, $changes, $ref );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	/**
	 * Undo a change.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function undo( $request ) {
		$body = self::body( $request );
		$id   = isset( $body['change_id'] ) ? (string) $body['change_id'] : '';
		if ( 1 !== preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			return new WP_Error( 'seorafi_invalid', __( 'No change id was sent.', 'rankfixer-seo-ranker' ), array( 'status' => 400 ) );
		}
		$out = SEORAFI_Changes::undo( $id );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	/**
	 * Create a post from an article (a draft, or published).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish( $request ) {
		$out = SEORAFI_Publish::publish( self::body( $request ) );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	/**
	 * Move a post this plugin created to the trash.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function unpublish( $request ) {
		$out = SEORAFI_Publish::unpublish( self::body( $request ) );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}
}
