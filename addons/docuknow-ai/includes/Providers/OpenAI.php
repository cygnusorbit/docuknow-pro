<?php
/**
 * Any OpenAI-compatible service (OpenAI, OpenRouter, a local model server), with the owner's own key.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI\Providers;

defined( 'ABSPATH' ) || exit;

final class OpenAI extends Base {

	public const DEFAULT_URL   = 'https://api.openai.com/v1';
	public const DEFAULT_MODEL = 'gpt-4o-mini';

	private string $key;
	private string $model;
	private string $url;

	/**
	 * @param string $key   API key (can be empty for a local server).
	 * @param string $model Model name, empty for the default.
	 * @param string $url   Base address, empty for OpenAI.
	 */
	public function __construct( string $key, string $model, string $url ) {
		$this->key   = $key;
		$this->model = '' !== $model ? $model : self::DEFAULT_MODEL;
		$this->url   = rtrim( '' !== $url ? $url : self::DEFAULT_URL, '/' );
	}

	public function id(): string {
		return 'openai';
	}

	public function label(): string {
		return __( 'OpenAI-compatible (OpenAI, OpenRouter, local)', 'docuknow-ai' );
	}

	/**
	 * Send the request.
	 *
	 * @param string $system     Instructions.
	 * @param string $user       Content.
	 * @param int    $max_tokens Longest answer.
	 * @return string|\WP_Error
	 */
	public function complete( string $system, string $user, int $max_tokens = 800 ) {
		$headers = array( 'content-type' => 'application/json' );
		if ( '' !== $this->key ) {
			$headers['authorization'] = 'Bearer ' . $this->key;
		} elseif ( self::DEFAULT_URL === $this->url ) {
			return new \WP_Error( 'docuknow_ai_nokey', __( 'Add your API key in DocuKnow > AI.', 'docuknow-ai' ) );
		}
		$data = $this->post(
			$this->url . '/chat/completions',
			$headers,
			array(
				'model'      => $this->model,
				'max_tokens' => $max_tokens,
				'messages'   => array(
					array(
						'role'    => 'system',
						'content' => $this->instructions( $system ),
					),
					array(
						'role'    => 'user',
						'content' => $user,
					),
				),
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$text = (string) ( $data['choices'][0]['message']['content'] ?? '' );
		return '' !== trim( $text ) ? trim( $text ) : new \WP_Error( 'docuknow_ai_empty', __( 'The AI service sent no text.', 'docuknow-ai' ) );
	}
}
