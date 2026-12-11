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
		}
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
		echo '<nav class="dkp-jump" aria-label="' . esc_attr__( 'Integrations', 'docuknow-pro' ) . '" style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px">';
		foreach ( array( 'api' => __( 'API Docs', 'docuknow-pro' ), 'git' => __( 'Git sync', 'docuknow-pro' ), 'helpdesk' => __( 'Help desk import', 'docuknow-pro' ), 'instant' => __( 'Instant Answer', 'docuknow-pro' ) ) as $id => $label ) {
			echo '<a class="button" href="#' . esc_attr( $id ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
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
