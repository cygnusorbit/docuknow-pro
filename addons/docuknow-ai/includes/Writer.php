<?php
/**
 * Writer tools in the doc editor: summarize, improve writing, FAQ builder.
 * The text of the doc is sent to the chosen provider only when the editor presses the button.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Writer {

	public const NONCE = 'docuknow_ai_write';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( self::class, 'box' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_docuknow_ai_write', array( self::class, 'ajax' ) );
	}

	/**
	 * Meta box on docs.
	 */
	public static function box(): void {
		add_meta_box( 'docuknow-ai-writer', __( 'DocuKnow AI writer', 'docuknow-ai' ), array( self::class, 'render' ), 'docuknow_doc', 'side', 'default' );
	}

	/**
	 * Meta box body.
	 */
	public static function render(): void {
		echo '<div class="dkai-writer">';
		echo '<p><select class="widefat" data-dkai-task><option value="summarize">' . esc_html__( 'Summarize', 'docuknow-ai' ) . '</option><option value="improve">' . esc_html__( 'Improve writing', 'docuknow-ai' ) . '</option><option value="faq">' . esc_html__( 'Build FAQ', 'docuknow-ai' ) . '</option></select></p>';
		echo '<p><button type="button" class="button" data-dkai-run>' . esc_html__( 'Run on this doc', 'docuknow-ai' ) . '</button></p>';
		echo '<p data-dkai-status class="description" role="status"></p>';
		echo '<textarea class="widefat" rows="8" data-dkai-out hidden></textarea>';
		echo '<p data-dkai-after hidden><button type="button" class="button" data-dkai-insert>' . esc_html__( 'Add to the doc', 'docuknow-ai' ) . '</button> <button type="button" class="button" data-dkai-copy>' . esc_html__( 'Copy', 'docuknow-ai' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Sends the text of this doc to your AI provider. Review the result before you use it.', 'docuknow-ai' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Script on the doc editor.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'docuknow_doc' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'docuknow-ai-writer', DOCUKNOW_AI_URL . 'assets/js/writer.js', array(), DOCUKNOW_AI_VERSION, true );
		wp_localize_script(
			'docuknow-ai-writer',
			'dkAiWriter',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'working' => __( 'Working...', 'docuknow-ai' ),
				'empty'   => __( 'Write some text first.', 'docuknow-ai' ),
				'copied'  => __( 'Copied.', 'docuknow-ai' ),
			)
		);
	}

	/**
	 * Instructions per task.
	 *
	 * @param string $task Task name.
	 */
	public static function prompt( string $task ): string {
		$prompts = array(
			'summarize' => 'You write for a documentation site. Summarize the text in 2 to 3 plain sentences. Output only the summary.',
			'improve'   => 'You edit documentation. Improve clarity and fix grammar and spelling. Keep the meaning, the facts and the order. Output only the improved text as plain paragraphs.',
			'faq'       => 'You write for a documentation site. Write 4 short questions readers would ask about this text, each followed by a short answer taken from the text. Use the format "Q: ..." then "A: ..." on the next line.',
		);
		return $prompts[ $task ] ?? '';
	}

	/**
	 * Run a writer job.
	 */
	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $id ? ! current_user_can( 'edit_post', $id ) : ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'docuknow-ai' ) ), 403 );
		}
		$task   = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$prompt = self::prompt( $task );
		$text   = isset( $_POST['text'] ) ? Client::plain( (string) wp_unslash( $_POST['text'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tags are stripped in Client::plain().
		if ( '' === $prompt || '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'Write some text first.', 'docuknow-ai' ) ), 400 );
		}
		$out = Client::ask( $task, $prompt, $text, 'improve' === $task ? 3000 : 800 );
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
		}
		wp_send_json_success( array( 'text' => $out ) );
	}
}
