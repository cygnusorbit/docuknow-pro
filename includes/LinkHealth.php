<?php
/**
 * Link health: collect the links in public docs and check them a few at a time.
 * Results are kept in one option. Nothing runs by itself; the owner presses the buttons.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class LinkHealth {

	public const OPTION = 'docuknow_pro_links';
	public const BATCH  = 12;
	public const MAX    = 600;

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_post_docuknow_pro_links', array( self::class, 'handle' ) );
		}
	}

	/**
	 * Saved data.
	 *
	 * @return array{urls:array<string,array{code:int,docs:int[]}>,scanned:int}
	 */
	public static function data(): array {
		$d = get_option( self::OPTION, array() );
		return array(
			'urls'    => is_array( $d ) && isset( $d['urls'] ) && is_array( $d['urls'] ) ? $d['urls'] : array(),
			'scanned' => is_array( $d ) && isset( $d['scanned'] ) ? (int) $d['scanned'] : 0,
		);
	}

	/**
	 * Pull the web addresses out of some HTML.
	 *
	 * @param string $html Content.
	 * @param string $home Site address, used to resolve relative links.
	 * @return string[]
	 */
	public static function extract( string $html, string $home ): array {
		$out = array();
		if ( ! preg_match_all( '/<a\s[^>]*href=("|\')(.*?)\1/is', $html, $m ) ) {
			return $out;
		}
		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( $href, ENT_QUOTES ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto:|tel:|javascript:|data:)#i', $href ) ) {
				continue;
			}
			if ( '/' === $href[0] && 0 !== strpos( $href, '//' ) ) {
				$href = rtrim( $home, '/' ) . $href;
			}
			if ( ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$out[ strtok( $href, '#' ) ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Is the status a real problem (not a site that refuses bots)?
	 *
	 * @param int $code Status, or -1 when the request failed.
	 */
	public static function is_broken( int $code ): bool {
		return $code < 0 || 404 === $code || 410 === $code || $code >= 500;
	}

	/**
	 * Collect links from public docs. Keeps earlier results for addresses that are still used.
	 */
	public static function scan(): int {
		$old  = self::data()['urls'];
		$home = home_url();
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$ids  = get_posts(
			array(
				'post_type'   => 'docuknow_doc',
				'post_status' => 'publish',
				'numberposts' => 300,
				'fields'      => 'ids',
				'has_password' => false,
			)
		);
		$urls = array();
		foreach ( $ids as $id ) {
			foreach ( self::extract( (string) get_post_field( 'post_content', (int) $id ), $home ) as $u ) {
				if ( count( $urls ) >= self::MAX && ! isset( $urls[ $u ] ) ) {
					continue;
				}
				if ( ! isset( $urls[ $u ] ) ) {
					$known      = $old[ $u ]['code'] ?? 0;
					$internal   = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) === $host;
					$resolved   = $internal && url_to_postid( $u ) > 0;
					$urls[ $u ] = array( 'code' => $resolved ? 200 : (int) $known, 'docs' => array() );
				}
				$urls[ $u ]['docs'][] = (int) $id;
			}
		}
		update_option( self::OPTION, array( 'urls' => $urls, 'scanned' => time() ), false );
		return count( $urls );
	}

	/**
	 * Check the next few unchecked addresses.
	 *
	 * @return int How many were checked.
	 */
	public static function check_batch(): int {
		$d    = self::data();
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$n    = 0;
		foreach ( $d['urls'] as $url => $row ) {
			if ( 0 !== (int) $row['code'] ) {
				continue;
			}
			if ( $n >= self::BATCH ) {
				break;
			}
			$internal = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $host;
			$args     = array( 'timeout' => 6, 'redirection' => 3, 'user-agent' => 'DocuKnow link check (' . home_url() . ')' );
			$res      = $internal ? wp_remote_head( $url, $args ) : wp_safe_remote_head( $url, $args );
			$code     = is_wp_error( $res ) ? -1 : (int) wp_remote_retrieve_response_code( $res );
			if ( in_array( $code, array( 403, 405, 501 ), true ) ) {
				$args['limit_response_size'] = 1024;
				$res                         = $internal ? wp_remote_get( $url, $args ) : wp_safe_remote_get( $url, $args );
				$code                        = is_wp_error( $res ) ? -1 : (int) wp_remote_retrieve_response_code( $res );
			}
			$d['urls'][ $url ]['code'] = 0 === $code ? -1 : $code;
			++$n;
		}
		update_option( self::OPTION, $d, false );
		return $n;
	}

	/**
	 * Counts for the screen.
	 *
	 * @return array{total:int,checked:int,broken:int,rows:array<int,array{url:string,code:int,docs:int[]}>}
	 */
	public static function summary(): array {
		$d    = self::data();
		$rows = array();
		$done = 0;
		foreach ( $d['urls'] as $url => $row ) {
			$code = (int) $row['code'];
			if ( 0 !== $code ) {
				++$done;
			}
			if ( 0 !== $code && self::is_broken( $code ) ) {
				$rows[] = array( 'url' => (string) $url, 'code' => $code, 'docs' => array_values( array_unique( array_map( 'intval', (array) $row['docs'] ) ) ) );
			}
		}
		return array( 'total' => count( $d['urls'] ), 'checked' => $done, 'broken' => count( $rows ), 'rows' => $rows );
	}

	/**
	 * Button handler: scan, check or clear.
	 */
	public static function handle(): void {
		if ( ! current_user_can( Access::cap( 'analytics' ) ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_links' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = 'links';
		if ( 'scan' === $do ) {
			self::scan();
		} elseif ( 'check' === $do ) {
			self::check_batch();
		} elseif ( 'clear' === $do ) {
			delete_option( self::OPTION );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => Insights::SLUG, 'dkp_msg' => $msg ), admin_url( 'admin.php' ) ) . '#links' );
		exit;
	}
}
