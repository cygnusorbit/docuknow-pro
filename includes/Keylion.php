<?php
/**
 * KeyLion license link: registers the bundled KeyLion SDK for DocuKnow Pro and answers "is this key valid?".
 *
 * The link stays off until the store address, the product id and the store's public key are set in
 * includes/keylion-config.php (constants in wp-config.php and the 'docuknow_pro_keylion_config' filter can override). Nothing is sent to the store before the customer enters a key.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Keylion {

	/**
	 * Clean a raw config. Returns an empty array when anything needed is missing, so the link stays off.
	 *
	 * @param array<string,mixed> $in Raw values: store_url, product_id, public_key.
	 * @return array{store_url:string,product_id:int,public_key:string}|array{}
	 */
	public static function config_from( array $in ): array {
		$store = isset( $in['store_url'] ) ? trim( (string) $in['store_url'] ) : '';
		$pid   = isset( $in['product_id'] ) ? (int) $in['product_id'] : 0;
		$key   = isset( $in['public_key'] ) ? trim( (string) $in['public_key'] ) : '';
		if ( 0 !== strpos( $store, 'https://' ) && 0 !== strpos( $store, 'http://' ) ) {
			return array();
		}
		if ( $pid < 1 || '' === $key ) {
			return array();
		}
		return array(
			'store_url'  => rtrim( $store, '/' ),
			'product_id' => $pid,
			'public_key' => $key,
		);
	}

	/**
	 * Config from constants, then the filter.
	 *
	 * @return array{store_url:string,product_id:int,public_key:string}|array{}
	 */
	public static function config(): array {
		$file = DOCUKNOW_PRO_DIR . 'includes/keylion-config.php';
		$raw  = is_readable( $file ) ? include $file : array();
		$raw  = is_array( $raw ) ? $raw : array();
		foreach ( array( 'store_url' => 'DOCUKNOW_PRO_STORE_URL', 'product_id' => 'DOCUKNOW_PRO_PRODUCT_ID', 'public_key' => 'DOCUKNOW_PRO_PUBLIC_KEY' ) as $field => $constant ) {
			if ( defined( $constant ) ) {
				$raw[ $field ] = constant( $constant );
			}
		}
		$raw = apply_filters( 'docuknow_pro_keylion_config', $raw );
		return self::config_from( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Whether the store link is set up.
	 */
	public static function configured(): bool {
		return array() !== self::config();
	}

	/**
	 * Register the SDK client. Runs on plugins_loaded.
	 */
	public static function boot(): void {
		$config = self::config();
		if ( array() === $config || ! function_exists( 'docuknowpro_keylion_sdk_register' ) ) {
			return;
		}
		docuknowpro_keylion_sdk_register(
			$config + array(
				'file'    => DOCUKNOW_PRO_FILE,
				'version' => DOCUKNOW_PRO_VERSION,
				'name'    => 'DocuKnow Pro',
				'menu'    => 'options-general.php',
				'return_url' => admin_url( 'admin.php?page=docuknow-license' ),
			)
		);
	}

	/**
	 * The SDK client for Pro, or null when the link is off. Add-ons and the Add-ons screen use this.
	 *
	 * @return \DocuKnowPro_KeyLion_SDK_Client|null
	 */
	public static function client() {
		return function_exists( 'docuknowpro_keylion_sdk' ) ? docuknowpro_keylion_sdk( plugin_basename( DOCUKNOW_PRO_FILE ) ) : null;
	}

	/**
	 * Name of an SDK admin-post action (activate or deactivate) for this plugin.
	 *
	 * @param string $name activate or deactivate.
	 */
	public static function action_name( string $name ): string {
		return 'keylion_sdk_' . $name . '_' . md5( plugin_basename( DOCUKNOW_PRO_FILE ) );
	}

	/**
	 * True while the key is active (the SDK allows a short grace period when the store cannot be reached).
	 */
	public static function is_valid(): bool {
		$client = self::client();
		return $client ? (bool) $client->is_valid() : false;
	}
}
