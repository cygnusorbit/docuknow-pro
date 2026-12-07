<?php
/**
 * Request counter with a monthly limit, and a short log of what was sent (task and size, never the text).
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Usage {

	private const OPTION = 'docuknow_ai_usage';

	/**
	 * @return array{m:string,n:int,log:array<int,array{t:int,task:string,chars:int,provider:string}>}
	 */
	public static function get(): array {
		$u = get_option( self::OPTION, array() );
		$u = is_array( $u ) ? $u : array();
		$m = gmdate( 'Y-m' );
		return array(
			'm'   => $m,
			'n'   => isset( $u['m'] ) && $u['m'] === $m ? (int) ( $u['n'] ?? 0 ) : 0,
			'log' => isset( $u['log'] ) && is_array( $u['log'] ) ? array_values( $u['log'] ) : array(),
		);
	}

	/**
	 * Whether another request is within the monthly limit (0 = no limit).
	 */
	public static function allow(): bool {
		$cap = Settings::get()['cap'];
		return 0 === $cap || self::get()['n'] < $cap;
	}

	/**
	 * Count one request.
	 *
	 * @param string $task     Task name.
	 * @param int    $chars    Characters sent.
	 * @param string $provider Provider id.
	 */
	public static function add( string $task, int $chars, string $provider ): void {
		$u     = self::get();
		$log   = $u['log'];
		$log[] = array(
			't'        => time(),
			'task'     => $task,
			'chars'    => $chars,
			'provider' => $provider,
		);
		update_option(
			self::OPTION,
			array(
				'm'   => $u['m'],
				'n'   => $u['n'] + 1,
				'log' => array_slice( $log, -20 ),
			),
			false
		);
	}
}
