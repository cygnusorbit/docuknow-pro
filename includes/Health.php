<?php
/**
 * Content health: a 0 to 100 score per doc and for the site, stale and duplicate detection. The scoring is plain
 * functions of numbers, so it is tested without WordPress (tests/health-offline.php).
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Health {

	public const MAX_DOCS = 200;

	/**
	 * Score one doc.
	 *
	 * @param array{words:int,age_days:int,overdue:bool,yes:int,no:int,has_cat:bool,duplicate:bool} $d Facts.
	 * @return array{score:int,reasons:string[]}
	 */
	public static function score_doc( array $d ): array {
		$reasons = array();
		$score   = 0;

		if ( ! empty( $d['overdue'] ) ) {
			$reasons[] = 'Past its review date';
		} elseif ( $d['age_days'] <= 180 ) {
			$score += 30;
		} elseif ( $d['age_days'] <= 365 ) {
			$score += 20;
		} elseif ( $d['age_days'] <= 730 ) {
			$score    += 10;
			$reasons[] = 'Not updated for over a year';
		} else {
			$reasons[] = 'Not updated for over two years';
		}

		$votes = $d['yes'] + $d['no'];
		if ( $votes < 3 ) {
			$score += 20;
		} else {
			$ratio  = $d['yes'] / $votes;
			$score += (int) round( 30 * $ratio );
			if ( $ratio < 0.6 ) {
				$reasons[] = 'Readers mostly found it not helpful';
			}
		}

		if ( $d['words'] >= 150 ) {
			$score += 20;
		} elseif ( $d['words'] >= 60 ) {
			$score    += 12;
			$reasons[] = 'Very short';
		} else {
			$score    += 4;
			$reasons[] = 'Almost empty';
		}

		if ( ! empty( $d['has_cat'] ) ) {
			$score += 10;
		} else {
			$reasons[] = 'No category';
		}

		if ( empty( $d['duplicate'] ) ) {
			$score += 10;
		} else {
			$reasons[] = 'Similar title to another doc';
		}

		return array(
			'score'   => max( 0, min( 100, $score ) ),
			'reasons' => $reasons,
		);
	}

	/**
	 * Label for a score.
	 *
	 * @param int $score 0 to 100.
	 */
	public static function label( int $score ): string {
		if ( $score >= 80 ) {
			return 'Good';
		}
		return $score >= 60 ? 'Fair' : 'Needs work';
	}

	/**
	 * Lower-case letters and digits only, for comparing titles.
	 *
	 * @param string $title Title.
	 */
	public static function squash( string $title ): string {
		return (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower( $title, 'UTF-8' ) );
	}

	/**
	 * Pairs of docs whose titles are the same or nearly the same.
	 *
	 * @param array<int,string> $titles Doc id => title.
	 * @return array<int,array{a:int,b:int,pct:int}>
	 */
	public static function duplicates( array $titles ): array {
		$keys = array();
		foreach ( array_slice( $titles, 0, self::MAX_DOCS, true ) as $id => $title ) {
			$key = self::squash( (string) $title );
			if ( mb_strlen( $key, 'UTF-8' ) >= 6 ) {
				$keys[ (int) $id ] = $key;
			}
		}
		$ids   = array_keys( $keys );
		$pairs = array();
		$count = count( $ids );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$pct = 100.0;
				if ( $keys[ $ids[ $i ] ] !== $keys[ $ids[ $j ] ] ) {
					similar_text( $keys[ $ids[ $i ] ], $keys[ $ids[ $j ] ], $pct );
				}
				if ( $pct >= 88 ) {
					$pairs[] = array(
						'a'   => $ids[ $i ],
						'b'   => $ids[ $j ],
						'pct' => (int) round( $pct ),
					);
				}
			}
		}
		return $pairs;
	}

	/**
	 * Average of the doc scores.
	 *
	 * @param int[] $scores Scores.
	 * @return array{score:int,label:string}
	 */
	public static function average( array $scores ): array {
		$avg = $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : 0;
		return array(
			'score' => $avg,
			'label' => $scores ? self::label( $avg ) : '-',
		);
	}

	/**
	 * Score every published doc (up to the cap).
	 *
	 * @return array{score:int,label:string,docs:array<int,array{id:int,title:string,score:int,reasons:string[]}>,pairs:array<int,array{a:int,b:int,pct:int}>,total:int}
	 */
	public static function site(): array {
		$posts  = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_DOCS,
				'no_found_rows'  => true,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$titles = array();
		foreach ( $posts as $post ) {
			$titles[ (int) $post->ID ] = wp_strip_all_tags( get_the_title( $post ) );
		}
		$pairs = self::duplicates( $titles );
		$dupes = array();
		foreach ( $pairs as $pair ) {
			$dupes[ $pair['a'] ] = true;
			$dupes[ $pair['b'] ] = true;
		}
		$today  = wp_date( 'Y-m-d' );
		$docs   = array();
		$scores = array();
		foreach ( $posts as $post ) {
			$id     = (int) $post->ID;
			$text   = trim( wp_strip_all_tags( (string) $post->post_content ) );
			$words  = count( (array) preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
			$words  = max( $words, (int) ( mb_strlen( $text, 'UTF-8' ) / 6 ) );
			$review = (string) get_post_meta( $id, 'docuknow_review_date', true );
			$result = self::score_doc(
				array(
					'words'     => $words,
					'age_days'  => (int) floor( ( time() - (int) get_post_modified_time( 'U', true, $post ) ) / DAY_IN_SECONDS ),
					'overdue'   => '' !== $review && $review < $today,
					'yes'       => (int) get_post_meta( $id, 'docuknow_helpful_yes', true ),
					'no'        => (int) get_post_meta( $id, 'docuknow_helpful_no', true ),
					'has_cat'   => has_term( '', 'docuknow_doc_cat', $post ),
					'duplicate' => isset( $dupes[ $id ] ),
				)
			);
			$scores[] = $result['score'];
			$docs[]   = array(
				'id'      => $id,
				'title'   => $titles[ $id ],
				'score'   => $result['score'],
				'reasons' => $result['reasons'],
			);
		}
		usort(
			$docs,
			static function ( array $a, array $b ): int {
				return $a['score'] <=> $b['score'];
			}
		);
		$avg = self::average( $scores );
		return array(
			'score' => $avg['score'],
			'label' => $avg['label'],
			'docs'  => $docs,
			'pairs' => $pairs,
			'total' => count( $docs ),
		);
	}
}
