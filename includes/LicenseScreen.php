<?php
/**
 * License card for the Pro tools screen in DocuKnow Settings: shows the key status and activates or
 * deactivates this site through the KeyLion SDK (the SDK does the work, this file only draws the card).
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class LicenseScreen {

	/**
	 * Print the card.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="dkx-card"><h2>' . esc_html__( 'License', 'docuknow-pro' ) . '</h2>';
		self::message();

		$client = Keylion::client();
		if ( ! $client ) {
			echo '<p class="description">' . esc_html__( 'The license link is not set up yet. Add the store address, product ID and public key to includes/keylion-config.php.', 'docuknow-pro' ) . '</p>';
			if ( License::is_active() ) {
				echo '<p>' . esc_html__( 'Pro is switched on for development.', 'docuknow-pro' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		$state  = $client->status();
		$valid  = Keylion::is_valid();
		$status = (string) $state['status'];
		echo '<p><strong>' . esc_html__( 'Status:', 'docuknow-pro' ) . '</strong> ' . esc_html( $valid ? __( 'Active', 'docuknow-pro' ) : ( 'none' === $status ? __( 'Not activated', 'docuknow-pro' ) : ucfirst( $status ) ) ) . '</p>';
		if ( $valid && '' !== (string) $state['expires'] ) {
			$expires = 'lifetime' === $state['expires'] ? __( 'Lifetime', 'docuknow-pro' ) : wp_date( get_option( 'date_format' ), (int) strtotime( (string) $state['expires'] ) );
			echo '<p><strong>' . esc_html__( 'Expires:', 'docuknow-pro' ) . '</strong> ' . esc_html( (string) $expires ) . '</p>';
		}

		$action = Keylion::action_name( $valid ? 'deactivate' : 'activate' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
		if ( $valid ) {
			echo '<p><code>' . esc_html( str_repeat( '•', 12 ) . substr( (string) $state['key'], -4 ) ) . '</code></p>';
			echo '<p><button type="submit" class="button">' . esc_html__( 'Deactivate on this site', 'docuknow-pro' ) . '</button></p>';
		} else {
			echo '<p><label>' . esc_html__( 'License key', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="license_key" autocomplete="off" required /></label></p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Activate', 'docuknow-pro' ) . '</button></p>';
		}
		echo '</form></div>';
	}

	/**
	 * Result of the last activate or deactivate (display only: the SDK sets these after its own checks).
	 */
	private static function message(): void {
		if ( empty( $_GET['kl_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$type = ! empty( $_GET['kl_ok'] ) ? 'success' : 'error'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$text = sanitize_text_field( rawurldecode( wp_unslash( $_GET['kl_msg'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $text ) . '</p></div>';
	}
}
