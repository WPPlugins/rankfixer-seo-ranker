<?php
/**
 * Where each change lives: which post, page, product, term or home page an address is, and which
 * field holds its title, description, structured data, FAQ block and image alt text.
 *
 * Titles and descriptions go into the SEO plugin's own fields when Yoast SEO, Rank Math or
 * SEOPress is active, so the page never gets two titles or two descriptions. Otherwise (and for
 * structured data, FAQ blocks and alt text) they are kept in this plugin's own fields.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Targets and storage.
 */
class SEORAFI_Store {

	/** Option holding the home page's own fields when the front page is the list of latest posts. */
	const HOME_OPTION = 'seorafi_home';

	/**
	 * The active SEO plugin: yoast, rankmath, seopress, aioseo or an empty string.
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		return '';
	}

	/**
	 * An address without scheme, www, query, fragment or trailing slash, for comparing.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) );
		$path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$path = '/' . trim( $path, '/' );
		return $host . ( '/' === $path ? '' : strtolower( $path ) );
	}

	/**
	 * Whether two addresses are the same page.
	 *
	 * @param string $a First address.
	 * @param string $b Second address.
	 * @return bool
	 */
	public static function same_url( $a, $b ) {
		$na = self::normalize_url( $a );
		return '' !== $na && self::normalize_url( $b ) === $na;
	}

	/**
	 * The post, page, product, term or home page at an address of this site.
	 *
	 * @param string $url Full address.
	 * @return array|WP_Error Target with type, id, taxonomy, label and edit_url.
	 */
	public static function resolve( $url ) {
		$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new WP_Error( 'seorafi_bad_url', __( 'That is not a web address.', 'rankfixer-seo-ranker' ), array( 'status' => 400 ) );
		}
		$home      = home_url( '/' );
		$home_host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $home, PHP_URL_HOST ) ) );
		$url_host  = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		if ( $home_host !== $url_host ) {
			return new WP_Error( 'seorafi_wrong_site', __( 'That address is not on this WordPress site.', 'rankfixer-seo-ranker' ), array( 'status' => 404 ) );
		}

		// The home page.
		if ( self::same_url( $url, $home ) ) {
			$front = (int) get_option( 'page_on_front' );
			if ( 'page' === get_option( 'show_on_front' ) && $front > 0 ) {
				return self::post_target( $front );
			}
			return array(
				'type'     => 'home',
				'id'       => 0,
				'taxonomy' => '',
				'label'    => __( 'Home page', 'rankfixer-seo-ranker' ),
				'edit_url' => '',
			);
		}

		// Posts, pages, products and other public post types.
		$post_id = url_to_postid( $url );
		if ( ! $post_id ) {
			$special = array( (int) get_option( 'page_for_posts' ) );
			if ( function_exists( 'wc_get_page_id' ) ) {
				$special[] = (int) wc_get_page_id( 'shop' );
			}
			foreach ( $special as $candidate ) {
				if ( $candidate > 0 && self::same_url( $url, (string) get_permalink( $candidate ) ) ) {
					$post_id = $candidate;
					break;
				}
			}
		}
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( $post && is_post_publicly_viewable( $post ) ) {
				return self::post_target( $post_id );
			}
			return new WP_Error( 'seorafi_not_public', __( 'That page is not published, so it cannot be changed from SEO Rank Fixer.', 'rankfixer-seo-ranker' ), array( 'status' => 404 ) );
		}

		// Categories, tags, product categories and other public taxonomies.
		$path     = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$path     = preg_replace( '#/page/\d+$#', '', $path );
		$segments = array_values( array_filter( explode( '/', $path ) ) );
		$slug     = $segments ? sanitize_title( rawurldecode( end( $segments ) ) ) : '';
		if ( '' !== $slug ) {
			foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$link = get_term_link( $term );
					if ( ! is_wp_error( $link ) && self::same_url( $url, $link ) ) {
						return array(
							'type'     => 'term',
							'id'       => (int) $term->term_id,
							'taxonomy' => $taxonomy,
							'label'    => $term->name,
							'edit_url' => (string) get_edit_term_link( $term->term_id, $taxonomy ),
						);
					}
				}
			}
		}

		return new WP_Error( 'seorafi_not_found', __( 'That address is not a post, page, product or category on this WordPress site.', 'rankfixer-seo-ranker' ), array( 'status' => 404 ) );
	}

	/**
	 * A post target.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	private static function post_target( $post_id ) {
		return array(
			'type'     => 'post',
			'id'       => (int) $post_id,
			'taxonomy' => '',
			'label'    => get_the_title( $post_id ),
			'edit_url' => (string) get_edit_post_link( $post_id, 'raw' ),
			'subtype'  => get_post_type( $post_id ),
		);
	}

	/**
	 * The target the current front-end request shows, or null.
	 *
	 * @return array|null
	 */
	public static function current_target() {
		if ( is_front_page() && is_home() ) {
			return array(
				'type'     => 'home',
				'id'       => 0,
				'taxonomy' => '',
			);
		}
		if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) ) {
			return array(
				'type'     => 'post',
				'id'       => (int) wc_get_page_id( 'shop' ),
				'taxonomy' => '',
			);
		}
		if ( is_home() ) {
			$page = (int) get_option( 'page_for_posts' );
			return $page > 0 ? array(
				'type'     => 'post',
				'id'       => $page,
				'taxonomy' => '',
			) : null;
		}
		if ( is_singular() ) {
			return array(
				'type'     => 'post',
				'id'       => (int) get_queried_object_id(),
				'taxonomy' => '',
			);
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				return array(
					'type'     => 'term',
					'id'       => (int) $term->term_id,
					'taxonomy' => $term->taxonomy,
				);
			}
		}
		return null;
	}

	/**
	 * Where a field of a target is stored.
	 *
	 * @param string $field  title, description, schema, faq or alt.
	 * @param array  $target Target from resolve().
	 * @param string $sub    Schema key or image address (for schema and alt).
	 * @return array Storage descriptor (kind meta or option, with a path inside it).
	 */
	public static function storage( $field, $target, $sub = '' ) {
		if ( 'title' === $field || 'description' === $field ) {
			$seo = self::seo_plugin();
			$is_title = 'title' === $field;
			if ( 'yoast' === $seo ) {
				if ( 'post' === $target['type'] ) {
					return self::meta( 'post', $target['id'], $is_title ? '_yoast_wpseo_title' : '_yoast_wpseo_metadesc', array(), 'yoast' );
				}
				if ( 'term' === $target['type'] ) {
					return self::option( 'wpseo_taxonomy_meta', array( $target['taxonomy'], $target['id'], $is_title ? 'wpseo_title' : 'wpseo_desc' ), 'yoast' );
				}
				return self::option( 'wpseo_titles', array( $is_title ? 'title-home-wpseo' : 'metadesc-home-wpseo' ), 'yoast' );
			}
			if ( 'rankmath' === $seo ) {
				if ( 'home' === $target['type'] ) {
					return self::option( 'rank-math-options-titles', array( $is_title ? 'homepage_title' : 'homepage_description' ), 'rankmath' );
				}
				return self::meta( $target['type'], $target['id'], $is_title ? 'rank_math_title' : 'rank_math_description', array(), 'rankmath' );
			}
			if ( 'seopress' === $seo ) {
				if ( 'home' === $target['type'] ) {
					return self::option( 'seopress_titles_option_name', array( $is_title ? 'seopress_titles_home_site_title' : 'seopress_titles_home_site_desc' ), 'seopress' );
				}
				return self::meta( $target['type'], $target['id'], $is_title ? '_seopress_titles_title' : '_seopress_titles_desc', array(), 'seopress' );
			}
			return self::own( $target, $is_title ? 'title' : 'description' );
		}
		if ( 'schema' === $field ) {
			return self::own( $target, 'schema', array( $sub ) );
		}
		if ( 'alt' === $field ) {
			return self::own( $target, 'alts', array( $sub ) );
		}
		return self::own( $target, 'faq' );
	}

	/**
	 * This plugin's own field for a target.
	 *
	 * @param array  $target Target.
	 * @param string $name   Field name.
	 * @param array  $path   Path inside the field.
	 * @return array
	 */
	private static function own( $target, $name, $path = array() ) {
		if ( 'home' === $target['type'] ) {
			return self::option( self::HOME_OPTION, array_merge( array( $name ), $path ), 'plugin' );
		}
		return self::meta( $target['type'], $target['id'], '_seorafi_' . $name, $path, 'plugin' );
	}

	/**
	 * A meta storage descriptor.
	 *
	 * @param string $meta_type post or term.
	 * @param int    $id        Object ID.
	 * @param string $key       Meta key.
	 * @param array  $path      Path inside the value.
	 * @param string $owner     Who reads it (plugin, yoast, rankmath, seopress).
	 * @return array
	 */
	private static function meta( $meta_type, $id, $key, $path, $owner ) {
		return array(
			'kind'      => 'meta',
			'meta_type' => 'term' === $meta_type ? 'term' : 'post',
			'id'        => (int) $id,
			'key'       => $key,
			'path'      => array_values( $path ),
			'owner'     => $owner,
		);
	}

	/**
	 * An option storage descriptor.
	 *
	 * @param string $option Option name.
	 * @param array  $path   Path inside the option.
	 * @param string $owner  Who reads it.
	 * @return array
	 */
	private static function option( $option, $path, $owner ) {
		return array(
			'kind'   => 'option',
			'option' => $option,
			'path'   => array_values( $path ),
			'owner'  => $owner,
		);
	}

	/**
	 * Whether a descriptor is one this plugin may write (never anything else, even from a stored record).
	 *
	 * @param mixed $d Descriptor.
	 * @return bool
	 */
	public static function is_allowed( $d ) {
		if ( ! is_array( $d ) || empty( $d['kind'] ) || ! isset( $d['path'] ) || ! is_array( $d['path'] ) ) {
			return false;
		}
		if ( 'meta' === $d['kind'] ) {
			$keys = array( '_seorafi_title', '_seorafi_description', '_seorafi_schema', '_seorafi_faq', '_seorafi_alts', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description', '_seopress_titles_title', '_seopress_titles_desc' );
			return in_array( $d['key'], $keys, true ) && in_array( $d['meta_type'], array( 'post', 'term' ), true );
		}
		if ( 'option' === $d['kind'] ) {
			return in_array( $d['option'], array( self::HOME_OPTION, 'wpseo_taxonomy_meta', 'wpseo_titles', 'rank-math-options-titles', 'seopress_titles_option_name' ), true );
		}
		return false;
	}

	/**
	 * The whole meta value or option a descriptor points into.
	 *
	 * @param array $d Descriptor.
	 * @return array Whether it exists, and its value.
	 */
	private static function container( $d ) {
		if ( 'meta' === $d['kind'] ) {
			if ( ! metadata_exists( $d['meta_type'], $d['id'], $d['key'] ) ) {
				return array( false, null );
			}
			return array( true, get_metadata( $d['meta_type'], $d['id'], $d['key'], true ) );
		}
		$missing = new stdClass();
		$value   = get_option( $d['option'], $missing );
		return $value === $missing ? array( false, null ) : array( true, $value );
	}

	/**
	 * Replace (or delete) the whole meta value or option.
	 *
	 * @param array $d      Descriptor.
	 * @param bool  $exists False deletes it.
	 * @param mixed $value  New value.
	 */
	private static function put_container( $d, $exists, $value ) {
		if ( 'meta' === $d['kind'] ) {
			if ( $exists ) {
				update_metadata( $d['meta_type'], $d['id'], $d['key'], wp_slash( $value ) );
			} else {
				delete_metadata( $d['meta_type'], $d['id'], $d['key'] );
			}
			return;
		}
		if ( $exists ) {
			update_option( $d['option'], $value, self::HOME_OPTION === $d['option'] ? true : null );
		} else {
			delete_option( $d['option'] );
		}
	}

	/**
	 * Read a stored value.
	 *
	 * @param array $d Descriptor.
	 * @return array Whether it exists, and its value.
	 */
	public static function read( $d ) {
		list( $exists, $value ) = self::container( $d );
		if ( ! $exists ) {
			return array( false, null );
		}
		foreach ( $d['path'] as $step ) {
			if ( ! is_array( $value ) || ! array_key_exists( $step, $value ) ) {
				return array( false, null );
			}
			$value = $value[ $step ];
		}
		return array( true, $value );
	}

	/**
	 * Write (or delete) a stored value.
	 *
	 * @param array $d      Descriptor.
	 * @param bool  $exists False deletes it.
	 * @param mixed $value  New value.
	 */
	public static function write( $d, $exists, $value ) {
		if ( ! self::is_allowed( $d ) ) {
			return;
		}
		if ( empty( $d['path'] ) ) {
			self::put_container( $d, $exists, $value );
			return;
		}
		list( , $root ) = self::container( $d );
		if ( ! is_array( $root ) ) {
			$root = array();
		}
		$path = $d['path'];
		$last = array_pop( $path );
		$ref  = &$root;
		foreach ( $path as $step ) {
			if ( ! isset( $ref[ $step ] ) || ! is_array( $ref[ $step ] ) ) {
				$ref[ $step ] = array();
			}
			$ref = &$ref[ $step ];
		}
		if ( $exists ) {
			$ref[ $last ] = $value;
		} else {
			unset( $ref[ $last ] );
		}
		unset( $ref );
		// This plugin's own containers are removed once empty; other plugins' options are kept.
		$keep = 'plugin' !== $d['owner'] || ! empty( $root );
		self::put_container( $d, $keep, $root );
	}

	/**
	 * This plugin's own value of a field for a target (front-end output).
	 *
	 * @param array  $target Target.
	 * @param string $name   title, description, schema, faq or alts.
	 * @return mixed|null
	 */
	public static function own_value( $target, $name ) {
		list( $exists, $value ) = self::read( self::own( $target, $name ) );
		return $exists ? $value : null;
	}

	/**
	 * After a change: rebuild the SEO plugin's cache of the page and purge page caches.
	 *
	 * @param array $target Target.
	 */
	public static function refresh( $target ) {
		if ( 'yoast' === self::seo_plugin() && function_exists( 'YoastSEO' ) && class_exists( '\Yoast\WP\SEO\Repositories\Indexable_Repository' ) && class_exists( '\Yoast\WP\SEO\Builders\Indexable_Builder' ) ) {
			try {
				$type       = 'home' === $target['type'] ? 'home-page' : $target['type'];
				$repository = YoastSEO()->classes->get( '\Yoast\WP\SEO\Repositories\Indexable_Repository' );
				$builder    = YoastSEO()->classes->get( '\Yoast\WP\SEO\Builders\Indexable_Builder' );
				if ( 'home-page' === $type ) {
					$indexable = $repository->find_for_home_page( false );
					$builder->build_for_home_page( $indexable );
				} else {
					$indexable = $repository->find_by_id_and_type( $target['id'], $type, false );
					$builder->build_for_id_and_type( $target['id'], $type, $indexable );
				}
			} catch ( \Throwable $e ) {
				// Yoast rebuilds it on the next save; the stored fields are already right.
				unset( $e );
			}
		}
		if ( 'post' === $target['type'] ) {
			clean_post_cache( $target['id'] );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $target['id'] );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $target['id'] );
			}
			if ( function_exists( 'wp_cache_post_change' ) ) {
				wp_cache_post_change( $target['id'] );
			}
			do_action( 'litespeed_purge_post', $target['id'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		} elseif ( 'term' === $target['type'] ) {
			clean_term_cache( $target['id'], $target['taxonomy'] );
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		} else {
			if ( function_exists( 'rocket_clean_home' ) ) {
				rocket_clean_home();
			}
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		}
		/**
		 * Fires after SEO Rank Fixer changed a page, for other cache plugins.
		 *
		 * @param array $target The changed post, term or home page.
		 */
		do_action( 'seorafi_page_changed', $target );
	}
}
