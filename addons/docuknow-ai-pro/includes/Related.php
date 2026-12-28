<?php
/**
 * AI related docs. For each doc the AI picks up to 3 related docs from the same site. The picks are cached in post
 * meta and shown under the doc. Rebuild from DocuKnow > AI Pro.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

use DocuKnowAI\Client;

defined( 'ABSPATH' ) || exit;

final class Related {

	public const NONCE = 'docuknow_aipro_related';
	public const META  = 'dkaip_related';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_ajax_docuknow_aipro_rel_list', array( self::class, 'list_docs' ) );
		add_action( 'wp_ajax_docuknow_aipro_rel_build', array( self::class, 'build_ajax' ) );
	}

	/**
	 * Common checks.
	 */
	private static function guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! Addon::licensed() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'docuknow-ai-pro' ) ), 403 );
		}
	}

	/**
	 * Query args for docs that may be shown or sent to the AI: published and not internal.
	 *
	 * @param array $extra Extra args.
	 * @return array
	 */
	public static function args( array $extra = array() ): array {
		return array_merge(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 40,
				'no_found_rows'  => true,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin job.
					'relation' => 'OR',
					array(
						'key'     => 'docuknow_internal',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'docuknow_internal',
						'value'   => '1',
						'compare' => '!=',
					),
				),
			),
			$extra
		);
	}

	/**
	 * Published docs, with a flag for those with no picks yet.
	 */
	public static function list_docs(): void {
		self::guard();
		$posts = get_posts( self::args( array( 'posts_per_page' => 200 ) ) );
		$todo  = array();
		foreach ( $posts as $post ) {
			if ( '' === (string) get_post_meta( $post->ID, self::META, true ) ) {
				$todo[] = array(
					'id'    => (int) $post->ID,
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
				);
			}
		}
		wp_send_json_success(
			array(
				'docs'  => $todo,
				'total' => count( $posts ),
			)
		);
	}

	/**
	 * Build the picks for one doc.
	 */
	public static function build_ajax(): void {
		self::guard();
		$id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$res = self::build( $id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 502 );
		}
		wp_send_json_success( array( 'count' => count( $res ) ) );
	}

	/**
	 * Ask the AI for related docs and keep the answer.
	 *
	 * @param int $id Doc id.
	 * @return int[]|\WP_Error
	 */
	public static function build( int $id ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'docuknow_doc' !== $post->post_type ) {
			return new \WP_Error( 'docuknow_aipro_doc', __( 'That doc could not be found.', 'docuknow-ai-pro' ) );
		}
		$cats  = wp_get_object_terms( $id, 'docuknow_doc_cat', array( 'fields' => 'ids' ) );
		$list  = array();
		if ( is_array( $cats ) && $cats ) {
			$list = get_posts(
				self::args(
					array(
						'post__not_in' => array( $id ),
						'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small admin job.
							array(
								'taxonomy' => 'docuknow_doc_cat',
								'terms'    => $cats,
							),
						),
					)
				)
			);
		}
		$other = get_posts( self::args( array( 'post__not_in' => array( $id ) ) ) );
		$seen  = array();
		$cand  = array();
		foreach ( array_merge( $list, $other ) as $c ) {
			if ( ! isset( $seen[ $c->ID ] ) && count( $cand ) < 40 ) {
				$seen[ $c->ID ] = true;
				$cand[]         = $c;
			}
		}
		if ( ! $cand ) {
			update_post_meta( $id, self::META, wp_json_encode( array() ) );
			return array();
		}
		$titles = array();
		foreach ( $cand as $c ) {
			$titles[] = '- ' . wp_strip_all_tags( get_the_title( $c ) );
		}
		$system = 'You link documentation pages. Pick up to 3 pages from the list that a reader of the given page would most likely want next. Answer only with a JSON array of titles written exactly as in the list.';
		$user   = 'Page: ' . wp_strip_all_tags( $post->post_title ) . "\nText: " . Client::plain( $post->post_content, 1500 ) . "\n\nList:\n" . implode( "\n", $titles );
		$out    = Client::ask( 'related', $system, $user, 200 );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$ids = array();
		if ( preg_match( '/\[.*\]/s', (string) $out, $m ) ) {
			$data = json_decode( $m[0], true );
			foreach ( is_array( $data ) ? $data : array() as $title ) {
				foreach ( $cand as $c ) {
					if ( is_string( $title ) && 0 === strcasecmp( trim( $title ), wp_strip_all_tags( get_the_title( $c ) ) ) ) {
						$ids[] = (int) $c->ID;
					}
				}
			}
		}
		$ids = array_slice( array_values( array_unique( $ids ) ), 0, 3 );
		update_post_meta( $id, self::META, wp_json_encode( $ids ) );
		return $ids;
	}

	/**
	 * Picks for a doc that can be shown now.
	 *
	 * @param int $id Doc id.
	 * @return \WP_Post[]
	 */
	public static function picks( int $id ): array {
		$ids = json_decode( (string) get_post_meta( $id, self::META, true ), true );
		if ( ! is_array( $ids ) || ! $ids ) {
			return array();
		}
		$posts = get_posts( self::args( array( 'post__in' => array_map( 'intval', $ids ), 'orderby' => 'post__in', 'posts_per_page' => 3 ) ) );
		return $posts;
	}
}
