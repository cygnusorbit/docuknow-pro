<?php
/**
 * Registers the add-on with DocuKnow and starts the features. It needs DocuKnow AI and an active Pro license.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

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
				'id'       => 'ai_pro',
				'name'     => 'DocuKnow AI Pro',
				'api'      => 1,
				'min_core' => '1.0.0',
				'file'     => DOCUKNOW_AIPRO_FILE,
				'init'     => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Whether DocuKnow AI is there.
	 */
	public static function has_ai(): bool {
		return class_exists( '\DocuKnowAI\Client' );
	}

	/**
	 * Whether the Pro license allows these features now.
	 */
	public static function licensed(): bool {
		$ok = class_exists( '\DocuKnowPro\License' ) && \DocuKnowPro\License::is_active();
		return (bool) apply_filters( 'docuknow_aipro_licensed', $ok );
	}

	/**
	 * Start the add-on.
	 */
	public static function init(): void {
		// P347: without DocuKnow Pro this add-on stays silent.
		if ( ! class_exists( '\DocuKnowPro\License' ) ) {
			return;
		}
		if ( ! self::has_ai() ) {
			add_action( 'admin_notices', array( self::class, 'notice' ) );
			return;
		}
		Store::init();
		Chatx::init();
		Intel::init();
		Related::init();
		Translate::init();
		Frontend::init();
		Screen::init();
		do_action( 'docuknow_aipro_loaded' );
	}

	/**
	 * Tell the owner when DocuKnow AI is missing.
	 */
	public static function notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'DocuKnow AI Pro needs the DocuKnow AI add-on. Please install and activate it.', 'docuknow-ai-pro' ) . '</p></div>';
		}
	}
}
