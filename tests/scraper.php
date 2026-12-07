<?php
/**
 * Tests for the Pro scraper (no WordPress needed). Run: php tests/scraper.php
 *
 * @package DocuKnowPro
 */

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/Scraper.php';

use DocuKnowPro\Scraper;

$pass = 0;
$fail = 0;
function check( string $name, bool $ok ): void { // phpcs:ignore
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

// A docs page shaped like a real help-centre page: banner h1, sidebar of article cards, header h1, TOC, lazy image, share links.
$page = '<html><head><title>Intro to the Builder – example.com</title></head><body>'
	. '<div class="hero"><h1>How can we help you?</h1></div>'
	. '<aside><article class="cat"><h2>Using</h2><ul><li><a href="/docs/a/">Create Your First Popup With Care</a></li><li><a href="/docs/b/">Another Linked Article Title Here</a></li></ul></article></aside>'
	. '<div class="wrap"><nav><ul><li><a href="/">Home page of the example site</a></li></ul></nav>'
	. '<header><h1 id="t" class="entry">Intro to the Builder</h1></header>'
	. '<div class="toc"><ul><li><a href="#a">Open the builder window now</a></li><li><a href="#b">The builder layout in detail</a></li></ul></div>'
	. '<div id="single" class="content wp-block"><p>The builder is a visual editor where you design a <strong>popup</strong> by placing layers on a canvas, then preview and save it.</p>'
	. '<h2 id="a" class="wp-block-heading">Open the builder</h2><p>Go to the menu and choose Create Popup to start a new popup, or open an existing one.</p>'
	. '<figure class="x"><img src="data:image/svg+xml;base64,AAAA" data-src="/img/shot.png?v=2" alt="The builder"><figcaption>The builder</figcaption></figure>'
	. '<ul><li><strong>Save:</strong> stores the popup so you can come back to it later.</li></ul>'
	. '<p>See <a href="../create/">Create</a> and <a href="javascript:void(0)">bad</a> and <a href="#x">anchor</a>.</p><pre>line 1' . "\n" . '  line 2</pre></div>'
	. '<div class="share"><h4>Share this article</h4><ul><li><a href="https://x.com/share">Share on the other site</a></li></ul></div>'
	. '</div><footer>Footer text here</footer><script>bad()</script></body></html>';

$r = Scraper::extract( $page, 'https://example.com/docs/cat/intro/' );

check( 'title is the h1 that matches the title tag', 'Intro to the Builder' === $r['title'] );
check( 'content is the article, not the sidebar or share box', false !== strpos( $r['content'], 'visual editor' ) && false === strpos( $r['content'], 'Create Your First Popup' ) && false === strpos( $r['content'], 'Share this article' ) );
check( 'table of contents link list is left out', false === strpos( $r['content'], 'Open the builder window' ) );
check( 'no wrapper divs, classes or ids', false === strpos( $r['content'], '<div' ) && false === strpos( $r['content'], 'class=' ) && false === strpos( $r['content'], ' id=' ) );
check( 'headings and lists are kept', false !== strpos( $r['content'], '<h2>Open the builder</h2>' ) && false !== strpos( $r['content'], '<li><strong>Save:</strong>' ) );
check( 'lazy image gets its real absolute address', false !== strpos( $r['content'], 'src="https://example.com/img/shot.png?v=2"' ) && false === strpos( $r['content'], 'data:image' ) );
check( 'relative link becomes absolute', false !== strpos( $r['content'], 'href="https://example.com/docs/cat/create/"' ) );
check( 'javascript and anchor links are unwrapped', false === strpos( $r['content'], 'javascript' ) && false === strpos( $r['content'], 'href="#' ) && false !== strpos( $r['content'], 'bad' ) );
check( 'pre keeps its line breaks', false !== strpos( $r['content'], "line 1\n  line 2" ) );
check( 'title heading is not repeated in the content', 0 !== strpos( $r['content'], '<h1' ) );
check( 'script and footer text are gone', false === strpos( $r['content'], 'bad()' ) && false === strpos( $r['content'], 'Footer text' ) );

$sel = Scraper::extract( $page, 'https://example.com/', '.share' );
check( 'selector override picks the named element', false !== strpos( $sel['content'], 'Share this article' ) );
$sel2 = Scraper::extract( $page, 'https://example.com/', 'div#single' );
check( 'selector tag#id works', false !== strpos( $sel2['content'], 'visual editor' ) );
$bad = Scraper::extract( $page, 'https://example.com/', '.does-not-exist' );
check( 'selector that matches nothing falls back to automatic', false !== strpos( $bad['content'], 'visual editor' ) );
check( 'unsupported selector text is ignored safely', '' === Scraper::xpath( 'div > p[0]' ) && '' === Scraper::xpath( '' ) );

// Small pages and the old rules.
$small = Scraper::extract( '<html><head><title>Site - Page</title></head><body><nav>Menu</nav><main><h1>Real title</h1><p>Body <b>text</b></p><script>bad()</script></main><footer>Foot</footer></body></html>' );
check( 'small page: title from h1', 'Real title' === $small['title'] );
check( 'small page: main only', false !== strpos( $small['content'], 'Body' ) && false === strpos( $small['content'], 'Menu' ) && false === strpos( $small['content'], 'Foot' ) && false === strpos( $small['content'], 'bad()' ) );
check( 'small page: title not repeated', false === strpos( $small['content'], 'Real title' ) );
check( 'empty input', '' === Scraper::extract( '' )['content'] );
$fb = Scraper::extract( '<title>Only title</title><body><p>Hi</p></body>' );
check( 'falls back to title tag and body', 'Only title' === $fb['title'] && false !== strpos( $fb['content'], 'Hi' ) );
$two = Scraper::extract( '<title>Docs Home | Site</title><body><h1>Welcome banner</h1><h1>Other heading</h1><p>x</p></body>' );
check( 'two h1 and none matches: title tag without site name', 'Docs Home' === $two['title'] );

// Addresses.
check( 'url: protocol-relative', 'https://example.com/a.png' === Scraper::url( '//example.com/a.png', 'https://site.test/x/' ) );
check( 'url: root-relative', 'https://site.test/a.png' === Scraper::url( '/a.png', 'https://site.test/x/y' ) );
check( 'url: dot-dot', 'https://site.test/a/c.png' === Scraper::url( '../c.png', 'https://site.test/a/b/page' ) );
check( 'url: absolute and mailto kept', 'https://z.test/' === Scraper::url( 'https://z.test/', 'https://site.test/' ) && 'mailto:a@b.test' === Scraper::url( 'mailto:a@b.test', 'https://site.test/' ) );
check( 'url: data and javascript dropped', '' === Scraper::url( 'data:text/html,x', 'https://site.test/' ) && '' === Scraper::url( 'javascript:alert(1)', 'https://site.test/' ) );

// robots.txt.
$robots = "User-agent: *\nDisallow: /wp-admin/\nDisallow: /private\nAllow: /wp-admin/admin-ajax.php\n\nUser-agent: BadBot\nDisallow: /\n";
check( 'robots: open path allowed', Scraper::robots_allows( $robots, '/docs/a/' ) );
check( 'robots: disallowed path blocked', ! Scraper::robots_allows( $robots, '/private/page' ) && ! Scraper::robots_allows( $robots, '/wp-admin/x' ) );
check( 'robots: longer allow beats disallow', Scraper::robots_allows( $robots, '/wp-admin/admin-ajax.php' ) );
check( 'robots: other agent group does not apply', Scraper::robots_allows( $robots, '/docs/' ) );
check( 'robots: our own group wins over *', ! Scraper::robots_allows( "User-agent: *\nDisallow:\n\nUser-agent: DocuKnow\nDisallow: /\n", '/docs/' ) );
check( 'robots: empty or missing file allows', Scraper::robots_allows( '', '/anything' ) && Scraper::robots_allows( "User-agent: *\nDisallow:\n", '/x' ) );
check( 'robots: wildcard and end anchor', ! Scraper::robots_allows( "User-agent: *\nDisallow: /*.pdf\$\n", '/files/a.pdf' ) && Scraper::robots_allows( "User-agent: *\nDisallow: /*.pdf\$\n", '/files/a.pdfx' ) );

$anch = Scraper::extract( '<title>T</title><body><h2>Open the builder <a href="#a" class="anchor">#</a></h2><p>A paragraph with enough words to count as real text here.</p><p>Second paragraph with <a href="/x"><img src="/i.png" alt=""></a> a linked image in it.</p></body>', 'https://e.test/' );
check( 'heading anchor icon is dropped', false !== strpos( $anch['content'], '<h2>Open the builder</h2>' ) );
check( 'linked image is kept', false !== strpos( $anch['content'], '<a href="https://e.test/x"><img src="https://e.test/i.png"' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
