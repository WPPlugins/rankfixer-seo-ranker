<?php
/**
 * Applies changes to a page and undoes them. Every change keeps the value it replaced, so undo
 * puts back exactly what was there before (or removes the field when there was nothing).
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Change history, apply and undo.
 */
class SEORAFI_Changes {

	/** Option with the recent changes (not autoloaded). */
	const OPTION = 'seorafi_changes';

	/** How many changes are kept for undo. */
	const KEEP = 200;

	/**
	 * Everything stored for a page today.
	 *
	 * @param string $url Page address.
	 * @return array|WP_Error
	 */
	public static function read( $url ) {
		$target = SEORAFI_Store::resolve( $url );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		list( , $title )       = SEORAFI_Store::read( SEORAFI_Store::storage( 'title', $target ) );
		list( , $description ) = SEORAFI_Store::read( SEORAFI_Store::storage( 'description', $target ) );
		$schema                = SEORAFI_Store::own_value( $target, 'schema' );
		$faq                   = SEORAFI_Store::own_value( $target, 'faq' );
		$alts                  = SEORAFI_Store::own_value( $target, 'alts' );
		if ( 'post' === $target['type'] ) {
			$heading = get_the_title( $target['id'] );
		} elseif ( 'term' === $target['type'] ) {
			$heading = $target['label'];
		} else {
			$heading = get_bloginfo( 'name' );
		}
		return array(
			'target'     => self::public_target( $target ),
			'seo_plugin' => SEORAFI_Store::seo_plugin(),
			'values'     => array(
				'title'       => is_string( $title ) ? $title : '',
				'description' => is_string( $description ) ? $description : '',
				'schema'      => is_array( $schema ) ? $schema : new stdClass(),
				'faq'         => is_array( $faq ) ? $faq : null,
				'alts'        => is_array( $alts ) ? $alts : new stdClass(),
				'heading'     => wp_strip_all_tags( (string) $heading ),
			),
		);
	}

	/**
	 * The target as sent back to SEO Rank Fixer.
	 *
	 * @param array $target Target.
	 * @return array
	 */
	private static function public_target( $target ) {
		return array(
			'type'     => $target['type'],
			'id'       => (int) $target['id'],
			'taxonomy' => isset( $target['taxonomy'] ) ? $target['taxonomy'] : '',
			'subtype'  => isset( $target['subtype'] ) ? $target['subtype'] : '',
			'label'    => isset( $target['label'] ) ? wp_strip_all_tags( (string) $target['label'] ) : '',
			'edit_url' => isset( $target['edit_url'] ) ? $target['edit_url'] : '',
		);
	}

	/**
	 * Check and clean the requested changes.
	 *
	 * @param array $target  Target.
	 * @param mixed $changes Requested changes.
	 * @return array|WP_Error List of field, sub key, storage and value.
	 */
	public static function plan( $target, $changes ) {
		if ( ! is_array( $changes ) ) {
			return self::invalid( __( 'No changes were sent.', 'rankfixer-seo-ranker' ) );
		}
		$plan = array();

		if ( isset( $changes['title'] ) ) {
			$title = self::clip( sanitize_text_field( (string) $changes['title'] ), 300 );
			if ( '' === $title ) {
				return self::invalid( __( 'The new title is empty.', 'rankfixer-seo-ranker' ) );
			}
			$plan[] = array( 'title', '', SEORAFI_Store::storage( 'title', $target ), $title );
		}

		if ( isset( $changes['description'] ) ) {
			$description = self::clip( trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $changes['description'] ) ) ), 1000 );
			if ( '' === $description ) {
				return self::invalid( __( 'The new meta description is empty.', 'rankfixer-seo-ranker' ) );
			}
			$plan[] = array( 'description', '', SEORAFI_Store::storage( 'description', $target ), $description );
		}

		if ( isset( $changes['schema'] ) ) {
			$schema = $changes['schema'];
			$key    = isset( $schema['key'] ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $schema['key'] ) ) : '';
			$data   = isset( $schema['data'] ) ? $schema['data'] : null;
			if ( '' === $key ) {
				$key = 'main';
			}
			if ( ! is_array( $data ) || ( ! isset( $data['@type'] ) && ! isset( $data['@graph'] ) && ! isset( $data[0] ) ) ) {
				return self::invalid( __( 'The structured data is not valid JSON-LD.', 'rankfixer-seo-ranker' ) );
			}
			$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( false === $json || strlen( $json ) > 50000 ) {
				return self::invalid( __( 'The structured data is too large.', 'rankfixer-seo-ranker' ) );
			}
			$plan[] = array( 'schema', $key, SEORAFI_Store::storage( 'schema', $target, $key ), $json );
		}

		if ( isset( $changes['faq'] ) ) {
			if ( 'post' !== $target['type'] ) {
				return self::invalid( __( 'FAQ blocks can only be added to posts, pages and products.', 'rankfixer-seo-ranker' ) );
			}
			$faq   = $changes['faq'];
			$items = array();
			if ( isset( $faq['items'] ) && is_array( $faq['items'] ) ) {
				foreach ( array_slice( $faq['items'], 0, 20 ) as $item ) {
					$question = isset( $item['question'] ) ? self::clip( sanitize_text_field( (string) $item['question'] ), 300 ) : '';
					$answer   = isset( $item['answer'] ) ? self::clip( sanitize_textarea_field( (string) $item['answer'] ), 3000 ) : '';
					if ( '' !== $question && '' !== $answer ) {
						$items[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}
			}
			if ( ! $items ) {
				return self::invalid( __( 'The FAQ block has no questions.', 'rankfixer-seo-ranker' ) );
			}
			$heading = isset( $faq['heading'] ) ? self::clip( sanitize_text_field( (string) $faq['heading'] ), 200 ) : '';
			$plan[]  = array(
				'faq',
				'',
				SEORAFI_Store::storage( 'faq', $target ),
				array(
					'heading' => $heading,
					'items'   => $items,
				),
			);
		}

		if ( isset( $changes['alts'] ) && is_array( $changes['alts'] ) ) {
			foreach ( array_slice( $changes['alts'], 0, 50 ) as $image ) {
				$src = isset( $image['src'] ) ? esc_url_raw( (string) $image['src'], array( 'http', 'https' ) ) : '';
				$alt = isset( $image['alt'] ) ? self::clip( sanitize_text_field( (string) $image['alt'] ), 300 ) : '';
				if ( '' === $src || '' === $alt ) {
					return self::invalid( __( 'Each image needs its address and the new alt text.', 'rankfixer-seo-ranker' ) );
				}
				$plan[] = array( 'alt', $src, SEORAFI_Store::storage( 'alt', $target, $src ), $alt );
			}
		}

		if ( ! $plan ) {
			return self::invalid( __( 'No changes were sent.', 'rankfixer-seo-ranker' ) );
		}
		return $plan;
	}

	/**
	 * Apply changes to the page at an address.
	 *
	 * @param string $url     Page address.
	 * @param mixed  $changes Requested changes.
	 * @param string $ref     SEO Rank Fixer's own id for this change.
	 * @return array|WP_Error
	 */
	public static function apply( $url, $changes, $ref ) {
		$target = SEORAFI_Store::resolve( $url );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$plan = self::plan( $target, $changes );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$record = array(
			'id'      => wp_generate_uuid4(),
			'ref'     => preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $ref ),
			'url'     => esc_url_raw( $url ),
			'time'    => time(),
			'target'  => $target,
			'fields'  => array(),
			'undone'  => 0,
			'by'      => 'app',
		);
		$fields = array();
		foreach ( $plan as $step ) {
			list( $field, $sub, $storage, $value ) = $step;
			list( $existed, $previous )            = SEORAFI_Store::read( $storage );
			SEORAFI_Store::write( $storage, true, $value );
			$record['fields'][] = array(
				'field'    => $field,
				'sub'      => $sub,
				'storage'  => $storage,
				'existed'  => $existed,
				'previous' => $previous,
				'value'    => $value,
			);
			$fields[] = array(
				'field'    => $field,
				'sub'      => $sub,
				'owner'    => $storage['owner'],
				'previous' => $existed ? $previous : null,
				'value'    => $value,
			);
		}
		SEORAFI_Store::refresh( $target );
		self::save( $record );

		return array(
			'ok'         => true,
			'change_id'  => $record['id'],
			'target'     => self::public_target( $target ),
			'seo_plugin' => SEORAFI_Store::seo_plugin(),
			'fields'     => $fields,
		);
	}

	/**
	 * Undo a change: put back each value it replaced, unless that field was changed again since.
	 *
	 * @param string $change_id Change id from apply().
	 * @return array|WP_Error
	 */
	public static function undo( $change_id ) {
		$changes = self::all();
		if ( ! isset( $changes[ $change_id ] ) ) {
			return new WP_Error( 'seorafi_change_not_found', __( 'This change is not in the plugin history (it keeps the last 200 changes).', 'rankfixer-seo-ranker' ), array( 'status' => 404 ) );
		}
		$record = $changes[ $change_id ];
		if ( ! empty( $record['undone'] ) ) {
			return array(
				'ok'        => true,
				'change_id' => $change_id,
				'already'   => true,
				'restored'  => array(),
				'skipped'   => array(),
			);
		}
		$restored = array();
		$skipped  = array();
		foreach ( array_reverse( $record['fields'] ) as $field ) {
			if ( ! SEORAFI_Store::is_allowed( $field['storage'] ) ) {
				continue;
			}
			list( $exists, $current ) = SEORAFI_Store::read( $field['storage'] );
			if ( ! $exists || ! self::same( $current, $field['value'] ) ) {
				// Edited again since (in WordPress or by a later change): keep the newer value.
				$skipped[] = $field['field'];
				continue;
			}
			SEORAFI_Store::write( $field['storage'], (bool) $field['existed'], $field['previous'] );
			$restored[] = $field['field'];
		}
		SEORAFI_Store::refresh( $record['target'] );
		$record['undone'] = time();
		self::save( $record );
		return array(
			'ok'        => true,
			'change_id' => $change_id,
			'already'   => false,
			'restored'  => $restored,
			'skipped'   => $skipped,
		);
	}

	/**
	 * Recent changes, newest first, keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		$changes = get_option( self::OPTION, array() );
		return is_array( $changes ) ? $changes : array();
	}

	/**
	 * Store a change record (newest first, at most KEEP).
	 *
	 * @param array $record Change record.
	 */
	private static function save( $record ) {
		$changes = self::all();
		unset( $changes[ $record['id'] ] );
		$changes = array( $record['id'] => $record ) + $changes;
		$changes = array_slice( $changes, 0, self::KEEP, true );
		update_option( self::OPTION, $changes, false );
	}

	/**
	 * Whether two stored values are the same.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		if ( is_scalar( $a ) && is_scalar( $b ) ) {
			return trim( (string) $a ) === trim( (string) $b );
		}
		return wp_json_encode( $a ) === wp_json_encode( $b );
	}

	/**
	 * Cut a string to a length in characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function clip( $text, $max ) {
		$text = trim( (string) $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * A 400 error.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function invalid( $message ) {
		return new WP_Error( 'seorafi_invalid', $message, array( 'status' => 400 ) );
	}
}
