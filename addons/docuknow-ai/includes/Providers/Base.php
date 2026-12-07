<?php
/**
 * Shared parts of the built-in providers.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI\Providers;

use DocuKnowAI\Provider;

defined( 'ABSPATH' ) || exit;

abstract class Base implements Provider {

	/**
	 * Summarize text in a few sentences.
	 *
	 * @param string $text Plain text.
	 */
	public function summarize( string $text ): string {
		$out = $this->complete( "TASK:summarize\nSummarize the text in 2 to 3 plain sentences. Output only the summary.", $text, 300 );
		return is_wp_error( $out ) ? '' : (string) $out;
	}

	/**
	 * The instructions without the "TASK:name" line.
	 *
	 * @param string $system System text.
	 */
	protected function instructions( string $system ): string {
		return (string) preg_replace( '/^TASK:[a-z_]+\n/', '', $system );
	}

	/**
	 * POST JSON and read the JSON answer.
	 *
	 * @param string               $url     Address.
	 * @param array<string,string> $headers Headers.
	 * @param array<string,mixed>  $body    Request body.
	 * @return array<string,mixed>|\WP_Error
	 */
	protected function post( string $url, array $headers, array $body ) {
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 60,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) && isset( $data['error'] ) ) {
				$msg = is_array( $data['error'] ) ? (string) ( $data['error']['message'] ?? '' ) : (string) $data['error'];
			}
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'docuknow_ai_http', '' !== $msg ? $msg : sprintf( __( 'The AI service answered with code %d.', 'docuknow-ai' ), $code ) );
		}
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'docuknow_ai_bad', __( 'The AI service sent an answer that could not be read.', 'docuknow-ai' ) );
		}
		return $data;
	}
}
