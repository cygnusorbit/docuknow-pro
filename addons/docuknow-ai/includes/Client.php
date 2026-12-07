<?php
/**
 * One place that every feature uses to talk to the chosen provider. It checks the monthly limit and logs the job.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Client {

	/**
	 * The provider chosen in settings.
	 */
	public static function provider(): ?Provider {
		$want = Settings::get()['provider'];
		foreach ( Addon::providers() as $provider ) {
			if ( $provider->id() === $want ) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Run one job.
	 *
	 * @param string $task   Short name: summarize, improve, faq, categorize, chat, test.
	 * @param string $system Instructions.
	 * @param string $user   Content.
	 * @param int    $max    Longest answer.
	 * @return string|\WP_Error
	 */
	public static function ask( string $task, string $system, string $user, int $max = 800 ) {
		if ( ! Usage::allow() ) {
			return new \WP_Error( 'docuknow_ai_cap', __( 'The monthly AI limit is reached. Raise it in DocuKnow > AI.', 'docuknow-ai' ) );
		}
		$provider = self::provider();
		if ( ! $provider ) {
			return new \WP_Error( 'docuknow_ai_none', __( 'No AI provider is available.', 'docuknow-ai' ) );
		}
		$out = $provider->complete( 'TASK:' . $task . "\n" . $system, $user, $max );
		if ( ! is_wp_error( $out ) ) {
			Usage::add( $task, strlen( $system ) + strlen( $user ), $provider->id() );
		}
		return $out;
	}

	/**
	 * Plain text from post content, cut to a safe length.
	 *
	 * @param string $html  Content.
	 * @param int    $limit Characters.
	 */
	public static function plain( string $html, int $limit = 12000 ): string {
		$text = wp_strip_all_tags( strip_shortcodes( $html ), true );
		return mb_substr( trim( (string) preg_replace( '/\s+/', ' ', $text ) ), 0, $limit );
	}
}
