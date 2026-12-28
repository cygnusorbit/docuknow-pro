<?php
/**
 * Logic test for McpWrite with stubs. No WordPress needed. Run: php tests/mcp-write.php
 *
 * @package DocuKnowPro
 */

namespace DocuKnow\Modules\Docs {
	final class Components {
		public const POST_TYPE = 'docuknow_doc';
		public const TAX_CAT   = 'docuknow_doc_cat';
	}
}

namespace DocuKnow\Core {
	final class Mcp {
		public static function result( $d, bool $e = false ): array {
			return array( 'content' => $d, 'isError' => $e );
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	$GLOBALS['opt']   = 0;
	$GLOBALS['posts'] = array();
	$GLOBALS['hooks'] = array();
	function add_filter( $t, $c, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $t; } // phpcs:ignore
	function add_action( $t, $c ) { $GLOBALS['hooks'][] = $t; } // phpcs:ignore
	function get_option( $k, $d = false ) { return $GLOBALS['opt']; } // phpcs:ignore
	function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); } // phpcs:ignore
	function sanitize_title( $s ) { return strtolower( trim( $s ) ); } // phpcs:ignore
	function wp_kses_post( $s ) { return strip_tags( $s, '<p>' ); } // phpcs:ignore
	function is_wp_error( $x ) { return false; } // phpcs:ignore
	function wp_insert_post( $a, $e = false ) { $GLOBALS['posts'][] = $a; return count( $GLOBALS['posts'] ); } // phpcs:ignore
	function wp_set_object_terms( $id, $t, $tax ) {} // phpcs:ignore
	function get_post( $id ) { return 1 === $id ? (object) array( 'ID' => 1, 'post_type' => 'docuknow_doc', 'post_status' => 'publish' ) : null; } // phpcs:ignore
	function wp_update_post( $a, $e = false ) { $GLOBALS['upd'] = $a; return 1; } // phpcs:ignore
	function __( $s ) { return $s; } // phpcs:ignore

	require dirname( __DIR__ ) . '/includes/McpWrite.php';
	use DocuKnowPro\McpWrite;

	$pass = 0;
	$fail = 0;
	function check( string $n, bool $ok ): void { // phpcs:ignore
		global $pass, $fail;
		echo ( $ok ? 'ok   ' : 'FAIL ' ) . $n . "\n";
		$ok ? $pass++ : $fail++;
	}

	McpWrite::init();
	check( 'registers 4 hooks', 4 === count( $GLOBALS['hooks'] ) );
	check( 'off: no extra tools', array() === McpWrite::tools( array() ) );
	$r = McpWrite::call( null, 'create_doc', array( 'title' => 'x' ) );
	check( 'off: write refused', true === $r['isError'] );
	check( 'other tool left alone', null === McpWrite::call( null, 'search_docs', array() ) );
	$GLOBALS['opt'] = 1;
	check( 'on: two tools added', 2 === count( McpWrite::tools( array() ) ) );
	$r = McpWrite::call( null, 'create_doc', array( 'title' => ' Hi ', 'content' => '<script>x</script><p>a</p>' ) );
	check( 'create ok and draft', false === $r['isError'] && 'draft' === $GLOBALS['posts'][0]['post_status'] );
	check( 'content filtered', false === strpos( $GLOBALS['posts'][0]['post_content'], '<script' ) );
	check( 'create needs title', true === McpWrite::call( null, 'create_doc', array() )['isError'] );
	check( 'update unknown doc', true === McpWrite::call( null, 'update_doc', array( 'id' => 9 ) )['isError'] );
	$r = McpWrite::call( null, 'update_doc', array( 'id' => 1, 'title' => 'N' ) );
	check( 'update keeps status', 'publish' === $r['content']['status'] && ! isset( $GLOBALS['upd']['post_status'] ) );

	echo "\n$pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}
