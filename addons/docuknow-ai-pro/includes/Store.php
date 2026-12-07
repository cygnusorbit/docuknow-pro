<?php
/**
 * Table for saved chatbot questions and leads. Stores the question text and an anonymous conversation id.
 * No IP address, no name. Old rows are deleted after the number of days set by the owner.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

defined( 'ABSPATH' ) || exit;

final class Store {

	private const DB_VERSION = '1';
	private const CRON       = 'docuknow_aipro_purge';

	/**
	 * Table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'dkaip_chat';
	}

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'install' ) );
		add_action( self::CRON, array( self::class, 'purge' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Remove the daily job (on deactivation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Create or update the table.
	 */
	public static function install(): void {
		if ( get_option( 'docuknow_aipro_db' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created datetime NOT NULL,
  kind varchar(8) NOT NULL DEFAULT 'q',
  sid varchar(32) NOT NULL DEFAULT '',
  question text NOT NULL,
  answered tinyint(1) NOT NULL DEFAULT 0,
  docs varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created (created),
  KEY kind (kind)
) {$charset};"
		);
		update_option( 'docuknow_aipro_db', self::DB_VERSION, false );
	}

	/**
	 * Save one row.
	 *
	 * @param string $kind     'q' for a question, 'lead' for an email left by a visitor.
	 * @param string $sid      Anonymous conversation id.
	 * @param string $question Question text.
	 * @param bool   $answered Whether the docs answered it.
	 * @param int[]  $docs     Doc ids used.
	 * @param string $email    Email (leads only).
	 */
	public static function add( string $kind, string $sid, string $question, bool $answered, array $docs = array(), string $email = '' ): void {
		global $wpdb;
		self::install();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			self::table(),
			array(
				'created'  => gmdate( 'Y-m-d H:i:s' ),
				'kind'     => 'lead' === $kind ? 'lead' : 'q',
				'sid'      => substr( $sid, 0, 32 ),
				'question' => mb_substr( $question, 0, 300 ),
				'answered' => $answered ? 1 : 0,
				'docs'     => substr( implode( ',', array_map( 'intval', $docs ) ), 0, 190 ),
				'email'    => substr( $email, 0, 190 ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Numbers for the last days.
	 *
	 * @param int $days Days back.
	 * @return array{asked:int,answered:int,unanswered:int,leads:int}
	 */
	public static function stats( int $days = 30 ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT kind, answered, COUNT(*) AS n FROM {$table} WHERE created >= %s GROUP BY kind, answered", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$out   = array(
			'asked'      => 0,
			'answered'   => 0,
			'unanswered' => 0,
			'leads'      => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( 'lead' === $row['kind'] ) {
				$out['leads'] += (int) $row['n'];
			} else {
				$out['asked']     += (int) $row['n'];
				$out[ (int) $row['answered'] ? 'answered' : 'unanswered' ] += (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Questions the docs could not answer, most asked first.
	 *
	 * @param int $limit How many.
	 * @return array<int,array{question:string,n:int}>
	 */
	public static function unanswered( int $limit = 20 ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT MIN(question) AS question, COUNT(*) AS n FROM {$table} WHERE kind = 'q' AND answered = 0 GROUP BY LOWER(question) ORDER BY n DESC, MAX(created) DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return array_map(
			static function ( array $r ): array {
				return array(
					'question' => (string) $r['question'],
					'n'        => (int) $r['n'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Latest rows.
	 *
	 * @param string $kind  'q' or 'lead'.
	 * @param int    $limit How many.
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( string $kind, int $limit = 30 ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT created, sid, question, answered, email FROM {$table} WHERE kind = %s ORDER BY id DESC LIMIT %d", 'lead' === $kind ? 'lead' : 'q', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete rows older than the retention setting.
	 */
	public static function purge(): void {
		global $wpdb;
		$table = self::table();
		$limit = gmdate( 'Y-m-d H:i:s', time() - Settings::get()['retention'] * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
	}

	/**
	 * Delete everything stored.
	 */
	public static function reset(): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
	}
}
