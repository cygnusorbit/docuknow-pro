<?php
/**
 * Weekly email report: helpful votes and docs overdue for review. Off until the owner switches it on.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Report {

	public const HOOK = 'docuknow_pro_weekly_report';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'send' ) );
		add_action( 'init', array( self::class, 'schedule' ), 20 );
	}

	/**
	 * Schedule or unschedule to match the setting.
	 */
	public static function schedule(): void {
		$on   = ! empty( Settings::get()['report_on'] );
		$next = wp_next_scheduled( self::HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Report text from collected numbers.
	 *
	 * @param array{yes:int,no:int,worst:array<int,array{title:string,no:int}>,stale:string[]} $data Numbers.
	 */
	public static function body( array $data ): string {
		$lines   = array();
		$lines[] = sprintf( 'Helpful votes this period: %d yes, %d no.', (int) $data['yes'], (int) $data['no'] );
		if ( ! empty( $data['worst'] ) ) {
			$lines[] = '';
			$lines[] = 'Docs with the most "not helpful" votes:';
			foreach ( $data['worst'] as $row ) {
				$lines[] = sprintf( '- %s (%d)', $row['title'], (int) $row['no'] );
			}
		}
		if ( ! empty( $data['stale'] ) ) {
			$lines[] = '';
			$lines[] = 'Overdue for review:';
			foreach ( $data['stale'] as $title ) {
				$lines[] = '- ' . $title;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Collect numbers from the site.
	 *
	 * @return array{yes:int,no:int,worst:array<int,array{title:string,no:int}>,stale:string[]}
	 */
	public static function collect(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
			)
		);
		$yes   = 0;
		$no    = 0;
		$rows  = array();
		$stale = array();
		$today = wp_date( 'Y-m-d' );
		foreach ( $posts as $post ) {
			$y    = (int) get_post_meta( $post->ID, 'docuknow_helpful_yes', true );
			$n    = (int) get_post_meta( $post->ID, 'docuknow_helpful_no', true );
			$yes += $y;
			$no  += $n;
			if ( $n > 0 ) {
				$rows[] = array(
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
					'no'    => $n,
				);
			}
			if ( ! class_exists( '\DocuKnow\Modules\Docs\StaleRule' ) ) {
				$review = (string) get_post_meta( $post->ID, 'docuknow_review_date', true );
				if ( '' !== $review && $review < $today ) {
					$stale[] = wp_strip_all_tags( get_the_title( $post ) );
				}
			}
		}
		if ( class_exists( '\DocuKnow\Modules\Docs\StaleRule' ) ) {
			// Same rule as the Stale documentations screen (review date, and age when switched on).
			foreach ( \DocuKnow\Modules\Docs\StaleRule::docs() as $row ) {
				$stale[] = wp_strip_all_tags( get_the_title( $row['post'] ) );
			}
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return $b['no'] <=> $a['no'];
			}
		);
		return array(
			'yes'   => $yes,
			'no'    => $no,
			'worst' => array_slice( $rows, 0, 5 ),
			'stale' => array_slice( $stale, 0, 20 ),
		);
	}

	/**
	 * Send the email.
	 */
	public static function send(): void {
		$s  = Settings::get();
		$to = sanitize_email( (string) ( $s['report_to'] ?? '' ) );
		if ( empty( $s['report_on'] ) || '' === $to || ! is_email( $to ) ) {
			return;
		}
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Documentations report for %s', 'docuknow-pro' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		wp_mail( $to, $subject, self::body( self::collect() ) . Analytics::summary_text() );
	}
}
