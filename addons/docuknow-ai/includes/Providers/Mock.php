<?php
/**
 * A fake provider for testing screens and flows. It sends nothing anywhere.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI\Providers;

defined( 'ABSPATH' ) || exit;

final class Mock extends Base {

	public function id(): string {
		return 'mock';
	}

	public function label(): string {
		return __( 'Test mode (no AI, no key)', 'docuknow-ai' );
	}

	/**
	 * Canned answers by task.
	 *
	 * @param string $system     Instructions.
	 * @param string $user       Content.
	 * @param int    $max_tokens Unused.
	 * @return string
	 */
	public function complete( string $system, string $user, int $max_tokens = 800 ) {
		$task = preg_match( '/^TASK:([a-z_]+)/', $system, $m ) ? $m[1] : '';
		$text = trim( preg_replace( '/\s+/', ' ', $user ) );
		switch ( $task ) {
			case 'test':
				return 'OK (test mode)';
			case 'summarize':
				return '(Test mode) ' . mb_substr( $text, 0, 160 ) . '...';
			case 'improve':
				return '(Test mode) ' . $text;
			case 'faq':
				return "Q: What is this page about?\nA: (Test mode) " . mb_substr( $text, 0, 100 ) . "...\nQ: Who is it for?\nA: (Test mode) Anyone using the product.";
			case 'categorize':
				if ( preg_match( '/^Categories:\s*([^,\n]+)/m', $user, $c ) ) {
					return wp_json_encode( array( 'category' => trim( $c[1] ) ) );
				}
				return wp_json_encode( array( 'category' => '' ) );
			case 'chat':
				$first = preg_match( '/^\[1\]\s*(.+)$/m', $user, $t ) ? trim( $t[1] ) : '';
				return '' !== $first ? '(Test mode) The best match in the docs is "' . $first . '".' : '(Test mode) I could not find this in the docs.';
			case 'topics':
				$first = preg_match( '/^- (.+)$/m', $user, $t ) ? trim( $t[1] ) : 'Getting started';
				return wp_json_encode( array( array( 'title' => '(Test mode) ' . mb_substr( $first, 0, 60 ), 'why' => 'Asked by visitors' ) ) );
			case 'outline':
				return "Overview\nBefore you start\nSteps\nTroubleshooting";
			case 'related':
				preg_match_all( '/^- (.+)$/m', $user, $titles );
				return wp_json_encode( array_slice( $titles[1], 0, 3 ) );
			case 'translate':
				return '(Test translation) ' . (string) preg_replace( '/^Language:[^\n]*\n\n/', '', $user );
			case 'layout':
				$comps = preg_match( '/^Components:\s*(.+)$/m', $user, $c ) ? array_map( 'trim', explode( ',', $c[1] ) ) : array();
				$rest  = array_slice( $comps, 1 );
				$kids  = array();
				$main  = array();
				foreach ( $comps as $i => $name ) {
					$node = array( 'id' => 'c' . $i, 'type' => 'component', 'component' => $name );
					if ( 0 === $i && count( $comps ) > 1 ) {
						$kids[] = array( 'id' => 'hdr', 'type' => 'region', 'region' => 'header', 'children' => array( $node ) );
					} else {
						$main[] = $node;
					}
				}
				$kids[] = array( 'id' => 'main', 'type' => 'region', 'region' => 'main', 'children' => array( array( 'id' => 'row1', 'type' => 'row', 'children' => array( array( 'id' => 'col1', 'type' => 'column', 'span' => array( 'desktop' => 12, 'tablet' => 12, 'mobile' => 12 ), 'children' => $main ) ) ) ) );
				unset( $rest );
				return wp_json_encode(
					array(
						'name'   => '(Test mode) Violet',
						'colors' => array( 'color-primary' => '#6d28d9', 'color-primary-hover' => '#5b21b6', 'color-link' => '#6d28d9' ),
						'layout' => array( 'id' => 'page', 'type' => 'page', 'children' => $kids ),
					)
				);
			default:
				return '(Test mode) ' . mb_substr( $text, 0, 200 );
		}
	}
}
