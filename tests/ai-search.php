<?php
/** Chatbot search words and ranking. Run: php tests/ai-search.php */
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../addons/docuknow-ai/includes/Search.php';
use DocuKnowAI\Search;

$fail = 0;
$ok   = static function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	$fail += $cond ? 0 : 1;
};
$ok( array( 'add', 'contact' ) === Search::terms( 'How do I add a contact?' ), 'question keeps meaningful words' );
$ok( array( 'webhook' ) === Search::terms( 'What are webhooks?' ), 'plural is cut' );
$ok( array( 'invite', 'team' ) === Search::terms( 'Can I invite my team?' ), 'invite team' );
$ok( array( 'access' ) === Search::terms( 'access' ), 'double s is kept' );
$ok( Search::score( array( 'add', 'contact' ), 'Add a contact', '' ) > Search::score( array( 'add', 'contact' ), 'Webhooks', 'add a url for each contact' ), 'title match ranks higher' );
$ok( 0 === Search::score( array( 'zebra' ), 'Webhooks', 'text' ), 'no match scores zero' );
exit( $fail ? 1 : 0 );
