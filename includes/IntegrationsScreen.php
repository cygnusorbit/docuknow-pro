<?php
/**
 * Pro Integrations screen: API Docs, Git sync, help desk import and Instant Answer, as one Settings tab.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class IntegrationsScreen {

	public const SLUG = 'docuknow-pro-integrations';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		ApiDocs::init();
		GitSync::init();
		HelpDeskImport::init();
		InstantAnswer::init();
		if ( is_admin() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 41 );
			add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'styles' ) );
		}
	}

	/**
	 * Card and field styles from core.
	 *
	 * @param string $hook Admin page.
	 */
	public static function styles( $hook ): void {
		if ( 'docuknow_page_' . self::SLUG !== $hook || ! defined( 'DOCUKNOW_URL' ) ) {
			return;
		}
		wp_enqueue_style( 'docuknow-features', DOCUKNOW_URL . 'assets/css/features.css', array( 'docuknow-admin-ui' ), \DocuKnow\Core\Assets::ver( 'assets/css/features.css' ) );
		wp_enqueue_script( 'docuknow-pro-integrations-tabs', plugins_url( 'assets/integrations.js', __DIR__ ), array(), DOCUKNOW_PRO_VERSION, true );
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Integrations', 'docuknow-pro' ), __( 'Integrations', 'docuknow-pro' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Settings tab.
	 *
	 * @param array $tabs Tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs                 = (array) $tabs;
		$tabs['integrations'] = array( __( 'Integrations', 'docuknow-pro' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		return $tabs;
	}

	/**
	 * Page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( '\DocuKnow\Core\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue();
		}
		$active = License::is_active();
		$ui     = class_exists( '\DocuKnow\Core\Admin\Ui' );
		if ( $ui ) {
			\DocuKnow\Core\Admin\Ui::open( __( 'Settings', 'docuknow' ) );
			echo '<div class="dkx-settings">' . \DocuKnow\Core\Admin\Ui::nav( 'integrations' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		} else {
			echo '<div class="wrap dk-admin"><h1>' . esc_html__( 'Integrations', 'docuknow-pro' ) . '</h1>';
		}
		ImportHelper::print_notice();
		if ( ! $active ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use these tools.', 'docuknow-pro' ) . '</p></div>';
		}
		echo '<div class="dkx-seg" role="tablist" aria-label="' . esc_attr__( 'Integrations', 'docuknow-pro' ) . '" data-dkp-tabs style="flex-wrap:wrap;margin:0" hidden>';
		foreach ( array( 'api' => __( 'API Docs', 'docuknow-pro' ), 'git' => __( 'Git sync', 'docuknow-pro' ), 'helpdesk' => __( 'Help desk import', 'docuknow-pro' ), 'instant' => __( 'Instant Answer', 'docuknow-pro' ) ) as $id => $label ) {
			echo '<button type="button" role="tab" data-dkp-tab="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</button>';
		}
		echo '</div>';
		ApiDocs::render( $active );
		GitSync::render( $active );
		HelpDeskImport::render( $active );
		InstantAnswer::render( $active );
		if ( $ui ) {
			echo '</div></div>';
			\DocuKnow\Core\Admin\Ui::close();
		} else {
			echo '</div>';
		}
	}
}
