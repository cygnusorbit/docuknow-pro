<?php
/**
 * Analytics: what visitors search for (and do not find) and which docs they read. Off until the owner switches it on.
 * Stores only counts: the search text (never with an @ sign), how often, and views per doc per day. No IP address,
 * no cookie, no user id. Old rows are deleted after 90 days. Pages served by a page cache are not counted.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Analytics {

	public const OPT_ON     = 'docuknow_pro_analytics_on';
	public const OPT_DB     = 'docuknow_pro_db';
	public const DB_VERSION = '1';
	public const CRON       = 'docuknow_pro_analytics_prune';
	public const KEEP_DAYS  = 90;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'install' ) );
		add_action( 'init', array( self::class, 'schedule' ), 20 );
		add_action( self::CRON, array( self::class, 'prune' ) );
		add_action( 'docuknow_search', array( self::class, 'record_search' ), 10, 2 );
		add_action( 'wp', array( self::class, 'record_view' ) );
	}

	/**
	 * Whether counting is on: the license is valid and the owner switched it on.
	 */
	public static function enabled(): bool {
		return License::is_active() && '1' === (string) get_option( self::OPT_ON, '0' );
	}

	/**
	 * Full table name.
	 *
	 * @param string $name searches or views.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'dkp_' . $name;
	}

	/**
	 * Create the two tables once.
	 */
	public static function install(): void {
		if ( self::DB_VERSION === (string) get_option( self::OPT_DB, '' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table( 'searches' ) . " (\n q_hash char(32) NOT NULL,\n q varchar(100) NOT NULL,\n searches int(10) unsigned NOT NULL DEFAULT 0,\n zero int(10) unsigned NOT NULL DEFAULT 0,\n last_seen date NOT NULL,\n PRIMARY KEY  (q_hash)\n) {$charset};" );
		dbDelta( 'CREATE TABLE ' . self::table( 'views' ) . " (\n post_id bigint(20) unsigned NOT NULL,\n day date NOT NULL,\n views int(10) unsigned NOT NULL DEFAULT 0,\n PRIMARY KEY  (post_id,day),\n KEY day (day)\n) {$charset};" );
		update_option( self::OPT_DB, self::DB_VERSION, false );
	}

	/**
	 * Daily clean-up of old rows.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Delete rows older than the keep period.
	 */
	public static function prune(): void {
		global $wpdb;
		$before = gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'views' ) . ' WHERE day < %s', $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'searches' ) . ' WHERE last_seen < %s', $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
	}

	/**
	 * Delete everything collected.
	 */
	public static function reset(): void {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$wpdb->query( 'TRUNCATE TABLE ' . self::table( 'views' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table.
		$wpdb->query( 'TRUNCATE TABLE ' . self::table( 'searches' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table.
		$wpdb->suppress_errors( false );
	}

	/**
	 * Clean a search text for counting: trimmed, lower case, at most 100 characters. Empty when it should not be kept.
	 *
	 * @param string $q Raw text.
	 */
	public static function normalize( string $q ): string {
		$q = trim( (string) preg_replace( '/\s+/u', ' ', $q ) );
		if ( '' === $q || false !== strpos( $q, '@' ) ) {
			return '';
		}
		return mb_substr( mb_strtolower( $q, 'UTF-8' ), 0, 100, 'UTF-8' );
	}

	/**
	 * Count one settled search.
	 *
	 * @param mixed $q     Search text.
	 * @param mixed $count Docs found.
	 */
	public static function record_search( $q, $count = 0 ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$q = self::normalize( (string) $q );
		if ( '' === $q ) {
			return;
		}
		global $wpdb;
		$wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table( 'searches' ) . ' (q_hash, q, searches, zero, last_seen) VALUES (%s, %s, 1, %d, %s) ON DUPLICATE KEY UPDATE searches = searches + 1, zero = zero + VALUES(zero), last_seen = VALUES(last_seen)', md5( $q ), $q, (int) $count < 1 ? 1 : 0, gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
	}

	/**
	 * Count one view of a doc page. Skips editors, previews, robots and anything that is not a plain page request.
	 */
	public static function record_view(): void {
		if ( ! self::enabled() || is_admin() || ! is_singular( 'docuknow_doc' ) || is_preview() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( 'GET' !== $method || '' === $agent || 1 === preg_match( '/bot|crawl|spider|slurp|preview|lighthouse|headless/i', $agent ) ) {
			return;
		}
		global $wpdb;
		$wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table( 'views' ) . ' (post_id, day, views) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE views = views + 1', (int) get_queried_object_id(), gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
	}

	/**
	 * Most searched texts in the keep period.
	 *
	 * @param int  $limit      Rows.
	 * @param bool $no_results Only texts that found nothing at least once, worst first.
	 * @return array<int,array{q:string,searches:int,zero:int}>
	 */
	public static function top_searches( int $limit = 10, bool $no_results = false ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$sql   = 'SELECT q, searches, zero FROM ' . self::table( 'searches' ) . ' WHERE last_seen >= %s' . ( $no_results ? ' AND zero > 0 ORDER BY zero DESC' : ' ORDER BY searches DESC' ) . ', last_seen DESC LIMIT %d';
		$wpdb->suppress_errors( true );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $since, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'q'        => (string) $row['q'],
				'searches' => (int) $row['searches'],
				'zero'     => (int) $row['zero'],
			);
		}
		return $out;
	}

	/**
	 * Most viewed docs in the last days.
	 *
	 * @param int $days  Period.
	 * @param int $limit Rows.
	 * @return array<int,array{id:int,views:int}>
	 */
	public static function popular_docs( int $days = 30, int $limit = 10 ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$wpdb->suppress_errors( true );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(views) AS v FROM ' . self::table( 'views' ) . ' WHERE day >= %s GROUP BY post_id ORDER BY v DESC LIMIT %d', $since, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'    => (int) $row['post_id'],
				'views' => (int) $row['v'],
			);
		}
		return $out;
	}

	/**
	 * Total views in the last days.
	 *
	 * @param int $days Period.
	 */
	public static function views_total( int $days = 30 ): int {
		global $wpdb;
		$since = gmdate( 'Y-m-d', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$wpdb->suppress_errors( true );
		$total = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM ' . self::table( 'views' ) . ' WHERE day >= %s', $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, prepared.
		$wpdb->suppress_errors( false );
		return (int) $total;
	}

	/**
	 * Lines for the weekly email report. Empty when counting is off.
	 */
	public static function summary_text(): string {
		if ( ! self::enabled() ) {
			return '';
		}
		$health = Health::site();
		$lines  = array( '', sprintf( 'Content health: %d of 100 (%s).', $health['score'], $health['label'] ) );
		$none   = self::top_searches( 5, true );
		if ( $none ) {
			$lines[] = '';
			$lines[] = 'Searches that found nothing:';
			foreach ( $none as $row ) {
				$lines[] = sprintf( '- %s (%d)', $row['q'], $row['zero'] );
			}
		}
		return implode( "\n", $lines );
	}
}
