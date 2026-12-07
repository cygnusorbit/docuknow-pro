<?php
/**
 * Content health scoring, offline (no WordPress, no database). Run: php tests/health-offline.php
 *
 * @package DocuKnowPro
 */

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/Health.php';

use DocuKnowPro\Health;

$passed = 0;
$failed = 0;
function check( $name, $ok ) { // phpcs:ignore
	global $passed, $failed;
	$ok ? $passed++ : $failed++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
}

$good = array( 'words' => 400, 'age_days' => 30, 'overdue' => false, 'yes' => 9, 'no' => 1, 'has_cat' => true, 'duplicate' => false );
$r    = Health::score_doc( $good );
check( 'a fresh, helpful, full doc scores at least 90', $r['score'] >= 90 && array() === $r['reasons'] );

$r = Health::score_doc( array_merge( $good, array( 'overdue' => true ) ) );
check( 'past its review date loses the freshness points and says why', $r['score'] <= 70 && in_array( 'Past its review date', $r['reasons'], true ) );

$r = Health::score_doc( array_merge( $good, array( 'age_days' => 900 ) ) );
check( 'over two years old is flagged', in_array( 'Not updated for over two years', $r['reasons'], true ) );

$r = Health::score_doc( array_merge( $good, array( 'yes' => 1, 'no' => 6 ) ) );
check( 'mostly not-helpful votes are flagged', in_array( 'Readers mostly found it not helpful', $r['reasons'], true ) );

$r = Health::score_doc( array_merge( $good, array( 'yes' => 0, 'no' => 2 ) ) );
check( 'fewer than 3 votes is neutral, not punished', ! in_array( 'Readers mostly found it not helpful', $r['reasons'], true ) );

$r = Health::score_doc( array_merge( $good, array( 'words' => 10 ) ) );
check( 'an almost empty doc is flagged', in_array( 'Almost empty', $r['reasons'], true ) );

$r = Health::score_doc( array_merge( $good, array( 'has_cat' => false, 'duplicate' => true ) ) );
check( 'no category and a duplicate title are flagged', in_array( 'No category', $r['reasons'], true ) && in_array( 'Similar title to another doc', $r['reasons'], true ) );

$worst = Health::score_doc( array( 'words' => 0, 'age_days' => 5000, 'overdue' => true, 'yes' => 0, 'no' => 10, 'has_cat' => false, 'duplicate' => true ) );
check( 'the score never goes below 0 or above 100', $worst['score'] >= 0 && $worst['score'] <= 100 && Health::score_doc( $good )['score'] <= 100 );

check( 'labels', 'Good' === Health::label( 80 ) && 'Fair' === Health::label( 79 ) && 'Fair' === Health::label( 60 ) && 'Needs work' === Health::label( 59 ) );
check( 'average of none is 0 with a dash label', array( 'score' => 0, 'label' => '-' ) === Health::average( array() ) );
check( 'average rounds', 70 === Health::average( array( 60, 80, 71 ) )['score'] );

$pairs = Health::duplicates( array( 1 => 'Getting Started', 2 => 'getting started!', 3 => 'Install the plugin', 4 => 'Installing the plugin', 5 => 'Billing', 6 => 'API' ) );
$found = array();
foreach ( $pairs as $p ) {
	$found[] = $p['a'] . '-' . $p['b'];
}
check( 'same title apart from case and punctuation is a duplicate', in_array( '1-2', $found, true ) );
check( 'unrelated titles are not duplicates', ! in_array( '1-3', $found, true ) && ! in_array( '5-6', $found, true ) );
check( 'very short titles are skipped', array() === Health::duplicates( array( 1 => 'API', 2 => 'API' ) ) );
check( 'squash keeps letters and digits in any script', 'เริ่มต้นใช้งาน2' === Health::squash( 'เริ่มต้น ใช้งาน 2!' ) );

echo "\n$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
