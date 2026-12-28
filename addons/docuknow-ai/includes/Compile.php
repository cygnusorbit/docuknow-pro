<?php
/**
 * Compile helper for imported docs: suggest a category for docs that have none, one click to accept.
 * The text of one doc at a time goes to the provider when the owner presses "Find suggestions".
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Compile {

	public const NONCE = 'docuknow_ai_compile';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_ajax_docuknow_ai_list', array( self::class, 'list_docs' ) );
		add_action( 'wp_ajax_docuknow_ai_suggest', array( self::class, 'suggest' ) );
		add_action( 'wp_ajax_docuknow_ai_apply', array( self::class, 'apply' ) );
		add_action( 'wp_ajax_docuknow_ai_test', array( self::class, 'test' ) );
	}

	/**
	 * Common checks.
	 */
	private static function guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'docuknow-ai' ) ), 403 );
		}
	}

	/**
	 * Names of the existing categories.
	 *
	 * @return string[]
	 */
	private static function categories(): array {
		$cats = get_terms(
			array(
				'taxonomy'   => 'docuknow_doc_cat',
				'hide_empty' => false,
				'fields'     => 'names',
			)
		);
		return is_wp_error( $cats ) ? array() : array_values( array_map( 'strval', $cats ) );
	}

	/**
	 * Docs without a category (up to 10) and the names of the existing categories.
	 */
	public static function list_docs(): void {
		self::guard();
		$cats = self::categories();
		if ( ! $cats ) {
			wp_send_json_error( array( 'message' => __( 'Create at least one category first.', 'docuknow-ai' ) ) );
		}
		$ids  = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => array( 'publish', 'draft', 'pending' ),
				'posts_per_page' => 10,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small admin-only list.
					array(
						'taxonomy' => 'docuknow_doc_cat',
						'operator' => 'NOT EXISTS',
					),
				),
			)
		);
		$docs = array();
		foreach ( $ids as $id ) {
			$docs[] = array(
				'id'    => (int) $id,
				'title' => wp_strip_all_tags( get_the_title( $id ) ),
			);
		}
		wp_send_json_success(
			array(
				'docs' => $docs,
				'cats' => $cats,
			)
		);
	}

	/**
	 * Ask the provider for the best category of one doc.
	 */
	public static function suggest(): void {
		self::guard();
		$id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$cats = self::categories();
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'docuknow_doc' !== $post->post_type || ! $cats ) {
			wp_send_json_error( array( 'message' => __( 'That doc could not be found.', 'docuknow-ai' ) ), 404 );
		}
		$system = 'You sort documentation pages. Pick the single best category for the page from the list. Answer only with JSON like {"category":"Name"} using a name exactly as written in the list, or {"category":""} when none fits.';
		$user   = 'Categories: ' . implode( ', ', $cats ) . "\n\nTitle: " . wp_strip_all_tags( $post->post_title ) . "\nText: " . Client::plain( $post->post_content, 3000 );
		$out    = Client::ask( 'categorize', $system, $user, 100 );
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
		}
		wp_send_json_success( array( 'category' => self::match( (string) $out, $cats ) ) );
	}

	/**
	 * Find the category name in the answer, only accepting names that exist.
	 *
	 * @param string   $answer Provider answer.
	 * @param string[] $cats   Existing names.
	 */
	public static function match( string $answer, array $cats ): string {
		if ( preg_match( '/\{.*\}/s', $answer, $m ) ) {
			$data = json_decode( $m[0], true );
			$name = is_array( $data ) ? trim( (string) ( $data['category'] ?? '' ) ) : '';
			foreach ( $cats as $cat ) {
				if ( '' !== $name && 0 === strcasecmp( (string) $cat, $name ) ) {
					return (string) $cat;
				}
			}
		}
		return '';
	}

	/**
	 * Put the doc in the accepted category.
	 */
	public static function apply(): void {
		self::guard();
		$id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$name = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		$term = get_term_by( 'name', $name, 'docuknow_doc_cat' );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! $term || 'docuknow_doc' !== get_post_type( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That could not be saved.', 'docuknow-ai' ) ), 400 );
		}
		wp_set_object_terms( $id, array( (int) $term->term_id ), 'docuknow_doc_cat', false );
		wp_send_json_success();
	}

	/**
	 * Test button on the settings screen.
	 */
	public static function test(): void {
		self::guard();
		$out = Client::ask( 'test', 'Reply with the single word OK.', 'Say OK.', 20 );
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
		}
		wp_send_json_success( array( 'text' => wp_strip_all_tags( $out ) ) );
	}
}
