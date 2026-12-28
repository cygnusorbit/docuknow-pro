<?php
/**
 * Content intelligence: finds topics visitors ask about that no doc covers (unanswered chat questions and searches
 * with no result), and drafts a starter doc for a topic on request. Nothing is published.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

use DocuKnowAI\Client;

defined( 'ABSPATH' ) || exit;

final class Intel {

	public const NONCE = 'docuknow_aipro_intel';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_ajax_docuknow_aipro_topics', array( self::class, 'topics' ) );
		add_action( 'wp_ajax_docuknow_aipro_draft', array( self::class, 'draft' ) );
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
	 * Questions and searches that found nothing.
	 *
	 * @return string[]
	 */
	public static function gaps(): array {
		$out = array();
		foreach ( Store::unanswered( 20 ) as $row ) {
			$out[] = $row['question'];
		}
		if ( class_exists( '\DocuKnowPro\Analytics' ) ) {
			foreach ( \DocuKnowPro\Analytics::top_searches( 20, true ) as $row ) {
				$out[] = (string) $row['q'];
			}
		}
		return array_slice( array_values( array_unique( array_filter( $out ) ) ), 0, 30 );
	}

	/**
	 * Suggest missing topics.
	 */
	public static function topics(): void {
		self::guard();
		$gaps = self::gaps();
		if ( ! $gaps ) {
			wp_send_json_error( array( 'message' => __( 'No unanswered questions or empty searches yet.', 'docuknow-ai-pro' ) ) );
		}
		$system = 'You help a documentation team. The lines are questions and searches from visitors that the docs could not answer. Group them into at most 8 missing topics. Answer only with JSON: [{"title":"short doc title","why":"one short reason"}].';
		$out    = Client::ask( 'topics', $system, "Questions:\n- " . implode( "\n- ", $gaps ), 800 );
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
		}
		$list = array();
		if ( preg_match( '/\[.*\]/s', (string) $out, $m ) ) {
			$data = json_decode( $m[0], true );
			foreach ( is_array( $data ) ? $data : array() as $row ) {
				if ( is_array( $row ) && ! empty( $row['title'] ) ) {
					$list[] = array(
						'title' => mb_substr( sanitize_text_field( (string) $row['title'] ), 0, 120 ),
						'why'   => mb_substr( sanitize_text_field( (string) ( $row['why'] ?? '' ) ), 0, 160 ),
					);
				}
			}
		}
		wp_send_json_success( array( 'topics' => array_slice( $list, 0, 8 ) ) );
	}

	/**
	 * Create a draft doc with a starter outline for a topic.
	 */
	public static function draft(): void {
		self::guard();
		$title = isset( $_POST['title'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ) ), 0, 120 ) : '';
		if ( '' === $title ) {
			wp_send_json_error( array( 'message' => __( 'Missing title.', 'docuknow-ai-pro' ) ), 400 );
		}
		$out = Client::ask( 'outline', 'You write for a documentation site. Give a short outline for a doc with this title: 4 to 7 section headings, one per line, no numbers, no extra text.', $title, 300 );
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
		}
		$html = '';
		foreach ( preg_split( '/\r?\n/', trim( (string) $out ) ) as $line ) {
			$line = trim( sanitize_text_field( (string) preg_replace( '/^[\s\-\*\d\.\)#]+/', '', $line ) ) );
			if ( '' !== $line ) {
				$html .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $line ) . "</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p></p>\n<!-- /wp:paragraph -->\n\n";
			}
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'docuknow_doc',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => $html,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 500 );
		}
		wp_send_json_success( array( 'edit' => esc_url_raw( (string) get_edit_post_link( $id, 'raw' ) ) ) );
	}
}
