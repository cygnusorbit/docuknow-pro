<?php
/**
 * Pro license state. The key is checked against your KeyLion store through the bundled SDK (see Keylion.php).
 * For local development, add define( 'DOCUKNOW_PRO_DEV', true ); to wp-config.php.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class License {

	/**
	 * Whether the Pro license is valid.
	 */
	public static function is_active(): bool {
		$dev = defined( 'DOCUKNOW_PRO_DEV' ) && true === DOCUKNOW_PRO_DEV;
		return (bool) apply_filters( 'docuknow_pro_license_active', $dev || Keylion::is_valid() );
	}
}
