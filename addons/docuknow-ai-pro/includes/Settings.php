<?php
/**
 * Settings of the Pro layer. One option, sanitized on save.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'docuknow_aipro';

	/**
	 * Stored settings with defaults.
	 *
	 * @return array{save_chats:int,retention:int,lead_on:int,support_url:string,notify:string,related_on:int,trans_on:int}
	 */
	public static function get(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'save_chats'  => empty( $s['save_chats'] ) ? 0 : 1,
			'retention'   => isset( $s['retention'] ) ? max( 1, min( 730, (int) $s['retention'] ) ) : 90,
			'lead_on'     => empty( $s['lead_on'] ) ? 0 : 1,
			'support_url' => isset( $s['support_url'] ) ? esc_url_raw( (string) $s['support_url'], array( 'http', 'https', 'mailto' ) ) : '',
			'notify'      => isset( $s['notify'] ) && is_email( (string) $s['notify'] ) ? (string) $s['notify'] : '',
			'related_on'  => isset( $s['related_on'] ) && empty( $s['related_on'] ) ? 0 : 1,
			'trans_on'    => isset( $s['trans_on'] ) && empty( $s['trans_on'] ) ? 0 : 1,
		);
	}

	/**
	 * Save from the form.
	 *
	 * @param array<string,mixed> $in Unslashed form data.
	 */
	public static function save_chat( array $in ): void {
		$old = self::get();
		self::save( array_merge( $in, array( 'related_on' => $old['related_on'], 'trans_on' => $old['trans_on'], 'keep_chat' => 0 ) ) );
	}

	public static function save( array $in ): void {
		// keep_chat: the form did not show the chatbot settings, so send the stored ones back through.
		if ( ! empty( $in['keep_chat'] ) ) {
			$in = array_merge( $in, array_intersect_key( self::get(), array_flip( array( 'save_chats', 'retention', 'lead_on', 'support_url', 'notify' ) ) ) );
		}
		update_option(
			self::OPTION,
			array(
				'save_chats'  => empty( $in['save_chats'] ) ? 0 : 1,
				'retention'   => isset( $in['retention'] ) ? max( 1, min( 730, (int) $in['retention'] ) ) : 90,
				'lead_on'     => empty( $in['lead_on'] ) ? 0 : 1,
				'support_url' => isset( $in['support_url'] ) ? esc_url_raw( trim( (string) $in['support_url'] ), array( 'http', 'https', 'mailto' ) ) : '',
				'notify'      => isset( $in['notify'] ) && is_email( trim( (string) $in['notify'] ) ) ? sanitize_email( trim( (string) $in['notify'] ) ) : '',
				'related_on'  => empty( $in['related_on'] ) ? 0 : 1,
				'trans_on'    => empty( $in['trans_on'] ) ? 0 : 1,
			),
			false
		);
	}
}
