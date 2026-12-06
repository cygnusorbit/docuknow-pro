<?php
/**
 * Custom CSS cleaner. Keeps ordinary CSS and drops anything that can load or run outside code.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Css {

	public const MAX = 20000;

	/**
	 * Clean CSS text.
	 *
	 * @param mixed $css Raw CSS.
	 */
	public static function clean( $css ): string {
		$css = is_string( $css ) ? $css : '';
		$css = substr( $css, 0, self::MAX );
		$css = (string) preg_replace( '/<\/?[a-z!][^>]*>/i', '', $css );
		$css = (string) preg_replace( '/@import[^;]*;?/i', '', $css );
		$css = (string) preg_replace( '/@charset[^;]*;?/i', '', $css );
		$css = (string) preg_replace( '/expression\s*\(|javascript\s*:|behaviou?r\s*:|-moz-binding\s*:/i', '', $css );
		$css = (string) preg_replace_callback(
			'/url\s*\(\s*(["\']?)([^)"\']*)\1\s*\)/i',
			static function ( array $m ): string {
				$target = trim( $m[2] );
				return preg_match( '#^(https://|/|\#)#', $target ) ? $m[0] : '';
			},
			$css
		);
		return trim( $css );
	}
}
