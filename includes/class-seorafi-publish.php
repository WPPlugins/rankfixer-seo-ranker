<?php
/**
 * Publishes an article written by SEO Rank Fixer's AI writer as a WordPress post (a draft or
 * live), and moves it to the trash again on Undo. Only posts this plugin created can be trashed:
 * they carry the article's id in the _seorafi_article_id post meta.
 *
 * The post content is cleaned with wp_kses_post (the HTML a post may hold), the other fields are
 * plain text. The SEO title and meta description go into the active SEO plugin's fields, the same
 * way a fix does (see SEORAFI_Store::storage()).
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Article posts.
 */
class SEORAFI_Publish {

	/** Post meta that marks a post this plugin created, holding SEO Rank Fixer's article id. */
	const META = '_seorafi_article_id';

	/** The largest article body accepted, in bytes. */
	const MAX_CONTENT = 400000;

	/**
	 * Create a post from an article.
	 *
	 * @param array $body Request body: article_id, title, content, excerpt, slug, status, seo_title, seo_description.
	 * @return array|WP_Error Post id, link, edit link and status.
	 */
	public static function publish( $body ) {
		$article_id = isset( $body['article_id'] ) ? strtolower( (string) $body['article_id'] ) : '';
		if ( 1 !== preg_match( '/^[0-9a-f-]{36}$/', $article_id ) ) {
			return self::invalid( __( 'No article id was sent.', 'rankfixer-seo-ranker' ) );
		}
		$status = isset( $body['status'] ) ? (string) $body['status'] : '';
		if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
			return self::invalid( __( 'The post status must be draft or publish.', 'rankfixer-seo-ranker' ) );
		}
		$title = isset( $body['title'] ) ? self::clip( sanitize_text_field( (string) $body['title'] ), 300 ) : '';
		if ( '' === $title ) {
			return self::invalid( __( 'The article has no title.', 'rankfixer-seo-ranker' ) );
		}
		$raw = isset( $body['content'] ) ? (string) $body['content'] : '';
		if ( strlen( $raw ) > self::MAX_CONTENT ) {
			return self::invalid( __( 'The article is too long.', 'rankfixer-seo-ranker' ) );
		}
		$content = trim( wp_kses_post( $raw ) );
		if ( '' === $content ) {
			return self::invalid( __( 'The article has no text.', 'rankfixer-seo-ranker' ) );
		}
		$excerpt         = isset( $body['excerpt'] ) ? self::clip( sanitize_textarea_field( (string) $body['excerpt'] ), 1000 ) : '';
		$slug            = isset( $body['slug'] ) ? sanitize_title( (string) $body['slug'] ) : '';
		$seo_title       = isset( $body['seo_title'] ) ? self::clip( sanitize_text_field( (string) $body['seo_title'] ), 300 ) : '';
		$seo_description = isset( $body['seo_description'] ) ? self::clip( trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $body['seo_description'] ) ) ), 1000 ) : '';

		// The same article sent again (a retry after a lost answer) gets the post made the first time.
		$existing = self::find( $article_id );
		if ( $existing ) {
			$out            = self::answer( $existing );
			$out['already'] = true;
			return $out;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'post',
					'post_status'  => $status,
					'post_title'   => $title,
					'post_content' => $content,
					'post_excerpt' => $excerpt,
					'post_name'    => $slug,
					'post_author'  => self::author(),
					'meta_input'   => array( self::META => $article_id ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return new WP_Error( 'seorafi_publish_failed', __( 'WordPress could not save the post.', 'rankfixer-seo-ranker' ), array( 'status' => 500 ) );
		}

		$target = array(
			'type'     => 'post',
			'id'       => (int) $post_id,
			'taxonomy' => '',
		);
		if ( '' !== $seo_title ) {
			SEORAFI_Store::write( SEORAFI_Store::storage( 'title', $target ), true, $seo_title );
		}
		if ( '' !== $seo_description ) {
			SEORAFI_Store::write( SEORAFI_Store::storage( 'description', $target ), true, $seo_description );
		}
		SEORAFI_Store::refresh( $target );

		$out            = self::answer( get_post( $post_id ) );
		$out['already'] = false;
		return $out;
	}

	/**
	 * Move a post this plugin created to the trash.
	 *
	 * @param array $body Request body: post_id and article_id.
	 * @return array|WP_Error
	 */
	public static function unpublish( $body ) {
		$post_id    = isset( $body['post_id'] ) ? absint( $body['post_id'] ) : 0;
		$article_id = isset( $body['article_id'] ) ? strtolower( (string) $body['article_id'] ) : '';
		if ( ! $post_id || 1 !== preg_match( '/^[0-9a-f-]{36}$/', $article_id ) ) {
			return self::invalid( __( 'No post id was sent.', 'rankfixer-seo-ranker' ) );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'ok'      => true,
				'already' => true,
			);
		}
		if ( get_post_meta( $post_id, self::META, true ) !== $article_id ) {
			return new WP_Error( 'seorafi_not_ours', __( 'That post was not created by SEO Rank Fixer, so it was left as it is.', 'rankfixer-seo-ranker' ), array( 'status' => 403 ) );
		}
		if ( 'trash' === $post->post_status ) {
			return array(
				'ok'      => true,
				'already' => true,
			);
		}
		if ( ! wp_trash_post( $post_id ) ) {
			return new WP_Error( 'seorafi_publish_failed', __( 'WordPress could not move the post to the trash.', 'rankfixer-seo-ranker' ), array( 'status' => 500 ) );
		}
		SEORAFI_Store::refresh(
			array(
				'type'     => 'post',
				'id'       => $post_id,
				'taxonomy' => '',
			)
		);
		return array(
			'ok'      => true,
			'already' => false,
		);
	}

	/**
	 * The post made for an article earlier (not in the trash), or null.
	 *
	 * @param string $article_id Article id.
	 * @return WP_Post|null
	 */
	private static function find( $article_id ) {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $article_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'numberposts'      => 1,
			)
		);
		return $posts ? $posts[0] : null;
	}

	/**
	 * Who the post is by: the first administrator (requests are signed, not made by a logged-in user).
	 *
	 * @return int
	 */
	private static function author() {
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * The post as sent back to SEO Rank Fixer.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function answer( $post ) {
		$live = 'publish' === $post->post_status;
		return array(
			'ok'       => true,
			'id'       => (int) $post->ID,
			'status'   => $live ? 'publish' : 'draft',
			'link'     => $live ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
			'edit_url' => admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' ),
		);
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

	/**
	 * Cut a string to a number of characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function clip( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
