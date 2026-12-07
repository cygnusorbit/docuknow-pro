<?php
/**
 * Pro "Access" card: pick the lowest role that may write docs, change settings and see analytics.
 * The choice is stored in core's option docuknow_caps and applied by DocuKnow\Core\Caps.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

use DocuKnow\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class Access {

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_post_docuknow_pro_access', array( self::class, 'save' ) );
		}
	}

	/**
	 * Capability for an area, with a safe fallback when core has no Caps class.
	 *
	 * @param string $area docs, settings or analytics.
	 */
	public static function cap( string $area ): string {
		return class_exists( '\DocuKnow\Core\Caps' ) ? \DocuKnow\Core\Caps::get( $area ) : ( 'docs' === $area ? 'edit_posts' : 'manage_options' );
	}

	/**
	 * Role labels.
	 *
	 * @return array<string,string>
	 */
	private static function roles(): array {
		return array(
			'administrator' => __( 'Administrators only', 'docuknow-pro' ),
			'editor'        => __( 'Editors and above', 'docuknow-pro' ),
			'author'        => __( 'Authors and above', 'docuknow-pro' ),
			'contributor'   => __( 'Contributors and above', 'docuknow-pro' ),
		);
	}

	/**
	 * Save the three choices. Only a site administrator can change them.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_access' );
		$out = array();
		foreach ( array( 'docs', 'settings', 'analytics' ) as $area ) {
			$v           = isset( $_POST[ $area ] ) ? sanitize_key( wp_unslash( $_POST[ $area ] ) ) : '';
			$out[ $area ] = isset( self::roles()[ $v ] ) ? $v : ( 'docs' === $area ? 'contributor' : 'administrator' );
		}
		update_option( 'docuknow_caps', $out, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'docuknow-pro', 'dkp_msg' => 'access' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Card on the Pro tools page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( defined( 'DOCUKNOW_URL' ) ) {
			wp_enqueue_style( 'docuknow-features', DOCUKNOW_URL . 'assets/css/features.css', array(), defined( 'DOCUKNOW_VERSION' ) ? DOCUKNOW_VERSION : false );
		}
		$active = License::is_active();
		$cur    = array();
		foreach ( array( 'docs', 'settings', 'analytics' ) as $area ) {
			$cur[ $area ] = class_exists( '\DocuKnow\Core\Caps' ) ? \DocuKnow\Core\Caps::role( $area ) : 'administrator';
		}
		$labels = array(
			'docs'      => array( __( 'Who can write and edit docs', 'docuknow-pro' ), __( 'Users below this role cannot add or change docs.', 'docuknow-pro' ) ),
			'settings'  => array( __( 'Who can change DocuKnow settings', 'docuknow-pro' ), __( 'Applies to the Settings and Features screens. MCP, import and license stay with administrators.', 'docuknow-pro' ) ),
			'analytics' => array( __( 'Who can see analytics', 'docuknow-pro' ), __( 'Applies to the Analytics and Insights screens.', 'docuknow-pro' ) ),
		);
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Access', 'docuknow-pro' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_access" />';
		wp_nonce_field( 'docuknow_pro_access' );
		foreach ( $labels as $area => $text ) {
			echo '<label class="dkf-field"><span class="dkf-field__text"><span class="dkx-row__label">' . esc_html( $text[0] ) . '</span><span class="dkx-row__help">' . esc_html( $text[1] ) . '</span></span><select name="' . esc_attr( $area ) . '"' . disabled( ! $active, true, false ) . '>';
			foreach ( self::roles() as $role => $label ) {
				if ( 'docs' !== $area && 'contributor' === $role ) {
					continue;
				}
				echo '<option value="' . esc_attr( $role ) . '"' . selected( $cur[ $area ], $role, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Save access', 'docuknow-pro' ) . '</button></p></form></div>';
	}
}
