<?php
/**
 * Pro license, offline cases (no WordPress, no network). Run: php tests/license-offline.php
 * Covers the SDK's own is_valid(): no key, fresh key, inside the grace period, past it, expired, deactivated.
 *
 * @package DocuKnowPro
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts'] = array();
function add_action() {} // phpcs:ignore
function add_filter() {} // phpcs:ignore
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); } // phpcs:ignore
function wp_parse_args( $a, $d ) { return array_merge( $d, is_array( $a ) ? $a : array() ); } // phpcs:ignore
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; } // phpcs:ignore
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; } // phpcs:ignore

require dirname( __DIR__ ) . '/includes/keylion-sdk.php';

$passed = 0;
$failed = 0;
function check( $name, $ok ) { // phpcs:ignore
	global $passed, $failed;
	$ok ? $passed++ : $failed++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
}

$client = new DocuKnowPro_KeyLion_SDK_Client( array( 'store_url' => 'https://s.test', 'product_id' => 5, 'file' => '/x/docuknow-pro/docuknow-pro.php', 'version' => '1', 'public_key' => 'k' ) );
$opt    = 'keylion_sdk_' . md5( 'docuknow-pro/docuknow-pro.php' );
$set    = function ( array $state ) use ( $opt ) { $GLOBALS['opts'][ $opt ] = $state; };

check( 'no key: not valid', false === $client->is_valid() );
$set( array( 'key' => 'K', 'status' => 'active', 'ok_at' => time() ) );
check( 'fresh active key is valid', true === $client->is_valid() );
$set( array( 'key' => 'K', 'status' => 'active', 'ok_at' => time() - 6 * DAY_IN_SECONDS ) );
check( 'store unreachable for 6 days: still valid (grace)', true === $client->is_valid() );
$set( array( 'key' => 'K', 'status' => 'active', 'ok_at' => time() - 8 * DAY_IN_SECONDS ) );
check( 'store unreachable for 8 days: locked', false === $client->is_valid() );
$set( array( 'key' => 'K', 'status' => 'expired', 'ok_at' => time() ) );
check( 'expired key is not valid', false === $client->is_valid() );
$set( array( 'key' => '', 'status' => 'none', 'ok_at' => 0 ) );
check( 'deactivated site is not valid', false === $client->is_valid() );
$set( array( 'key' => 'K', 'status' => 'active', 'ok_at' => 0 ) );
check( 'active but never confirmed: not valid', false === $client->is_valid() );

echo "\n$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
