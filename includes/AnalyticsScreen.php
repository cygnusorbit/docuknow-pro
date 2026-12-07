<?php
/**
 * Analytics screen: content health, searches that found nothing, popular searches and docs. One toggle-slide switch
 * turns counting on. Needs the DocuKnow admin UI kit.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

use DocuKnow\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class AnalyticsScreen {

	public const SLUG = 'docuknow-analytics';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 39 );
		add_action( 'admin_post_docuknow_pro_analytics', array( self::class, 'save' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Analytics', 'docuknow-pro' ), __( 'Analytics', 'docuknow-pro' ), Access::cap( 'analytics' ), self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Save the switch, or delete the collected numbers.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_analytics' );
		$msg = 'saved';
		if ( isset( $_POST['reset'] ) ) {
			Analytics::reset();
			$msg = 'reset';
		} else {
			update_option( Analytics::OPT_ON, empty( $_POST['on'] ) ? '0' : '1' );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'dkp_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * One table inside a card.
	 *
	 * @param string   $title Heading.
	 * @param string[] $heads Column headings.
	 * @param string[] $rows  Rows, each a string of escaped <td> cells.
	 * @param string   $empty Text when there are no rows.
	 */
	public static function table( string $title, array $heads, array $rows, string $empty ): void {
		echo '<div class="dkx-card"><h2>' . esc_html( $title ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="description">' . esc_html( $empty ) . '</p></div>';
			return;
		}
		echo '<div class="dkt"><div class="dkt-wrap"><table class="dkt-table dkc-table"><thead><tr>';
		$numeric = array();
		if ( preg_match_all( '/<td( class="dkc-num")?>/', (string) $rows[0], $cells ) ) {
			$numeric = array_map( 'boolval', $cells[1] );
		}
		foreach ( $heads as $i => $head ) {
			echo '<th' . ( ! empty( $numeric[ $i ] ) ? ' class="dkc-num"' : '' ) . '>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>' . $row . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every cell is escaped where the row is built.
		}
		echo '</tbody></table></div></div></div>';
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
		Ui::open( __( 'Analytics', 'docuknow-pro' ) );
		$active = License::is_active();
		$on     = Analytics::enabled();
		$msg    = isset( $_GET['dkp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dkp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! $active ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use Analytics.', 'docuknow-pro' ) . '</p></div>';
		}
		if ( 'saved' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'docuknow-pro' ) . '</p></div>';
		} elseif ( 'reset' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Collected numbers deleted.', 'docuknow-pro' ) . '</p></div>';
		}

		$health = $active ? Health::site() : array(
			'score' => 0,
			'label' => '-',
			'docs'  => array(),
			'pairs' => array(),
			'total' => 0,
		);
		$weak   = array_values(
			array_filter(
				$health['docs'],
				static function ( array $doc ): bool {
					return $doc['score'] < 70;
				}
			)
		);
		$none   = Analytics::top_searches( 10, true );

		echo '<div class="dkx-grid">';
		echo Ui::stat( __( 'Content health (of 100)', 'docuknow-pro' ), (int) $health['score'], 'bolt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::stat().
		echo Ui::stat( __( 'Docs needing attention', 'docuknow-pro' ), count( $weak ), 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Doc views, last 30 days', 'docuknow-pro' ), Analytics::views_total( 30 ), 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Searches with no result', 'docuknow-pro' ), count( $none ), 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Collect analytics', 'docuknow-pro' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_analytics" />';
		wp_nonce_field( 'docuknow_pro_analytics' );
		echo Ui::switch_row( 'on', $on, __( 'Count searches and doc views', 'docuknow-pro' ), __( 'Stores the search text, how often it was searched and how often each doc was viewed. No IP address, cookie or visitor id. Rows older than 90 days are deleted. Pages served from a page cache are not counted.', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::switch_row().
		echo '<p><button type="submit" class="dk-btn dk-btn--primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Save', 'docuknow-pro' ) . '</button> <button type="submit" name="reset" value="1" class="dk-btn dk-btn--outline"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Delete collected numbers', 'docuknow-pro' ) . '</button></p></form></div>';

		echo '<div class="dkc-cols2">';

		$rows = array();
		foreach ( array_slice( $weak, 0, 15 ) as $doc ) {
			$link   = get_edit_post_link( $doc['id'] );
			$title  = $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $doc['title'] ) . '</a>' : esc_html( $doc['title'] );
			$why    = implode( ', ', array_map( static function ( string $reason ): string { return self::reason( $reason ); }, $doc['reasons'] ) );
			$rows[] = '<td>' . $title . '</td><td class="dkc-num">' . esc_html( (string) $doc['score'] ) . '</td><td>' . esc_html( $why ) . '</td>';
		}
		self::table( __( 'Docs that need attention', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Score', 'docuknow-pro' ), __( 'Why', 'docuknow-pro' ) ), $rows, __( 'No weak docs. Nice work.', 'docuknow-pro' ) );

		$rows = array();
		foreach ( Analytics::top_searches( 10 ) as $row ) {
			$rows[] = '<td>' . esc_html( $row['q'] ) . '</td><td class="dkc-num">' . esc_html( (string) $row['searches'] ) . '</td>';
		}
		self::table( __( 'Popular searches', 'docuknow-pro' ), array( __( 'Search', 'docuknow-pro' ), __( 'Searches', 'docuknow-pro' ) ), $rows, __( 'Nothing yet.', 'docuknow-pro' ) );

		echo '</div>';
		echo '<div class="dkc-cols3">';

		$rows = array();
		foreach ( Analytics::popular_docs( 30, 10 ) as $row ) {
			$post = get_post( $row['id'] );
			if ( ! $post ) {
				continue;
			}
			$rows[] = '<td><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $post ) ) ) . '</a></td><td class="dkc-num">' . esc_html( (string) $row['views'] ) . '</td>';
		}
		self::table( __( 'Popular docs, last 30 days', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Views', 'docuknow-pro' ) ), $rows, __( 'Nothing yet.', 'docuknow-pro' ) );

		$rows = array();
		foreach ( $none as $row ) {
			$rows[] = '<td>' . esc_html( $row['q'] ) . '</td><td class="dkc-num">' . esc_html( (string) $row['zero'] ) . '</td><td class="dkc-num">' . esc_html( (string) $row['searches'] ) . '</td>';
		}
		self::table( __( 'Searches that found nothing', 'docuknow-pro' ), array( __( 'Search', 'docuknow-pro' ), __( 'No result', 'docuknow-pro' ), __( 'Total', 'docuknow-pro' ) ), $rows, $on ? __( 'Nothing yet.', 'docuknow-pro' ) : __( 'Switch counting on to see what visitors cannot find.', 'docuknow-pro' ) );

		$rows = array();
		foreach ( array_slice( $health['pairs'], 0, 15 ) as $pair ) {
			$rows[] = '<td>' . esc_html( wp_strip_all_tags( get_the_title( $pair['a'] ) ) ) . '</td><td>' . esc_html( wp_strip_all_tags( get_the_title( $pair['b'] ) ) ) . '</td><td class="dkc-num">' . esc_html( (string) $pair['pct'] ) . '%</td>';
		}
		self::table( __( 'Possible duplicates', 'docuknow-pro' ), array( __( 'Doc', 'docuknow-pro' ), __( 'Looks like', 'docuknow-pro' ), __( 'Match', 'docuknow-pro' ) ), $rows, __( 'No docs with the same title.', 'docuknow-pro' ) );

		echo '</div>';

		Ui::close();
	}

	/**
	 * Translated text of a Health reason.
	 *
	 * @param string $reason English reason from Health::score_doc().
	 */
	private static function reason( string $reason ): string {
		$map = array(
			'Past its review date'                => __( 'Past its review date', 'docuknow-pro' ),
			'Not updated for over a year'         => __( 'Not updated for over a year', 'docuknow-pro' ),
			'Not updated for over two years'      => __( 'Not updated for over two years', 'docuknow-pro' ),
			'Readers mostly found it not helpful' => __( 'Readers mostly found it not helpful', 'docuknow-pro' ),
			'Very short'                          => __( 'Very short', 'docuknow-pro' ),
			'Almost empty'                        => __( 'Almost empty', 'docuknow-pro' ),
			'No category'                         => __( 'No category', 'docuknow-pro' ),
			'Similar title to another doc'        => __( 'Similar title to another doc', 'docuknow-pro' ),
		);
		return $map[ $reason ] ?? $reason;
	}
}
