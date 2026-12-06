<?php
/**
 * Registers the add-on with DocuKnow. Core refuses and deactivates it with a notice if versions do not match.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Addon {

	/**
	 * Hook registration. Safe before core has loaded.
	 */
	public static function hooks(): void {
		add_action( 'docuknow_register_modules', array( self::class, 'register' ) );
	}

	/**
	 * Add to the core module registry.
	 */
	public static function register(): void {
		\DocuKnow\Core\Modules::register(
			array(
				'id'       => 'ai',
				'name'     => 'DocuKnow AI',
				'api'      => 1,
				'min_core' => '1.0.0',
				'file'     => DOCUKNOW_AI_FILE,
				'init'     => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Start the add-on.
	 */
	public static function init(): void {
		do_action( 'docuknow_ai_loaded' );
	}

	/**
	 * Providers registered by other plugins.
	 *
	 * @return Provider[]
	 */
	public static function providers(): array {
		$list = apply_filters( 'docuknow_ai_providers', array() );
		return array_values(
			array_filter(
				is_array( $list ) ? $list : array(),
				static function ( $item ): bool {
					return $item instanceof Provider;
				}
			)
		);
	}
}
