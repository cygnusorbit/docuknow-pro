<?php
/**
 * Copies images that an imported doc still loads from another site into this site's Media Library
 * and points the doc at the local copies.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Images {

	private const MAX_IMAGES = 40;
	private const MAX_BYTES  = 8388608;

	/**
	 * Localize the remote images of one doc.
	 *
	 * @param int $post_id Doc id.
	 * @return array{done:int,failed:int}
	 */
	public static function localize( int $post_id ): array {
		$out  = array( 'done' => 0, 'failed' => 0 );
		$post = get_post( $post_id );
		if ( ! $post || '' === (string) $post->post_content ) {
			return $out;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$html = (string) $post->post_content;
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$map  = array();
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $tags ) ) {
			return $out;
		}
		foreach ( array_unique( $tags[0] ) as $tag ) {
			if ( count( $map ) + $out['failed'] >= self::MAX_IMAGES ) {
				break;
			}
			if ( ! preg_match( '/\bsrc=(["\'])(.*?)\1/i', $tag, $m ) ) {
				continue;
			}
			$src  = html_entity_decode( $m[2] );
			$host = (string) wp_parse_url( $src, PHP_URL_HOST );
			if ( ! preg_match( '#^https?://#i', $src ) || '' === $host || $host === $home || ! wp_http_validate_url( $src ) ) {
				continue;
			}
			if ( ! isset( $map[ $src ] ) ) {
				$local = self::sideload( $src, $post_id );
				if ( '' === $local ) {
					++$out['failed'];
					continue;
				}
				$map[ $src ] = $local;
				++$out['done'];
			}
			$new  = preg_replace( '/\bsrc=(["\']).*?\1/i', 'src="' . esc_url( $map[ $src ] ) . '"', $tag, 1 );
			$new  = preg_replace( '/\s(srcset|sizes|data-src|data-srcset)=(["\']).*?\2/i', '', (string) $new );
			$html = str_replace( $tag, (string) $new, $html );
		}
		if ( $out['done'] ) {
			wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $html ) ) );
		}
		return $out;
	}

	/**
	 * Localize every imported doc.
	 *
	 * @return array{docs:int,done:int,failed:int}
	 */
	public static function localize_all(): array {
		$sum = array( 'docs' => 0, 'done' => 0, 'failed' => 0 );
		$ids = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_key'       => 'docuknow_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin action.
			)
		);
		foreach ( $ids as $id ) {
			$r = self::localize( (int) $id );
			if ( $r['done'] || $r['failed'] ) {
				++$sum['docs'];
			}
			$sum['done']   += $r['done'];
			$sum['failed'] += $r['failed'];
		}
		return $sum;
	}

	/**
	 * Download one image into the Media Library.
	 *
	 * @param string $src     Remote address.
	 * @param int    $post_id Doc the image belongs to.
	 * @return string Local address, or '' when it could not be copied.
	 */
	private static function sideload( string $src, int $post_id ): string {
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			return '';
		}
		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
		$type = wp_check_filetype_and_ext( $tmp, $name );
		$ok   = ! empty( $type['type'] ) && 0 === strpos( $type['type'], 'image/' ) && 'image/svg+xml' !== $type['type'];
		if ( ! $ok || filesize( $tmp ) > self::MAX_BYTES ) {
			wp_delete_file( $tmp );
			return '';
		}
		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), $post_id );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return '';
		}
		$url = wp_get_attachment_url( (int) $id );
		return $url ? $url : '';
	}
}
