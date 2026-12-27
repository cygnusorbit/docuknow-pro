<?php
/**
 * Import from a website, images of imported docs and Markdown export: one Settings tab each, under Import / Export.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class ImportExportScreens {

	public const WEB      = 'docuknow-web-import';
	public const IMAGES   = 'docuknow-import-images';
	public const MARKDOWN = 'docuknow-md-export';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 42 );
			add_filter( 'docuknow_settings_tabs', array( self::class, 'tabs' ) );
			add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slugs' ) );
			add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		}
	}

	/**
	 * Screens: tab key => array( page slug, title ).
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function screens(): array {
		return array(
			'webimport' => array( self::WEB, __( 'Import from a website', 'docuknow-pro' ) ),
			'imgimport' => array( self::IMAGES, __( 'Images of imported docs', 'docuknow-pro' ) ),
			'mdexport'  => array( self::MARKDOWN, __( 'Markdown export', 'docuknow-pro' ) ),
		);
	}

	/**
	 * Menu entries.
	 */
	public static function menu(): void {
		foreach ( self::screens() as $screen ) {
			add_submenu_page( 'docuknow', $screen[1], $screen[1], 'manage_options', $screen[0], array( self::class, 'render' ) );
		}
	}

	/**
	 * Settings tabs.
	 *
	 * @param array $tabs Tabs.
	 */
	public static function tabs( $tabs ): array {
		$tabs = (array) $tabs;
		foreach ( self::screens() as $key => $screen ) {
			// Short names, so the Pro badge stays on the same line in the narrow tab list.
			$short        = array(
				'webimport' => __( 'Web import', 'docuknow-pro' ),
				'imgimport' => __( 'Import images', 'docuknow-pro' ),
				'mdexport'  => __( 'Markdown', 'docuknow-pro' ),
			);
			$tabs[ $key ] = array( $short[ $key ], admin_url( 'admin.php?page=' . $screen[0] ), false );
		}
		return $tabs;
	}

	/**
	 * Keep the screens out of the sidebar.
	 *
	 * @param array $slugs Page slugs.
	 */
	public static function tab_slugs( $slugs ): array {
		return array_merge( (array) $slugs, array_column( self::screens(), 0 ) );
	}

	/**
	 * The Pro tools card styles are scoped to that screen's body class. Cards moved off it keep them.
	 *
	 * @param string $classes Admin body classes.
	 */
	public static function body_class( $classes ) {
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$moved = array_merge( array_column( self::screens(), 0 ), array( AddonsScreen::SLUG, UserPacks::SLUG, LicenseScreen::SLUG ) );
		return in_array( $page, $moved, true ) ? $classes . ' docuknow_page_' . Tools::SLUG : $classes;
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
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$key  = 'webimport';
		foreach ( self::screens() as $id => $screen ) {
			if ( $screen[0] === $page ) {
				$key = $id;
			}
		}
		$active = License::is_active();
		$ui     = class_exists( '\DocuKnow\Core\Admin\Ui' );
		if ( $ui ) {
			\DocuKnow\Core\Admin\Ui::open( __( 'Settings', 'docuknow' ) );
			echo '<div class="dkx-settings">' . \DocuKnow\Core\Admin\Ui::nav( $key ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		} else {
			echo '<div class="wrap dk-admin">';
		}
		if ( ! $active ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use these tools.', 'docuknow-pro' ) . '</p></div>';
		}
		self::notices();
		if ( 'imgimport' === $key ) {
			self::images_card( $active );
		} elseif ( 'mdexport' === $key ) {
			self::markdown_card( $active );
		} else {
			self::web_card( $active );
		}
		echo '</div>';
		if ( $ui ) {
			echo '</div>';
			\DocuKnow\Core\Admin\Ui::close();
		}
	}

	/**
	 * Result message after an action.
	 */
	private static function notices(): void {
		$msg = isset( $_GET['dkp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dkp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only message.
		$n   = isset( $_GET['dkp_n'] ) ? absint( wp_unslash( $_GET['dkp_n'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'imported' === $msg ) {
			$blocked = isset( $_GET['dkp_blocked'] ) ? absint( wp_unslash( $_GET['dkp_blocked'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only message.
			$failed  = isset( $_GET['dkp_failed'] ) ? absint( wp_unslash( $_GET['dkp_failed'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %d: number of docs. */
			$text = sprintf( _n( '%d draft doc created.', '%d draft documentations created.', $n, 'docuknow-pro' ), $n );
			if ( $blocked ) {
				/* translators: %d: number of addresses. */
				$text .= ' ' . sprintf( _n( '%d address was skipped because the site\'s robots.txt does not allow it.', '%d addresses were skipped because the site\'s robots.txt does not allow it.', $blocked, 'docuknow-pro' ), $blocked );
			}
			if ( $failed ) {
				/* translators: %d: number of addresses. */
				$text .= ' ' . sprintf( _n( '%d address could not be read (no page, no text, or the page needs JavaScript to show its text). Try the content selector.', '%d addresses could not be read (no page, no text, or the page needs JavaScript to show its text). Try the content selector.', $failed, 'docuknow-pro' ), $failed );
			}
			echo '<div class="notice ' . ( $n ? 'notice-success' : 'notice-warning' ) . '"><p>' . esc_html( $text ) . '</p></div>';
		} elseif ( 'localized' === $msg ) {
			/* translators: 1: images copied, 2: images that failed. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( '%1$d images copied to the Media Library, %2$d could not be copied.', 'docuknow-pro' ), $n, isset( $_GET['dkp_failed'] ) ? absint( wp_unslash( $_GET['dkp_failed'] ) ) : 0 ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( 'noconfirm' === $msg ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Nothing was imported. Switch on "I own this content or have permission to copy it" first.', 'docuknow-pro' ) . '</p></div>';
		} elseif ( 'nozip' === $msg ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'This server has no zip support.', 'docuknow-pro' ) . '</p></div>';
		}
	}

	/**
	 * Import from a website.
	 */
	private static function web_card( bool $active ): void {
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Import from a website', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One address per line, up to 20. Each page becomes a draft doc. Only import content you have the right to copy.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_import" />';
		wp_nonce_field( 'docuknow_pro_import' );
		echo '<p><select name="importer">';
		foreach ( Tools::importers() as $id => $imp ) {
			echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( (string) ( $imp['label'] ?? $id ) ) . '</option>';
		}
		echo '</select></p><p><textarea class="large-text code" rows="5" name="urls" placeholder="https://example.com/docs/page"></textarea></p>';
		echo '<p><label>' . esc_html__( 'Content selector (optional)', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="selector" placeholder="#content or .article-body" autocomplete="off" /></label><br /><span class="description">' . esc_html__( 'Leave empty to find the article automatically. Use it only when the guess picks the wrong part of the page.', 'docuknow-pro' ) . '</span></p>';
		echo '<label class="dk dk-switch-row" data-dk-scheme="light"><input type="checkbox" class="dk-switch" role="switch" name="confirm" value="1" /> <span class="dk-switch-row__label">' . esc_html__( 'I own this content or have permission to copy it', 'docuknow-pro' ) . '</span></label>';
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Import', 'docuknow-pro' ) . '</button></p></form></div>';
	}

	/**
	 * Images of imported docs.
	 */
	private static function images_card( bool $active ): void {
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Images of imported docs', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'New imports copy their images into your Media Library automatically. Use this for docs imported earlier that still load images from the original site.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_localize" />';
		wp_nonce_field( 'docuknow_pro_localize' );
		echo '<p><button type="submit" class="button" id="dkp-localize"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Copy images to Media Library', 'docuknow-pro' ) . '</button></p></form></div>';
	}

	/**
	 * Markdown export.
	 */
	private static function markdown_card( bool $active ): void {
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Markdown export', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Download all documentations as Markdown files with front matter, ready to commit to a Git repository. To pull Markdown from GitHub into docs, use Settings, Integrations, Git sync.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_markdown" />';
		wp_nonce_field( 'docuknow_pro_markdown' );
		echo '<p><button type="submit" class="button"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Download Markdown zip', 'docuknow-pro' ) . '</button></p></form></div>';
	}
}
