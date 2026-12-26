<?php
/**
 * DocuKnow > Recorder screen: the switch, connection details and the extension download.
 *
 * @package DocuKnowRecorder
 */

namespace DocuKnowRecorder;

use DocuKnow\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class Screen {

	public const SLUG = 'docuknow-recorder';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 44 );
		add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) ); // @dk-rec-tab
		add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ), 13 );
		add_action( 'admin_post_docuknow_rec_save', array( self::class, 'save' ) );
		add_action( 'admin_post_docuknow_rec_download', array( self::class, 'download' ) );
	}

	/**
	 * Keep this page out of the sidebar: it is a tab inside Settings.
	 *
	 * @param array $slugs Settings tab pages.
	 */
	public static function tab_slug( $slugs ): array {
		$slugs   = (array) $slugs;
		$slugs[] = self::SLUG;
		return $slugs;
	}

	/**
	 * The Recorder tab, placed after the AI tabs (or after MCP when none is present).
	 *
	 * @param array $tabs Settings tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs  = (array) $tabs;
		$after = 'mcp';
		foreach ( array( 'ailay', 'aipro', 'ai' ) as $key ) {
			if ( isset( $tabs[ $key ] ) ) {
				$after = $key;
				break;
			}
		}
		$entry = array( __( 'Recorder', 'docuknow-recorder' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		$out   = array();
		$added = false;
		foreach ( $tabs as $key => $tab ) {
			$out[ $key ] = $tab;
			if ( $after === $key ) {
				$out['recorder'] = $entry;
				$added           = true;
			}
		}
		if ( ! $added ) {
			$out['recorder'] = $entry;
		}
		return $out;
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Recorder', 'docuknow-recorder' ), __( 'Recorder', 'docuknow-recorder' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Save the switch.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-recorder' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_rec_save' );
		Settings::save( ! empty( $_POST['enabled'] ) );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'dkrec_m' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Send the extension as a zip. Files come from the plugin's own extension folder only.
	 */
	public static function download(): void {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-recorder' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_rec_download' );
		$dir = DOCUKNOW_REC_DIR . 'extension';
		$tmp = wp_tempnam( 'docuknow-recorder-extension.zip' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'The zip could not be made.', 'docuknow-recorder' ) );
		}
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) ) {
				$zip->addFile( $file, basename( $file ) );
			}
		}
		foreach ( (array) glob( $dir . '/icons/*.png' ) as $file ) {
			$zip->addFile( $file, 'icons/' . basename( $file ) );
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="docuknow-recorder-extension.zip"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- temporary zip made above.
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary zip made above.
		exit;
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'docuknow-recorder' ) );
		}
		$msg = isset( $_GET['dkrec_m'] ) ? sanitize_key( wp_unslash( $_GET['dkrec_m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( defined( 'DOCUKNOW_URL' ) ) {
			wp_enqueue_style( 'docuknow-features', DOCUKNOW_URL . 'assets/css/features.css', array( 'docuknow-admin-ui' ), \DocuKnow\Core\Assets::ver( 'assets/css/features.css' ) );
		}
		Ui::open( __( 'Settings', 'docuknow-recorder' ) );
		echo '<div class="dkx-settings">' . Ui::nav( 'recorder' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		if ( ! Addon::licensed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use the recorder.', 'docuknow-recorder' ) . '</p></div>';
		}
		if ( 'saved' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'docuknow-recorder' ) . '</p></div>';
		}
		echo '<div class="dkx-card dkx-panel"><h2>' . esc_html__( 'Turn it on', 'docuknow-recorder' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_rec_save" />';
		wp_nonce_field( 'docuknow_rec_save' );
		echo Ui::switch_row( 'enabled', Settings::enabled(), __( 'Accept guides from the browser extension', 'docuknow-recorder' ), __( 'Guides always arrive as drafts. Only signed-in users who can edit posts may send them, with a WordPress application password.', 'docuknow-recorder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::switch_row().
		echo '<p class="dkf-actions"><button type="submit" class="dk-btn dk-btn--primary">' . esc_html__( 'Save', 'docuknow-recorder' ) . '</button></p></form></div>';

		echo '<div class="dkx-card dkx-panel"><h2>' . esc_html__( 'Set up the extension', 'docuknow-recorder' ) . '</h2><ol>';
		echo '<li>' . esc_html__( 'Download the extension and unzip it.', 'docuknow-recorder' ) . '</li>';
		echo '<li>' . esc_html__( 'In Chrome or Edge open the extensions page, turn on Developer mode, choose "Load unpacked" and pick the unzipped folder.', 'docuknow-recorder' ) . '</li>';
		echo '<li>' . wp_kses( sprintf( /* translators: %s: link to the profile page. */ __( 'Create an application password on %s and keep it for the next step.', 'docuknow-recorder' ), '<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'your profile', 'docuknow-recorder' ) . '</a>' ), array( 'a' => array( 'href' => array() ) ) ) . '</li>';
		echo '<li>' . esc_html__( 'Open the extension, paste the connection address below, your username and the application password, and press "Test connection".', 'docuknow-recorder' ) . '</li></ol>';
		echo '<p class="dkf-stack"><label class="dkx-row__label" for="dkrec-url">' . esc_html__( 'Connection address', 'docuknow-recorder' ) . '</label><input id="dkrec-url" type="text" readonly class="dkf-input code" value="' . esc_attr( esc_url_raw( rest_url( 'docuknow-recorder/v1' ) ) ) . '" onclick="this.select()" /></p>';
		if ( function_exists( 'wp_is_application_passwords_available' ) && ! wp_is_application_passwords_available() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Application passwords are not available on this site (they need HTTPS or a local site).', 'docuknow-recorder' ) . '</p></div>';
		}
		echo '<p class="dkf-actions"><a class="dk-btn dk-btn--primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=docuknow_rec_download' ), 'docuknow_rec_download' ) ) . '">' . esc_html__( 'Download the extension (zip)', 'docuknow-recorder' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Works in Chrome, Edge, Brave and other Chromium browsers. Screenshots may show private data: review each step before you send. Password fields are never recorded.', 'docuknow-recorder' ) . '</p></div>';
		echo '</div></div>';
		Ui::close();
	}
}
