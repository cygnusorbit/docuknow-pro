<?php
/**
 * Settings: one switch that lets the extension send guides to this site.
 *
 * @package DocuKnowRecorder
 */

namespace DocuKnowRecorder;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'docuknow_recorder';

	/**
	 * Whether uploads from the extension are accepted.
	 */
	public static function enabled(): bool {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) && ! empty( $s['enabled'] );
	}

	/**
	 * Save the switch.
	 *
	 * @param bool $on On or off.
	 */
	public static function save( bool $on ): void {
		update_option( self::OPTION, array( 'enabled' => $on ? 1 : 0 ), false );
	}
}
