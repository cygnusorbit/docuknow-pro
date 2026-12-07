<?php
/**
 * What an AI provider must offer. Built-in providers (Claude, OpenAI-compatible, a mock for testing) live in
 * includes/Providers. Other plugins add more through the 'docuknow_ai_providers' filter.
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
	 * Send one request. The system text starts with a line "TASK:name" that names the job.
	 *
	 * @param string $system     Instructions.
	 * @param string $user       Content to work on.
	 * @param int    $max_tokens Longest answer wanted.
	 * @return string|\WP_Error
	 */
	public function complete( string $system, string $user, int $max_tokens = 800 );

	/**
	 * Summarize text. Return an empty string when the provider cannot.
	 *
	 * @param string $text Plain text.
	 */
	public function summarize( string $text ): string;
}
