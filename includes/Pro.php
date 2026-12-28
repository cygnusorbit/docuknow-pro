<?php
/**
 * DocuKnow Pro: plugs into the core registration API. Core refuses and deactivates this plugin
 * with an admin notice if the API version or core version does not match.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Pro {

	/**
	 * Register hooks. Safe to run before core has loaded.
	 */
	public static function hooks(): void {
		add_action( 'plugins_loaded', array( Keylion::class, 'boot' ), 5 );
		add_action( 'admin_notices', array( self::class, 'missing_core_notice' ) );
		add_action( 'docuknow_register_modules', array( self::class, 'register_module' ) );
		add_action( 'docuknow_register_packs', array( self::class, 'register_packs' ) );
		add_action( 'docuknow_register_templates', array( self::class, 'register_templates' ) );
		add_filter( 'docuknow_is_pro', array( self::class, 'is_pro' ) );
	}

	/**
	 * Tell the owner when core is missing.
	 */
	public static function missing_core_notice(): void {
		if ( defined( 'DOCUKNOW_VERSION' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'DocuKnow Pro needs the free DocuKnow plugin. Please install and activate it.', 'docuknow-pro' ) . '</p></div>';
	}

	/**
	 * Add Pro to the core module registry, with the minimum core version it needs.
	 */
	public static function register_module(): void {
		\DocuKnow\Core\Modules::register(
			array(
				'id'       => 'pro',
				'name'     => 'DocuKnow Pro',
				'api'      => 1,
				'min_core' => '1.0.0',
				'file'     => DOCUKNOW_PRO_FILE,
				'init'     => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Start the Pro features.
	 */
	public static function init(): void {
		Settings::init();
		Internal::init();
		Report::init();
		UserPacks::init();
		Analytics::init();
		AnalyticsScreen::init();
		Access::init();
		LinkHealth::init();
		Insights::init();
		Tools::init();
		McpWrite::init();
		LicenseScreen::init();
		AddonsScreen::init();
		ImportExportScreens::init();
		IntegrationsScreen::init();
		Addons::init();
		do_action( 'docuknow_pro_loaded' );
	}

	/**
	 * Add the Pro template packs.
	 */
	public static function register_packs(): void {
		if ( ! License::is_active() ) {
			return;
		}
		\DocuKnow\Core\Packs::register_tree( DOCUKNOW_PRO_DIR . 'templates/pro', 'pro' );
		UserPacks::register();
	}

	/**
	 * Four extra ready-made layouts per module for the Templates page.
	 */
	public static function register_templates(): void {
		if ( ! License::is_active() ) {
			return;
		}
		\DocuKnow\Core\Layout\Library::register_tree( DOCUKNOW_PRO_DIR . 'templates/layouts', plugins_url( 'templates/layouts', DOCUKNOW_PRO_DIR . 'docuknow-pro.php' ), 'pro' );
	}

	/**
	 * Turn Pro on in core when the license is valid.
	 *
	 * @param bool $is_pro Current value.
	 */
	public static function is_pro( $is_pro ): bool {
		return $is_pro || License::is_active();
	}
}
