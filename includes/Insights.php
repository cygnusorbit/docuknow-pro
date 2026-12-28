<?php
/**
 * Insights screen: views, searches, reactions, AI traffic, link health and one suggested action.
 * Reads the private daily counters kept by DocuKnow core (DocuKnow\Core\Stats).
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

use DocuKnow\Core\Admin\Ui;
use DocuKnow\Core\Stats;

defined( 'ABSPATH' ) || exit;

final class Insights {

	public const SLUG = 'docuknow-insights';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 38 );
		}
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Insights', 'docuknow-pro' ), __( 'Insights', 'docuknow-pro' ), Access::cap( 'analytics' ), self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Words for a row label of the AI section.
	 *
	 * @param array<int,array{ref:string,n:int}> $rows Rows.
	 * @return string[]
	 */
	private static function ref_rows( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = '<td>' . esc_html( $r['ref'] ) . '</td><td class="dkc-num">' . esc_html( number_format_i18n( $r['n'] ) ) . '</td>';
		}
		return $out;
	}

	/**
	 * Rows for a list of docs with a number.
	 *
	 * @param array<int,array{doc_id:int,n:int}> $rows Rows.
	 * @return string[]
	 */
	private static function doc_rows( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$post = get_post( $r['doc_id'] );
			if ( ! $post ) {
				continue;
			}
			$out[] = '<td><a href="' . esc_url( (string) get_edit_post_link( $post, 'raw' ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $post ) ) ) . '</a></td><td class="dkc-num">' . esc_html( number_format_i18n( $r['n'] ) ) . '</td>';
		}
		return $out;
	}

	/**
	 * The one thing worth doing first, from the numbers.
	 *
	 * @param array $totals Totals per kind.
	 * @param array $none   Searches without result.
	 * @param array $down   Docs with thumbs down.
	 * @param int   $broken Broken links.
	 * @param int   $weak   Docs needing attention.
	 * @return array{text:string,url:string,label:string}
	 */
	public static function top_action( array $totals, array $none, array $down, int $broken, int $weak ): array {
		if ( $broken > 0 ) {
			/* translators: %d: number of links. */
			return array( 'text' => sprintf( _n( '%d link in your docs is broken.', '%d links in your docs are broken.', $broken, 'docuknow-pro' ), $broken ), 'url' => '#links', 'label' => __( 'See broken links', 'docuknow-pro' ) );
		}
		if ( $none && $none[0]['n'] >= 2 ) {
			/* translators: 1: search text, 2: number of searches. */
			return array( 'text' => sprintf( __( 'People searched for "%1$s" %2$d times and found nothing.', 'docuknow-pro' ), $none[0]['ref'], $none[0]['n'] ), 'url' => admin_url( 'post-new.php?post_type=docuknow_doc&post_title=' . rawurlencode( $none[0]['ref'] ) ), 'label' => __( 'Write that doc', 'docuknow-pro' ) );
		}
		if ( $down && $down[0]['n'] >= 2 ) {
			$post = get_post( $down[0]['doc_id'] );
			if ( $post ) {
				/* translators: 1: doc title, 2: number of readers. */
				return array( 'text' => sprintf( __( '"%1$s" was marked not helpful %2$d times.', 'docuknow-pro' ), wp_strip_all_tags( get_the_title( $post ) ), $down[0]['n'] ), 'url' => (string) get_edit_post_link( $post, 'raw' ), 'label' => __( 'Improve it', 'docuknow-pro' ) );
			}
		}
		if ( $weak > 0 ) {
			/* translators: %d: number of docs. */
			return array( 'text' => sprintf( _n( '%d doc needs attention.', '%d docs need attention.', $weak, 'docuknow-pro' ), $weak ), 'url' => admin_url( 'admin.php?page=' . AnalyticsScreen::SLUG ), 'label' => __( 'Open the list', 'docuknow-pro' ) );
		}
		return array( 'text' => __( 'Nothing urgent this week. Keep your docs up to date.', 'docuknow-pro' ), 'url' => '', 'label' => '' );
	}

	/**
	 * Small bar chart of one number per day.
	 *
	 * @param array<string,int> $series Day => value.
	 */
	private static function chart( array $series ): string {
		$max = max( 1, max( $series ) );
		$n   = count( $series );
		$w   = 600;
		$h   = 120;
		$bw  = $w / max( 1, $n );
		$svg = '<svg class="dkp-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__( 'Doc views per day', 'docuknow-pro' ) . '" preserveAspectRatio="none" style="width:100%;height:140px">';
		$i   = 0;
		foreach ( $series as $day => $v ) {
			$bh   = $v > 0 ? max( 2, round( ( $v / $max ) * ( $h - 4 ) ) ) : 1;
			$svg .= '<rect x="' . round( $i * $bw + 1, 2 ) . '" y="' . ( $h - $bh ) . '" width="' . max( 1, round( $bw - 2, 2 ) ) . '" height="' . $bh . '" rx="2" fill="currentColor" opacity="' . ( $v > 0 ? '0.85' : '0.2' ) . '"><title>' . esc_html( $day . ': ' . $v ) . '</title></rect>';
			++$i;
		}
		return $svg . '</svg>';
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Access::cap( 'analytics' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'docuknow-pro' ) );
		}
		if ( class_exists( '\DocuKnow\Core\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue();
		}
		Ui::open( __( 'Insights', 'docuknow-pro' ) );
		if ( ! License::is_active() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use Insights.', 'docuknow-pro' ) . '</p></div>';
			Ui::close();
			return;
		}
		if ( ! class_exists( '\DocuKnow\Core\Stats' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Update the free DocuKnow plugin to a version that records Insights.', 'docuknow-pro' ) . '</p></div>';
			Ui::close();
			return;
		}
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$msg  = isset( $_GET['dkp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dkp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

		if ( ! \DocuKnow\Core\Features::on( 'stats_on' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Counting is switched off, so these numbers stay empty.', 'docuknow-pro' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=docuknow-features' ) ) . '">' . esc_html__( 'Turn it on in Features.', 'docuknow-pro' ) . '</a></p></div>';
		}

		$t      = Stats::totals( $days );
		$views  = (int) ( $t['view'] ?? 0 );
		$up     = (int) ( $t['up'] ?? 0 );
		$down_n = (int) ( $t['down'] ?? 0 );
		$none   = Stats::top_refs( 'nores', $days, 10 );
		$down   = Stats::top_docs( 'down', $days, 5 );
		$links  = LinkHealth::summary();
		$health = Health::site();
		$weak   = count(
			array_filter(
				$health['docs'],
				static function ( array $doc ): bool {
					return $doc['score'] < 70;
				}
			)
		);
		$ai_visits = (int) ( $t['ai'] ?? 0 ) + (int) ( $t['aibot'] ?? 0 );

		echo '<div class="dkx-card"><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><strong>' . esc_html__( 'Period', 'docuknow-pro' ) . '</strong>';
		foreach ( array( 7, 30, 90 ) as $d ) {
			/* translators: %d: number of days. */
			echo '<a class="dk-btn dk-btn--sm ' . ( $d === $days ? 'dk-btn--primary' : 'dk-btn--outline' ) . '" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'days' => $d ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( sprintf( __( '%d days', 'docuknow-pro' ), $d ) ) . '</a>';
		}
		echo '</div></div>';

		$act = self::top_action( $t, $none, $down, (int) $links['broken'], $weak );
		echo '<div class="dkx-card"><h2>' . esc_html__( 'Top action this week', 'docuknow-pro' ) . '</h2><p>' . esc_html( $act['text'] ) . '</p>';
		if ( '' !== $act['url'] ) {
			echo '<p><a class="dk-btn dk-btn--primary" href="' . esc_url( $act['url'] ) . '">' . esc_html( $act['label'] ) . '</a></p>';
		}
		echo '</div>';

		echo '<div class="dkx-grid">';
		echo Ui::stat( __( 'Doc views', 'docuknow-pro' ), $views, 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::stat().
		echo Ui::stat( __( 'Unique visitors (per doc, per day)', 'docuknow-pro' ), (int) ( $t['uview'] ?? 0 ), 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Searches', 'docuknow-pro' ), (int) ( $t['search'] ?? 0 ), 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Visits from AI apps and crawlers', 'docuknow-pro' ), $ai_visits, 'bolt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div><div class="dkx-grid">';
		echo Ui::stat( __( 'Helpful votes', 'docuknow-pro' ), $up, 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Not helpful votes', 'docuknow-pro' ), $down_n, 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Content health (of 100)', 'docuknow-pro' ), (int) $health['score'], 'bolt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Broken links', 'docuknow-pro' ), (int) $links['broken'], 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Doc views per day', 'docuknow-pro' ) . '</h2>' . self::chart( Stats::series( 'view', $days ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chart escapes its output.

		echo '<div class="dkc-cols2">';
		AnalyticsScreen::table( __( 'Most read docs', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Views', 'docuknow-pro' ) ), self::doc_rows( Stats::top_docs( 'view', $days, 10 ) ), __( 'Nothing yet.', 'docuknow-pro' ) );
		AnalyticsScreen::table( __( 'Docs marked not helpful', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Votes', 'docuknow-pro' ) ), self::doc_rows( $down ), __( 'Nothing yet.', 'docuknow-pro' ) );
		echo '</div><div class="dkc-cols2">';
		AnalyticsScreen::table( __( 'Searches with no result', 'docuknow-pro' ), array( __( 'Search', 'docuknow-pro' ), __( 'Times', 'docuknow-pro' ) ), self::ref_rows( $none ), __( 'Nothing yet.', 'docuknow-pro' ) );
		AnalyticsScreen::table( __( 'Popular searches', 'docuknow-pro' ), array( __( 'Search', 'docuknow-pro' ), __( 'Times', 'docuknow-pro' ) ), self::ref_rows( Stats::top_refs( 'search', $days, 10 ) ), __( 'Nothing yet.', 'docuknow-pro' ) );
		echo '</div>';

		echo '<h2>' . esc_html__( 'AI traffic', 'docuknow-pro' ) . '</h2><div class="dkc-cols3">';
		AnalyticsScreen::table( __( 'Readers sent by AI apps', 'docuknow-pro' ), array( __( 'App', 'docuknow-pro' ), __( 'Visits', 'docuknow-pro' ) ), self::ref_rows( Stats::top_refs( 'ai', $days, 10 ) ), __( 'No visits from AI apps yet.', 'docuknow-pro' ) );
		AnalyticsScreen::table( __( 'AI crawlers reading your docs', 'docuknow-pro' ), array( __( 'Crawler', 'docuknow-pro' ), __( 'Reads', 'docuknow-pro' ) ), self::ref_rows( Stats::top_refs( 'aibot', $days, 10 ) ), __( 'No AI crawler visits yet.', 'docuknow-pro' ) );
		AnalyticsScreen::table( __( 'Docs AI tools read most', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Reads', 'docuknow-pro' ) ), self::doc_rows( Stats::top_docs( 'aibot', $days, 10 ) ), __( 'Nothing yet.', 'docuknow-pro' ) );
		echo '</div>';

		self::links_card( $links, $msg );
		Ui::close();
	}

	/**
	 * Link health card.
	 *
	 * @param array  $links Summary.
	 * @param string $msg   Message code.
	 */
	private static function links_card( array $links, string $msg ): void {
		echo '<div class="dkx-card" id="links"><h2>' . esc_html__( 'Link health', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Collects the links in your public docs, then checks 12 at a time. Sites that block automated checks are not counted as broken.', 'docuknow-pro' ) . '</p>';
		if ( $links['total'] ) {
			/* translators: 1: checked links, 2: all links, 3: broken links. */
			echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d links checked. %3$d broken.', 'docuknow-pro' ), $links['checked'], $links['total'], $links['broken'] ) ) . '</p>';
		}
		foreach ( array( 'scan' => __( 'Collect links', 'docuknow-pro' ), 'check' => __( 'Check next 12', 'docuknow-pro' ), 'clear' => __( 'Clear results', 'docuknow-pro' ) ) as $do => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:6px"><input type="hidden" name="action" value="docuknow_pro_links" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" />';
			wp_nonce_field( 'docuknow_pro_links' );
			echo '<button type="submit" class="dk-btn dk-btn--sm ' . ( 'scan' === $do ? 'dk-btn--primary' : 'dk-btn--outline' ) . '"' . ( 'check' === $do && $links['checked'] >= $links['total'] ? ' disabled' : '' ) . '>' . esc_html( $label ) . '</button></form>';
		}
		if ( $links['rows'] ) {
			$rows = array();
			foreach ( array_slice( $links['rows'], 0, 50 ) as $r ) {
				$docs = array();
				foreach ( array_slice( $r['docs'], 0, 3 ) as $id ) {
					$docs[] = '<a href="' . esc_url( (string) get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $id ) ) ) . '</a>';
				}
				$rows[] = '<td><code>' . esc_html( $r['url'] ) . '</code></td><td class="dkc-num">' . esc_html( $r['code'] < 0 ? '-' : (string) $r['code'] ) . '</td><td>' . implode( ', ', $docs ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}
			echo '</div>';
			AnalyticsScreen::table( __( 'Broken links', 'docuknow-pro' ), array( __( 'Link', 'docuknow-pro' ), __( 'Status', 'docuknow-pro' ), __( 'Found in', 'docuknow-pro' ) ), $rows, '' );
			return;
		}
		echo '</div>';
	}
}
