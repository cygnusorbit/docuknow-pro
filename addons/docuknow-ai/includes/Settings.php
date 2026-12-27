<?php
/**
 * Add-on settings. One option. The API key is stored encrypted with a key made from the site salts, so a copy of
 * the database alone does not reveal it, and it is never printed back into a page.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'docuknow_ai';

	/**
	 * Stored settings with defaults. The key is returned in plain text; use only to call the provider.
	 *
	 * @return array{provider:string,model:string,base_url:string,key:string,chat_on:int,cap:int,hide_internal:int}
	 */
	public static function get(): array {
		$s        = get_option( self::OPTION, array() );
		$s        = is_array( $s ) ? $s : array();
		$provider = isset( $s['provider'] ) ? (string) $s['provider'] : 'mock';
		return array(
			'provider'      => in_array( $provider, array( 'mock', 'claude', 'openai' ), true ) ? $provider : 'mock',
			'model'         => isset( $s['model'] ) ? sanitize_text_field( (string) $s['model'] ) : '',
			'base_url'      => isset( $s['base_url'] ) ? (string) $s['base_url'] : '',
			'key'           => self::decrypt( isset( $s['key'] ) ? (string) $s['key'] : '' ),
			'chat_on'       => empty( $s['chat_on'] ) ? 0 : 1,
			'cap'           => isset( $s['cap'] ) ? max( 0, (int) $s['cap'] ) : 500,
			'hide_internal' => isset( $s['hide_internal'] ) && empty( $s['hide_internal'] ) ? 0 : 1,
		);
	}

	/**
	 * Whether a key is stored (the key itself is never shown).
	 */
	public static function has_key(): bool {
		return '' !== self::get()['key'];
	}

	/**
	 * Accept a base address: https, or http only for this computer.
	 *
	 * @param mixed $url Submitted address.
	 */
	public static function clean_url( $url ): string {
		$url = is_string( $url ) ? esc_url_raw( trim( $url ), array( 'http', 'https' ) ) : '';
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) ? (string) ( $parts['host'] ?? '' ) : '';
		$https = is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' );
		$local = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) || '.localhost' === substr( $host, -10 );
		return ( $https || $local ) && '' !== $host ? $url : '';
	}

	/**
	 * Save from the settings form. A blank key field keeps the stored key.
	 *
	 * @param array<string,mixed> $in Unslashed form data.
	 */
	public static function save_chat( array $in ): void {
		$s                  = get_option( self::OPTION, array() );
		$s                  = is_array( $s ) ? $s : array();
		$s['chat_on']       = empty( $in['chat_on'] ) ? 0 : 1;
		$s['hide_internal'] = empty( $in['hide_internal'] ) ? 0 : 1;
		update_option( self::OPTION, $s, false );
	}

	public static function save( array $in ): void {
		$old      = get_option( self::OPTION, array() );
		$old      = is_array( $old ) ? $old : array();
		$provider = isset( $in['provider'] ) ? (string) $in['provider'] : 'mock';
		$new      = array(
			'provider'      => in_array( $provider, array( 'mock', 'claude', 'openai' ), true ) ? $provider : 'mock',
			'model'         => isset( $in['model'] ) ? sanitize_text_field( (string) $in['model'] ) : '',
			'base_url'      => self::clean_url( $in['base_url'] ?? '' ),
			// keep_chat: the form did not show the chatbot switches, so leave them as they are.
			'chat_on'       => ! empty( $in['keep_chat'] ) ? self::get()['chat_on'] : ( empty( $in['chat_on'] ) ? 0 : 1 ),
			'hide_internal' => ! empty( $in['keep_chat'] ) ? self::get()['hide_internal'] : ( empty( $in['hide_internal'] ) ? 0 : 1 ),
			'cap'           => isset( $in['cap'] ) ? max( 0, min( 100000, (int) $in['cap'] ) ) : 500,
			'key'           => isset( $old['key'] ) ? (string) $old['key'] : '',
		);
		$typed    = isset( $in['key'] ) ? trim( (string) $in['key'] ) : '';
		if ( ! empty( $in['remove_key'] ) ) {
			$new['key'] = '';
		} elseif ( '' !== $typed ) {
			$new['key'] = self::encrypt( (string) preg_replace( '/[^\x21-\x7e]/', '', $typed ) );
		}
		update_option( self::OPTION, $new, false );
	}

	/**
	 * Encrypt with the site salts (libsodium). Without libsodium the key is only obscured.
	 *
	 * @param string $plain Key.
	 */
	private static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 'enc:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::box_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- storing binary, not obfuscation.
		}
		return 'b64:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- only used when libsodium is missing.
	}

	/**
	 * Read a stored key.
	 *
	 * @param string $stored Stored value.
	 */
	private static function decrypt( string $stored ): string {
		if ( 0 === strpos( $stored, 'enc:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::box_key() );
			return false === $plain ? '' : (string) $plain;
		}
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			$plain = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return false === $plain ? '' : $plain;
		}
		return '';
	}

	/**
	 * 32 byte key from the site salts.
	 */
	private static function box_key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . 'docuknow-ai', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
