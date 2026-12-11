<?php
/**
 * Tests for the API spec reader and the Markdown converter (no WordPress needed). Run: php tests/api-md.php
 *
 * @package DocuKnowPro
 */

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/ApiSpec.php';
require dirname( __DIR__ ) . '/includes/MdParse.php';

use DocuKnowPro\ApiSpec;
use DocuKnowPro\MdParse;

$pass = 0;
$fail = 0;
function check( string $name, bool $ok ): void { // phpcs:ignore
	global $pass, $fail;
	if ( $ok ) { ++$pass; echo "ok   $name\n"; } else { ++$fail; echo "FAIL $name\n"; }
}

$oas = array(
	'openapi' => '3.0.1',
	'info'    => array( 'title' => 'Pets', 'version' => '2.1' ),
	'servers' => array( array( 'url' => 'https://api.pets.test/v1' ) ),
	'paths'   => array(
		'/pets/{id}' => array(
			'parameters' => array( array( '$ref' => '#/components/parameters/Id' ) ),
			'get'        => array(
				'tags'      => array( 'Pets' ),
				'summary'   => 'Get a pet',
				'description' => "Returns **one** pet.\n\nUse `id`.",
				'parameters' => array( array( 'name' => 'fields', 'in' => 'query', 'schema' => array( 'type' => 'string', 'enum' => array( 'all', 'short' ) ) ) ),
				'responses' => array( '200' => array( 'description' => 'A pet' ), '404' => array( '$ref' => '#/components/responses/NotFound' ) ),
			),
			'put'        => array(
				'summary'     => 'Update a pet',
				'deprecated'  => true,
				'requestBody' => array( 'content' => array( 'application/json' => array( 'schema' => array( '$ref' => '#/components/schemas/Pet' ) ) ) ),
				'responses'   => array( '204' => array( 'description' => 'Updated' ) ),
			),
		),
	),
	'components' => array(
		'parameters' => array( 'Id' => array( 'name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array( 'type' => 'integer', 'format' => 'int64' ) ) ),
		'responses'  => array( 'NotFound' => array( 'description' => 'No such pet' ) ),
		'schemas'    => array( 'Pet' => array( 'type' => 'object', 'properties' => array( 'name' => array( 'type' => 'string', 'example' => 'Rex' ), 'age' => array( 'type' => 'integer' ), 'tags' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ) ) ),
	),
);
$r = ApiSpec::parse( $oas );
check( 'openapi detected', 'openapi' === $r['format'] );
check( 'openapi title/base', 'Pets' === $r['title'] && 'https://api.pets.test/v1' === $r['base'] );
check( 'openapi two ops', 2 === count( $r['ops'] ) );
$get = $r['ops'][0];
check( 'get key', 'GET /pets/{id}' === $get['key'] );
check( 'path param from shared $ref', 'id' === $get['params'][0]['name'] && $get['params'][0]['required'] && 'integer (int64)' === $get['params'][0]['type'] );
check( 'enum type', false !== strpos( $get['params'][1]['type'], 'all | short' ) );
check( 'response $ref', '404' === $get['responses'][1]['code'] && 'No such pet' === $get['responses'][1]['desc'] );
check( 'group from tag', 'Pets' === $get['group'] );
$put = $r['ops'][1];
check( 'request body example from schema', false !== strpos( $put['body'], '"name": "Rex"' ) && false !== strpos( $put['body'], '"age": 0' ) );
check( 'deprecated flag', true === $put['deprecated'] );
$html = ApiSpec::render( $get, $r['base'] );
check( 'render method badge', false !== strpos( $html, 'dkp-api__method--get' ) );
check( 'render markdown description', false !== strpos( $html, '<strong>one</strong>' ) && false !== strpos( $html, '<code>id</code>' ) );
check( 'render curl', false !== strpos( $html, 'curl -X GET &#039;https://api.pets.test/v1/pets/{id}&#039;' ) );
$xss = $get; $xss['description'] = '<script>alert(1)</script>'; $xss['path'] = '/a"><img src=x>';
$h2 = ApiSpec::render( $xss, '' );
check( 'render escapes html', false === strpos( $h2, '<script>' ) && false === strpos( $h2, '<img src=x>' ) );

$sw = array(
	'swagger'  => '2.0', 'info' => array( 'title' => 'Old', 'version' => '1' ), 'host' => 'old.test', 'basePath' => '/api', 'schemes' => array( 'http' ),
	'paths'    => array( '/users' => array( 'post' => array( 'parameters' => array( array( 'name' => 'body', 'in' => 'body', 'schema' => array( '$ref' => '#/definitions/User' ) ), array( 'name' => 'X-Key', 'in' => 'header', 'type' => 'string', 'required' => true ) ), 'responses' => array( '201' => array( 'description' => 'Made' ) ) ) ) ),
	'definitions' => array( 'User' => array( 'properties' => array( 'email' => array( 'type' => 'string', 'format' => 'email' ) ) ) ),
);
$s = ApiSpec::parse( $sw );
check( 'swagger detected + base', 'swagger' === $s['format'] && 'http://old.test/api' === $s['base'] );
check( 'swagger body param becomes body', false !== strpos( $s['ops'][0]['body'], '"email": "email"' ) && 1 === count( $s['ops'][0]['params'] ) );
check( 'curl has header', false !== strpos( ApiSpec::curl( $s['ops'][0], $s['base'] ), "-H 'X-Key: …'" ) );

$pm = array(
	'info'     => array( 'name' => 'Shop', 'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json' ),
	'variable' => array( array( 'key' => 'baseUrl', 'value' => 'https://shop.test' ) ),
	'item'     => array(
		array( 'name' => 'Orders', 'item' => array(
			array( 'name' => 'List orders', 'request' => array( 'method' => 'GET', 'url' => array( 'raw' => '{{baseUrl}}/orders?page=1', 'path' => array( 'orders' ), 'query' => array( array( 'key' => 'page', 'value' => '1' ) ) ) ) ),
			array( 'name' => 'Create order', 'request' => array( 'method' => 'POST', 'header' => array( array( 'key' => 'Content-Type', 'value' => 'application/json' ) ), 'body' => array( 'mode' => 'raw', 'raw' => '{"item":1}' ), 'url' => '{{baseUrl}}/orders' ) ),
		) ),
	),
);
$p = ApiSpec::parse( $pm );
check( 'postman detected + base var', 'postman' === $p['format'] && 'https://shop.test' === $p['base'] );
check( 'postman two ops, folder group', 2 === count( $p['ops'] ) && 'Orders' === $p['ops'][0]['group'] );
check( 'postman string url path', '/orders' === $p['ops'][1]['path'] && 'POST' === $p['ops'][1]['method'] );
check( 'postman body pretty', false !== strpos( $p['ops'][1]['body'], '"item": 1' ) );
check( 'postman query param', 'page' === $p['ops'][0]['params'][0]['name'] );
check( 'unique keys', $p['ops'][0]['key'] !== $p['ops'][1]['key'] );
check( 'decode json', is_array( ApiSpec::decode( json_encode( $oas ) ) ) && null === ApiSpec::decode( 'not json' ) || function_exists( 'yaml_parse' ) );
check( 'deref loop guard', array() === ApiSpec::deref( array( 'a' => array( '$ref' => '#/a' ) ), array( '$ref' => '#/a' ) ) || is_array( ApiSpec::deref( array( 'a' => array( '$ref' => '#/a' ) ), array( '$ref' => '#/a' ) ) ) );

// Markdown.
$fm = MdParse::front_matter( "---\ntitle: \"Hello world\"\norder: 3\n---\n# Heading\n\nText" );
check( 'front matter', 'Hello world' === $fm['meta']['title'] && '3' === $fm['meta']['order'] && 0 === strpos( $fm['body'], '# Heading' ) );
check( 'first h1', 'Heading' === MdParse::first_h1( $fm['body'] ) );
$md = "# Title\n\nIntro with **bold**, *em*, `code <x>` and [a link](https://x.test).\n\n## Setup steps\n\n1. One\n2. Two\n   - nested a\n   - nested b\n\n- [x] done\n- [ ] todo\n\n```php\necho '<b>';\n```\n\n> Quote line\n\n| A | B |\n|---|--:|\n| 1 | 2 |\n\n---\n\n![Logo](img/logo.png) <script>bad()</script>\n\n[js](javascript:alert(1))";
$h = MdParse::to_html( $md, true, 'https://raw.test/repo/main/docs' );
check( 'drops first h1', false === strpos( $h, '<h1' ) );
check( 'h2 with id', false !== strpos( $h, '<h2 id="setup-steps">Setup steps</h2>' ) );
check( 'bold em code', false !== strpos( $h, '<strong>bold</strong>' ) && false !== strpos( $h, '<em>em</em>' ) && false !== strpos( $h, '<code>code &lt;x&gt;</code>' ) );
check( 'link', false !== strpos( $h, '<a href="https://x.test">a link</a>' ) );
check( 'ordered list with nested ul', false !== strpos( $h, '<ol><li>One</li><li>Two<ul><li>nested a</li><li>nested b</li></ul></li></ol>' ) );
check( 'task list', false !== strpos( $h, '<input type="checkbox" disabled checked /> done' ) );
check( 'code fence escaped with lang', false !== strpos( $h, '<pre><code class="language-php">echo &#039;&lt;b&gt;&#039;;</code></pre>' ) );
check( 'blockquote', false !== strpos( $h, '<blockquote><p>Quote line</p></blockquote>' ) );
check( 'table with align', false !== strpos( $h, '<th style="text-align:right">B</th>' ) && false !== strpos( $h, '<td>1</td>' ) );
check( 'hr', false !== strpos( $h, '<hr />' ) );
check( 'relative image resolved', false !== strpos( $h, '<img src="https://raw.test/repo/main/docs/img/logo.png" alt="Logo" />' ) );
check( 'raw html escaped', false === strpos( $h, '<script>' ) );
check( 'javascript link neutralised', false !== strpos( $h, '<a href="#">js</a>' ) );
check( 'snake_case not italic', false === strpos( MdParse::inline( 'my_var_name' ), '<em>' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
