<?php
/**
 * Puts this plugin's own fields on the page, server-side, so Google and Bing see them:
 * the title and meta description (only when no supported SEO plugin holds them), the JSON-LD
 * blocks, the FAQ block under the content, and image alt text.
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end output.
 */
class SEORAFI_Output {

	/**
	 * Target of the current request (false until looked up).
	 *
	 * @var array|null|false
	 */
	private static $target = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 999 );
		add_filter( 'aioseo_title', array( __CLASS__, 'aioseo_title' ), 999 );
		add_filter( 'aioseo_description', array( __CLASS__, 'aioseo_description' ), 999 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'attachment_alt' ), 20 );
	}

	/**
	 * The current page's target.
	 *
	 * @return array|null
	 */
	private static function target() {
		if ( false === self::$target ) {
			self::$target = did_action( 'wp' ) ? SEORAFI_Store::current_target() : null;
		}
		return self::$target;
	}

	/**
	 * A non-empty string of this plugin's own field for the current page, or an empty string.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	private static function own_text( $name ) {
		$target = self::target();
		if ( ! $target ) {
			return '';
		}
		$value = SEORAFI_Store::own_value( $target, $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * The document title.
	 *
	 * @param string $title Title so far.
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( '' !== SEORAFI_Store::seo_plugin() ) {
			return $title;
		}
		$own = self::own_text( 'title' );
		return '' !== $own ? $own : $title;
	}

	/**
	 * All in One SEO's title.
	 *
	 * @param string $title Title so far.
	 * @return string
	 */
	public static function aioseo_title( $title ) {
		$own = self::own_text( 'title' );
		return '' !== $own ? $own : $title;
	}

	/**
	 * All in One SEO's description.
	 *
	 * @param string $description Description so far.
	 * @return string
	 */
	public static function aioseo_description( $description ) {
		$own = self::own_text( 'description' );
		return '' !== $own ? $own : $description;
	}

	/**
	 * Meta description and JSON-LD in the head.
	 */
	public static function head() {
		$target = self::target();
		if ( ! $target ) {
			return;
		}
		if ( '' === SEORAFI_Store::seo_plugin() ) {
			$description = self::own_text( 'description' );
			if ( '' !== $description ) {
				echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
			}
		}
		$blocks = SEORAFI_Store::own_value( $target, 'schema' );
		if ( is_array( $blocks ) ) {
			foreach ( $blocks as $json ) {
				$data = is_string( $json ) ? json_decode( $json, true ) : null;
				if ( is_array( $data ) ) {
					// JSON_HEX_TAG turns < and > into < and >, so the data cannot end the script element.
					echo '<script type="application/ld+json" class="seo-rank-fixer-schema">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n";
				}
			}
		}
	}

	/**
	 * Alt text and the FAQ block in the main content of a post, page or product.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content( $content ) {
		$target = self::target();
		if ( ! $target || 'post' !== $target['type'] || ! is_singular() || ! in_the_loop() || ! is_main_query() || get_the_ID() !== $target['id'] ) {
			return $content;
		}

		$alts = self::alt_map( $target );
		if ( $alts && class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$tags = new WP_HTML_Tag_Processor( $content );
			while ( $tags->next_tag( 'img' ) ) {
				$key = self::src_key( (string) $tags->get_attribute( 'src' ) );
				if ( isset( $alts[ $key ] ) ) {
					$tags->set_attribute( 'alt', $alts[ $key ] );
				}
			}
			$content = $tags->get_updated_html();
		}

		$faq = SEORAFI_Store::own_value( $target, 'faq' );
		if ( is_array( $faq ) && ! empty( $faq['items'] ) && is_array( $faq['items'] ) ) {
			$html = '<section class="seo-rank-fixer-faq">';
			if ( ! empty( $faq['heading'] ) ) {
				$html .= '<h2>' . esc_html( $faq['heading'] ) . '</h2>';
			}
			foreach ( $faq['items'] as $item ) {
				if ( empty( $item['question'] ) || empty( $item['answer'] ) ) {
					continue;
				}
				$html .= '<h3>' . esc_html( $item['question'] ) . '</h3>';
				$html .= '<p>' . nl2br( esc_html( $item['answer'] ) ) . '</p>';
			}
			$html    .= '</section>';
			$content .= $html;
		}
		return $content;
	}

	/**
	 * Alt text on images WordPress prints itself (featured images, galleries).
	 *
	 * @param array $attr Image attributes.
	 * @return array
	 */
	public static function attachment_alt( $attr ) {
		$target = self::target();
		if ( ! $target || 'post' !== $target['type'] || empty( $attr['src'] ) ) {
			return $attr;
		}
		$alts = self::alt_map( $target );
		$key  = self::src_key( (string) $attr['src'] );
		if ( isset( $alts[ $key ] ) ) {
			$attr['alt'] = $alts[ $key ];
		}
		return $attr;
	}

	/**
	 * The page's alt text overrides, keyed by src_key().
	 *
	 * @param array $target Target.
	 * @return array
	 */
	private static function alt_map( $target ) {
		$stored = SEORAFI_Store::own_value( $target, 'alts' );
		$map    = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $src => $alt ) {
				if ( is_string( $alt ) && '' !== $alt ) {
					$map[ self::src_key( (string) $src ) ] = $alt;
				}
			}
		}
		return $map;
	}

	/**
	 * An image address for matching: no scheme, query or fragment, lower-case host.
	 *
	 * @param string $src Image address.
	 * @return string
	 */
	public static function src_key( $src ) {
		$src   = html_entity_decode( trim( $src ), ENT_QUOTES );
		$parts = wp_parse_url( $src );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return '';
		}
		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return $host . $parts['path'];
	}
}
