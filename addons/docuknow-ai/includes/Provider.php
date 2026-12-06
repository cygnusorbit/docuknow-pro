<?php
/**
 * What an AI provider must offer. Implementations (OpenAI, Anthropic, a local model) live in their own
 * classes and are added through the 'docuknow_ai_providers' filter. Nothing here makes a request.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

interface Provider {

	/**
	 * Short id, a-z and digits.
	 */
	public function id(): string;

	/**
	 * Label for the settings screen.
	 */
	public function label(): string;

	/**
	 * Summarize text. Return an empty string when the provider cannot.
	 *
	 * @param string $text Plain text.
	 */
	public function summarize( string $text ): string;
}
