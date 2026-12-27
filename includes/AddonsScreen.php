<?php
/**
 * Add-ons screen: its own Settings tab, listed under Pro tools.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class AddonsScreen {

	public const SLUG = 'docuknow-addons';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 41 );
			add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ) );
			add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) );
		}
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Add-ons', 'docuknow-pro' ), __( 'Add-ons', 'docuknow-pro' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Settings tab.
	 *
	 * @param array $tabs Tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs           = (array) $tabs;
		$tabs['addons'] = array( __( 'Add-ons', 'docuknow-pro' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		return $tabs;
	}

	/**
	 * Keep the screen out of the sidebar, like the other Settings tabs.
	 *
	 * @param array $slugs Page slugs.
	 */
	public static function tab_slug( $slugs ): array {
		$slugs   = (array) $slugs;
		$slugs[] = self::SLUG;
		return $slugs;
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
		$ui = class_exists( '\DocuKnow\Core\Admin\Ui' );
		if ( $ui ) {
			\DocuKnow\Core\Admin\Ui::open( __( 'Settings', 'docuknow' ) );
			echo '<div class="dkx-settings">' . \DocuKnow\Core\Admin\Ui::nav( 'addons' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
			self::card();
			echo '</div></div>';
			\DocuKnow\Core\Admin\Ui::close();
		} else {
			echo '<div class="wrap dk-admin">';
			self::card();
			echo '</div>';
		}
	}

	/**
	 * Print the card.
	 */
	private static function card(): void {
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Add-ons', 'docuknow-pro' ) . '</h2>';
		$flash = Addons::take_flash();
		if ( $flash ) {
			echo '<div class="notice notice-' . esc_attr( 'success' === $flash[0] ? 'success' : 'error' ) . ' inline"><p>' . esc_html( $flash[1] ) . '</p></div>';
		}
		if ( ! Keylion::is_valid() ) {
			echo '<p class="description">' . esc_html__( 'Activate your license to install the add-ons that come with it.', 'docuknow-pro' ) . '</p></div>';
			return;
		}
		$list = Addons::fetch();
		if ( is_wp_error( $list ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $list->get_error_message() ) . '</p></div>';
			self::refresh_button();
			echo '</div>';
			return;
		}
		if ( ! $list ) {
			echo '<p class="description">' . esc_html__( 'No add-ons are available for your license yet.', 'docuknow-pro' ) . '</p>';
			self::refresh_button();
			echo '</div>';
			return;
		}
		$installed = Addons::installed();
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Add-on', 'docuknow-pro' ) . '</th><th>' . esc_html__( 'Available', 'docuknow-pro' ) . '</th><th>' . esc_html__( 'On this site', 'docuknow-pro' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $list as $addon ) {
			$state = Addons::state( $addon, $installed );
			$have  = isset( $installed[ $addon['slug'] ] ) ? $installed[ $addon['slug'] ]['version'] : '';
			echo '<tr><td>' . esc_html( '' !== $addon['name'] ? $addon['name'] : $addon['slug'] ) . '</td><td>' . esc_html( $addon['version'] ) . '</td><td>' . wp_kses_post( self::label( $state, $have ) ) . '</td><td>';
			if ( 'active' !== $state ) {
				self::action_button( 'activate' === self::verb( $state ) ? 'activate' : 'install', self::button_text( $state ), $addon );
			} else {
				echo '<button type="button" class="button" disabled>' . esc_html__( 'Installed', 'docuknow-pro' ) . '</button>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		self::refresh_button();
		echo '</div>';
	}

	/**
	 * Which handler a state needs.
	 *
	 * @param string $state From Addons::state().
	 */
	private static function verb( string $state ): string {
		return 'inactive' === $state ? 'activate' : 'install';
	}

	/**
	 * Column text as safe HTML: "Active" is green, "Update Available" is orange.
	 *
	 * @param string $state Add-on state.
	 * @param string $have  Installed version.
	 */
	private static function label( string $state, string $have ): string {
		switch ( $state ) {
			case 'missing':
				return esc_html__( 'Not installed', 'docuknow-pro' );
			case 'update':
				$status = self::badge( __( 'Update Available', 'docuknow-pro' ), '#d35400' );
				break;
			case 'inactive':
				$status = esc_html__( 'Not active', 'docuknow-pro' );
				break;
			default:
				$status = self::badge( __( 'Active', 'docuknow-pro' ), '#008a20' );
		}
		/* translators: 1: installed version, 2: status. */
		return sprintf( esc_html__( 'Version %1$s, %2$s', 'docuknow-pro' ), esc_html( $have ), $status );
	}

	/**
	 * A coloured status word.
	 *
	 * @param string $word   Status.
	 * @param string $colour Hex colour.
	 */
	private static function badge( string $word, string $colour ): string {
		return '<span style="color:' . esc_attr( $colour ) . ';font-weight:600">' . esc_html( $word ) . '</span>';
	}

	/**
	 * Button text.
	 *
	 * @param string $state Add-on state.
	 */
	private static function button_text( string $state ): string {
		if ( 'update' === $state ) {
			return __( 'Update', 'docuknow-pro' );
		}
		return 'inactive' === $state ? __( 'Activate', 'docuknow-pro' ) : __( 'Install and activate', 'docuknow-pro' );
	}

	/**
	 * One small form per add-on.
	 *
	 * @param string                                                   $do    install or activate.
	 * @param string                                                   $text  Button text.
	 * @param array{product_id:int,name:string,slug:string,version:string} $addon The add-on.
	 */
	private static function action_button( string $do, string $text, array $addon ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Addons::ACTION ) . '" />';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '" />';
		echo '<input type="hidden" name="product_id" value="' . esc_attr( (string) $addon['product_id'] ) . '" />';
		echo '<input type="hidden" name="slug" value="' . esc_attr( $addon['slug'] ) . '" />';
		wp_nonce_field( Addons::ACTION );
		echo '<button type="submit" class="button button-primary">' . esc_html( $text ) . '</button></form>';
	}

	/**
	 * "Check again" button.
	 */
	private static function refresh_button(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Addons::ACTION ) . '" />';
		echo '<input type="hidden" name="do" value="refresh" />';
		wp_nonce_field( Addons::ACTION );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Check again', 'docuknow-pro' ) . '</button></p></form>';
	}
}
