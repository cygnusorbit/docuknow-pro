<?php
/**
 * Doc translation. A box in the doc editor translates the doc into a new draft in another language. The draft keeps
 * the categories and points back to the original. The translation is always a draft for a person to review.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

use DocuKnowAI\Client;

defined( 'ABSPATH' ) || exit;

final class Translate {

	public const NONCE = 'docuknow_aipro_translate';
	public const OF    = 'dkaip_translation_of';
	public const LANG  = 'dkaip_lang';

	/**
	 * Languages offered.
	 *
	 * @return string[]
	 */
	public static function languages(): array {
		return array( 'Spanish', 'French', 'German', 'Italian', 'Portuguese', 'Dutch', 'Russian', 'Polish', 'Turkish', 'Arabic', 'Hindi', 'Thai', 'Vietnamese', 'Indonesian', 'Japanese', 'Korean', 'Chinese (Simplified)', 'Chinese (Traditional)' );
	}

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( self::class, 'box' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_docuknow_aipro_translate', array( self::class, 'ajax' ) );
	}

	/**
	 * Meta box on docs.
	 */
	public static function box(): void {
		if ( Settings::get()['trans_on'] ) {
			add_meta_box( 'docuknow-aipro-translate', __( 'AI translation', 'docuknow-ai-pro' ), array( self::class, 'render' ), 'docuknow_doc', 'side', 'default' );
		}
	}

	/**
	 * Meta box body.
	 *
	 * @param \WP_Post $post Doc.
	 */
	public static function render( $post ): void {
		echo '<div class="dkaip-translate"><p><select class="widefat" data-dkaip-lang>';
		foreach ( self::languages() as $lang ) {
			echo '<option value="' . esc_attr( $lang ) . '">' . esc_html( $lang ) . '</option>';
		}
		echo '</select></p><p><button type="button" class="button" data-dkaip-go>' . esc_html__( 'Translate to a new draft', 'docuknow-ai-pro' ) . '</button></p><p class="description" data-dkaip-status role="status"></p>';
		$done = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'       => self::OF, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small list.
				'meta_value'     => (string) $post->ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 20,
			)
		);
		if ( $done ) {
			echo '<p><strong>' . esc_html__( 'Translations', 'docuknow-ai-pro' ) . '</strong></p><ul>';
			foreach ( $done as $t ) {
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $t->ID, 'raw' ) ) . '">' . esc_html( (string) get_post_meta( $t->ID, self::LANG, true ) ) . '</a> (' . esc_html( $t->post_status ) . ')</li>';
			}
			echo '</ul>';
		}
		echo '<p class="description">' . esc_html__( 'Sends the saved text of this doc to your AI provider. Save the doc first. Review the draft before publishing.', 'docuknow-ai-pro' ) . '</p></div>';
	}

	/**
	 * Script on the doc editor.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'docuknow_doc' !== $screen->post_type || ! Settings::get()['trans_on'] ) {
			return;
		}
		wp_enqueue_script( 'docuknow-aipro-translate', DOCUKNOW_AIPRO_URL . 'assets/js/translate.js', array(), DOCUKNOW_AIPRO_VERSION, true );
		wp_localize_script(
			'docuknow-aipro-translate',
			'dkAiTrans',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'working' => __( 'Translating...', 'docuknow-ai-pro' ),
				'open'    => __( 'Open the draft', 'docuknow-ai-pro' ),
			)
		);
	}

	/**
	 * Translate text in chunks that keep the HTML.
	 *
	 * @param string $html Content.
	 * @param string $lang Language name.
	 * @return string|\WP_Error
	 */
	public static function html( string $html, string $lang ) {
		$system = 'You translate documentation into ' . $lang . '. Translate only the visible text. Keep every HTML tag, attribute, HTML comment, URL, code block, shortcode and number exactly as it is. Output only the translated HTML.';
		$chunks = array();
		$cur    = '';
		foreach ( preg_split( '/(\r?\n){2,}/', $html ) as $part ) {
			if ( '' !== $cur && strlen( $cur ) + strlen( $part ) > 5000 ) {
				$chunks[] = $cur;
				$cur      = '';
			}
			$cur .= ( '' === $cur ? '' : "\n\n" ) . $part;
		}
		if ( '' !== $cur ) {
			$chunks[] = $cur;
		}
		if ( count( $chunks ) > 8 ) {
			return new \WP_Error( 'docuknow_aipro_long', __( 'This doc is too long to translate in one go. Split it first.', 'docuknow-ai-pro' ) );
		}
		$out = '';
		foreach ( $chunks as $chunk ) {
			$res = Client::ask( 'translate', $system, 'Language: ' . $lang . "\n\n" . $chunk, 4000 );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$out .= ( '' === $out ? '' : "\n\n" ) . $res;
		}
		return $out;
	}

	/**
	 * Make the translated draft.
	 */
	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'docuknow_doc' !== $post->post_type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'publish_posts' ) || ! Addon::licensed() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'docuknow-ai-pro' ) ), 403 );
		}
		if ( ! in_array( $lang, self::languages(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a language.', 'docuknow-ai-pro' ) ), 400 );
		}
		$title = Client::ask( 'translate', 'You translate documentation titles into ' . $lang . '. Output only the translated title on one line.', 'Language: ' . $lang . "\n\n" . wp_strip_all_tags( $post->post_title ), 100 );
		if ( is_wp_error( $title ) ) {
			wp_send_json_error( array( 'message' => $title->get_error_message() ), 502 );
		}
		$body = self::html( (string) $post->post_content, $lang );
		if ( is_wp_error( $body ) ) {
			wp_send_json_error( array( 'message' => $body->get_error_message() ), 502 );
		}
		$new = wp_insert_post(
			array(
				'post_type'    => 'docuknow_doc',
				'post_status'  => 'draft',
				'post_title'   => mb_substr( sanitize_text_field( (string) preg_replace( '/^\(Test translation\)\s*/', '', (string) $title ) ), 0, 200 ),
				'post_content' => wp_kses_post( $body ),
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			wp_send_json_error( array( 'message' => $new->get_error_message() ), 500 );
		}
		foreach ( get_object_taxonomies( 'docuknow_doc' ) as $tax ) {
			$terms = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && $terms ) {
				wp_set_object_terms( $new, array_map( 'intval', $terms ), $tax );
			}
		}
		update_post_meta( $new, self::OF, $id );
		update_post_meta( $new, self::LANG, $lang );
		wp_send_json_success( array( 'edit' => esc_url_raw( (string) get_edit_post_link( $new, 'raw' ) ) ) );
	}
}
