<?php
/**
 * Registers the add-on with DocuKnow.
 *
 * @package DocuKnowRecorder
 */

namespace DocuKnowRecorder;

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
				'id'       => 'recorder',
				'name'     => 'DocuKnow Recorder',
				'api'      => 1,
				'min_core' => '1.0.0',
				'file'     => DOCUKNOW_REC_FILE,
				'init'     => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Whether the Pro license allows the recorder now.
	 */
	public static function licensed(): bool {
		$ok = class_exists( '\DocuKnowPro\License' ) && \DocuKnowPro\License::is_active();
		return (bool) apply_filters( 'docuknow_recorder_licensed', $ok );
	}

	/**
	 * Start the add-on.
	 */
	public static function init(): void {
		// P347: without DocuKnow Pro this add-on stays silent.
		if ( ! class_exists( '\DocuKnowPro\License' ) ) {
			return;
		}
		Api::init();
		Screen::init();
	}
}
