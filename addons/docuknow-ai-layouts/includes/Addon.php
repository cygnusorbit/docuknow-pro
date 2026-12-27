<?php
/**
 * Registers the add-on with DocuKnow. It needs DocuKnow AI and an active Pro license.
 *
 * @package DocuKnowAILayouts
 */

namespace DocuKnowAILayouts;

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
				'id'       => 'ai_layouts',
				'name'     => 'DocuKnow AI Layouts',
				'api'      => 1,
				'min_core' => '1.0.0',
				'file'     => DOCUKNOW_AILAY_FILE,
				'init'     => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Whether the needed parts are there.
	 */
	public static function ready(): bool {
		return class_exists( '\DocuKnowAI\Client' ) && class_exists( '\DocuKnowPro\UserPacks' );
	}

	/**
	 * Whether the Pro license allows saving packs.
	 */
	public static function licensed(): bool {
		return self::ready() && \DocuKnowPro\UserPacks::allowed();
	}

	/**
	 * Start the add-on.
	 */
	public static function init(): void {
		// P347: without DocuKnow Pro this add-on stays silent.
		if ( ! class_exists( '\DocuKnowPro\License' ) ) {
			return;
		}
		if ( ! self::ready() ) {
			add_action( 'admin_notices', array( self::class, 'notice' ) );
			return;
		}
		Screen::init();
		do_action( 'docuknow_ailay_loaded' );
	}

	/**
	 * Tell the owner what is missing.
	 */
	public static function notice(): void {
		// P343: nothing to say while DocuKnow Pro is off.
		if ( class_exists( '\\DocuKnowPro\\UserPacks' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'DocuKnow AI Layouts needs the DocuKnow AI add-on. Please install and activate it.', 'docuknow-ai-layouts' ) . '</p></div>';
		}
	}
}
