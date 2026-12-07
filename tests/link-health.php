<?php
/**
 * Logic tests for link extraction and the broken-link rule. No WordPress needed. Run: php tests/link-health.php
 *
 * @package DocuKnowPro
 */

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } // phpcs:ignore
	require dirname( __DIR__ ) . '/includes/LinkHealth.php';

	use DocuKnowPro\LinkHealth;

	$pass = 0;
	$fail = 0;
	function check( string $name, bool $ok ): void { // phpcs:ignore
		global $pass, $fail;
		echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
		$ok ? $pass++ : $fail++;
	}

	$links = LinkHealth::extract( '<a href="/docs/a#x">a</a> <a href=\'https://ex.com/p?x=1&amp;y=2\'>b</a> <a href="#top">t</a> <a href="mailto:a@b.c">m</a> <a href="//cdn.x/y">z</a>', 'https://site.test' );
	check( 'relative link resolved and anchor removed', in_array( 'https://site.test/docs/a', $links, true ) );
	check( 'entities decoded', in_array( 'https://ex.com/p?x=1&y=2', $links, true ) );
	check( 'anchor, mailto and protocol-relative skipped', 2 === count( $links ) );
	check( '404 is broken', LinkHealth::is_broken( 404 ) && LinkHealth::is_broken( 410 ) && LinkHealth::is_broken( 503 ) && LinkHealth::is_broken( -1 ) );
	check( '403 and redirects are not broken', ! LinkHealth::is_broken( 403 ) && ! LinkHealth::is_broken( 301 ) && ! LinkHealth::is_broken( 200 ) );

	echo "\n$pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}
