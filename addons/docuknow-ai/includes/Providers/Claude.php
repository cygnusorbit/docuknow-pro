<?php
/**
 * Anthropic Claude through the Messages API, with the site owner's own key.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI\Providers;

defined( 'ABSPATH' ) || exit;

final class Claude extends Base {

	public const DEFAULT_MODEL = 'claude-sonnet-5-5';

	private string $key;
	private string $model;

	/**
	 * @param string $key   API key.
	 * @param string $model Model name, empty for the default.
	 */
	public function __construct( string $key, string $model ) {
		$this->key   = $key;
		$this->model = '' !== $model ? $model : self::DEFAULT_MODEL;
	}

	public function id(): string {
		return 'claude';
	}

	public function label(): string {
		return 'Claude (Anthropic)';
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
		if ( '' === $this->key ) {
			return new \WP_Error( 'docuknow_ai_nokey', __( 'Add your Claude API key in DocuKnow > AI.', 'docuknow-ai' ) );
		}
		$data = $this->post(
			'https://api.anthropic.com/v1/messages',
			array(
				'content-type'      => 'application/json',
				'x-api-key'         => $this->key,
				'anthropic-version' => '2023-06-01',
			),
			array(
				'model'      => $this->model,
				'max_tokens' => $max_tokens,
				'system'     => $this->instructions( $system ),
				'messages'   => array(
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
		$text = '';
		foreach ( (array) ( $data['content'] ?? array() ) as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) ) {
				$text .= (string) ( $block['text'] ?? '' );
			}
		}
		return '' !== trim( $text ) ? trim( $text ) : new \WP_Error( 'docuknow_ai_empty', __( 'The AI service sent no text.', 'docuknow-ai' ) );
	}
}
