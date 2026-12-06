<?php
/**
 * Pro smoke tests (pure parts, no WordPress). Run: php tests/smoke.php
 *
 * @package DocuKnowPro
 */

define( 'ABSPATH', __DIR__ . '/' );
function sanitize_email( $s ) { return trim( (string) $s ); } // phpcs:ignore
foreach ( array( 'Css', 'Settings', 'Scraper', 'Markdown', 'Report', 'Keylion', 'Addons' ) as $c ) {
	require dirname( __DIR__ ) . '/includes/' . $c . '.php';
}
use DocuKnowPro\Css;
use DocuKnowPro\Addons;
use DocuKnowPro\Keylion;
use DocuKnowPro\Markdown;
use DocuKnowPro\Report;
use DocuKnowPro\Scraper;
use DocuKnowPro\Settings;

$passed = 0;
$failed = 0;
function check( string $name, bool $ok ): void {
	global $passed, $failed;
	if ( $ok ) {
		++$passed;
		echo "ok   $name\n";
	} else {
		++$failed;
		echo "FAIL $name\n";
	}
}

$css = Css::clean( '@import url(https://evil.test/a.css); .a{color:red;background:url(javascript:alert(1))} .b{width:expression(alert(1))} </style><script>x</script> .c{background:url(https://ok.test/i.png)}' );
check( 'css drops imports', false === stripos( $css, '@import' ) );
check( 'css drops javascript and expression', false === stripos( $css, 'javascript' ) && false === stripos( $css, 'expression' ) );
check( 'css drops tags', false === strpos( $css, '<' ) );
check( 'css keeps normal rules and https urls', false !== strpos( $css, '.a{color:red;' ) && false !== strpos( $css, 'https://ok.test/i.png' ) );
check( 'css is length limited', strlen( Css::clean( str_repeat( 'a', 50000 ) ) ) <= Css::MAX );

$page = Scraper::extract( '<html><head><title>Site - Page</title></head><body><nav>Menu</nav><main><h1>Real title</h1><p>Body <b>text</b></p><script>bad()</script></main><footer>Foot</footer></body></html>' );
check( 'scraper title from h1', 'Real title' === $page['title'] );
check( 'scraper keeps main content only', false !== strpos( $page['content'], 'Body' ) && false === strpos( $page['content'], 'Menu' ) && false === strpos( $page['content'], 'Foot' ) && false === strpos( $page['content'], 'bad()' ) );
check( 'scraper does not repeat the title in the content', false === strpos( $page['content'], 'Real title' ) );
check( 'scraper handles empty input', '' === Scraper::extract( '' )['content'] );
$fb = Scraper::extract( '<title>Only title</title><body><p>Hi</p></body>' );
check( 'scraper falls back to title tag and body', 'Only title' === $fb['title'] && false !== strpos( $fb['content'], 'Hi' ) );

$md = Markdown::from_html( '<h2>Setup</h2><p>Run <code>wp plugin</code> and <a href="https://x.test">read</a> <strong>this</strong>.</p><ul><li>One</li><li>Two</li></ul><pre>a &lt; b</pre>' );
check( 'markdown headings, code and links', false !== strpos( $md, '## Setup' ) && false !== strpos( $md, '`wp plugin`' ) && false !== strpos( $md, '[read](https://x.test)' ) && false !== strpos( $md, '**this**' ) );
check( 'markdown lists and code blocks', false !== strpos( $md, "- One\n- Two" ) && false !== strpos( $md, "```\na < b\n```" ) );
check( 'markdown file names are safe', 'my-doc.md' === Markdown::file_name( 'My Doc!' ) && 'doc.md' === Markdown::file_name( '../..' ) && false === strpos( Markdown::file_name( '../../etc/passwd' ), '/' ) );
check( 'front matter escapes quotes and newlines', "---\ntitle: \"A \\\"b\\\" c\"\n---\n\n" === Markdown::front_matter( array( 'title' => "A \"b\"\nc" ) ) );

$body = Report::body( array( 'yes' => 5, 'no' => 2, 'worst' => array( array( 'title' => 'Install', 'no' => 2 ) ), 'stale' => array( 'Old page' ) ) );
check( 'report lists votes, worst docs and stale docs', false !== strpos( $body, '5 yes, 2 no' ) && false !== strpos( $body, '- Install (2)' ) && false !== strpos( $body, '- Old page' ) );

check( 'kit address must be a Font Awesome Kit script', 'https://kit.fontawesome.com/abc123def4.js' === Settings::clean_kit_url( 'https://kit.fontawesome.com/abc123def4.js' ) && '' === Settings::clean_kit_url( 'http://kit.fontawesome.com/abc123def4.js' ) && '' === Settings::clean_kit_url( 'https://evil.example/kit.fontawesome.com/abc123def4.js' ) && '' === Settings::clean_kit_url( 'https://kit.fontawesome.com/abc123def4.js?x=1' ) );

check( 'keylion link stays off when anything is missing', array() === Keylion::config_from( array() ) && array() === Keylion::config_from( array( 'store_url' => 'https://s.test', 'product_id' => 5 ) ) && array() === Keylion::config_from( array( 'store_url' => 'ftp://s.test', 'product_id' => 5, 'public_key' => 'k' ) ) && array() === Keylion::config_from( array( 'store_url' => 'https://s.test', 'product_id' => 0, 'public_key' => 'k' ) ) );
check( 'keylion config is cleaned', array( 'store_url' => 'https://s.test', 'product_id' => 12, 'public_key' => 'abc' ) === Keylion::config_from( array( 'store_url' => ' https://s.test/ ', 'product_id' => '12', 'public_key' => ' abc ' ) ) );

check( 'add-on list drops entries without id or plugin file', array( array( 'product_id' => 7, 'name' => 'AI', 'slug' => 'docuknow-ai/docuknow-ai.php', 'version' => '1.0.0' ) ) === Addons::normalize( array( array( 'product_id' => 7, 'name' => '<b>AI</b>', 'slug' => 'docuknow-ai/docuknow-ai.php', 'version' => '1.0.0' ), array( 'product_id' => 0, 'slug' => 'a/a.php' ), array( 'product_id' => 8, 'slug' => '../evil.php' ), 'x' ) ) && array() === Addons::normalize( 'nope' ) );
check( 'add-on state', 'missing' === Addons::state( array( 'slug' => 'a/a.php', 'version' => '1.0' ), array() ) && 'update' === Addons::state( array( 'slug' => 'a/a.php', 'version' => '1.1' ), array( 'a/a.php' => array( 'version' => '1.0', 'active' => true ) ) ) && 'inactive' === Addons::state( array( 'slug' => 'a/a.php', 'version' => '1.0' ), array( 'a/a.php' => array( 'version' => '1.0', 'active' => false ) ) ) && 'active' === Addons::state( array( 'slug' => 'a/a.php', 'version' => '1.0' ), array( 'a/a.php' => array( 'version' => '1.0', 'active' => true ) ) ) );

echo "\n$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
