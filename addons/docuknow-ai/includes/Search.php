<?php
/**
 * Finds the docs that best match a visitor question. A whole sentence rarely matches WordPress search,
 * because every word must appear, so this searches the meaningful words one by one and ranks the results.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

defined( 'ABSPATH' ) || exit;

final class Search {

	private const STOP = 'a an and are as at be been but by can could did do does for from get got had has have how i if in into is it its may me my no not of on or our please should so tell than that the their them then there these they this those to us use want was we were what when where which who why will with would you your about am any some need';

	/**
	 * Meaningful words of a question, lower case, simple plurals cut.
	 *
	 * @param string $q Question.
	 * @return string[]
	 */
	public static function terms( string $q ): array {
		$q     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q ) : strtolower( $q );
		$words = (array) preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY );
		$stop  = array_flip( explode( ' ', self::STOP ) );
		$keep  = array_filter(
			$words,
			static function ( $w ) use ( $stop ) {
				return strlen( $w ) > 1 && ! isset( $stop[ $w ] );
			}
		);
		if ( ! $keep ) {
			$keep = $words;
		}
		$keep = array_map(
			static function ( $w ) {
				return (string) preg_replace( '/^([a-z]{3,}[^s])s$/', '$1', $w );
			},
			$keep
		);
		return array_slice( array_values( array_unique( $keep ) ), 0, 8 );
	}

	/**
	 * How well one doc matches: each word found counts, a word in the title counts more.
	 *
	 * @param string[] $terms Words.
	 * @param string   $title Doc title.
	 * @param string   $text  Doc text without markup.
	 */
	public static function score( array $terms, string $title, string $text ): int {
		$score = 0;
		foreach ( $terms as $term ) {
			if ( false !== mb_stripos( $title, $term ) ) {
				$score += 15;
			} elseif ( false !== mb_stripos( $text, $term ) ) {
				$score += 10;
			}
		}
		return $score;
	}

	/**
	 * Best matching docs.
	 *
	 * @param string $q     Question.
	 * @param array  $args  Query arguments that limit which docs may be used.
	 * @param int    $limit How many to return.
	 * @return \WP_Post[]
	 */
	public static function find( string $q, array $args, int $limit ): array {
		$terms = self::terms( $q );
		$posts = array();
		foreach ( $terms as $term ) {
			foreach ( get_posts( array_merge( $args, array( 's' => $term, 'posts_per_page' => 40 ) ) ) as $post ) {
				$posts[ (int) $post->ID ] = $post;
			}
		}
		$scores = array();
		foreach ( $posts as $id => $post ) {
			$score = self::score( $terms, (string) $post->post_title, wp_strip_all_tags( $post->post_excerpt . ' ' . $post->post_content ) );
			if ( $score > 0 ) {
				$scores[ $id ] = $score;
			}
		}
		arsort( $scores );
		$best = array();
		foreach ( array_slice( array_keys( $scores ), 0, $limit ) as $id ) {
			$best[] = $posts[ $id ];
		}
		return $best;
	}
}
