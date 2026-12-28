<?php
/**
 * Shows related docs and language links under a doc.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'append' ), 25 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Style for the blocks, only on a single doc.
	 */
	public static function assets(): void {
		if ( is_singular( 'docuknow_doc' ) ) {
			wp_enqueue_style( 'docuknow-aipro', DOCUKNOW_AIPRO_URL . 'assets/css/frontend.css', array(), DOCUKNOW_AIPRO_VERSION );
		}
	}

	/**
	 * Add the blocks after the doc text.
	 *
	 * @param string $content Content.
	 */
	public static function append( $content ) {
		if ( ! is_string( $content ) || ! is_singular( 'docuknow_doc' ) || ! in_the_loop() || ! is_main_query() || ! Addon::licensed() ) {
			return $content;
		}
		$s   = Settings::get();
		$id  = (int) get_the_ID();
		$out = '';
		if ( $s['related_on'] ) {
			$picks = Related::picks( $id );
			if ( $picks ) {
				$out .= '<aside class="dkaip-related"><h2>' . esc_html__( 'Related docs', 'docuknow-ai-pro' ) . '</h2><ul>';
				foreach ( $picks as $p ) {
					$out .= '<li><a href="' . esc_url( (string) get_permalink( $p ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</a></li>';
				}
				$out .= '</ul></aside>';
			}
		}
		if ( $s['trans_on'] ) {
			$out .= self::languages( $id );
		}
		return $content . $out;
	}

	/**
	 * Links between a doc and its published translations.
	 *
	 * @param int $id Doc id.
	 */
	private static function languages( int $id ): string {
		$links = array();
		$orig  = (int) get_post_meta( $id, Translate::OF, true );
		if ( $orig && 'publish' === get_post_status( $orig ) ) {
			$links[] = '<a href="' . esc_url( (string) get_permalink( $orig ) ) . '">' . esc_html__( 'Original', 'docuknow-ai-pro' ) . '</a>';
		}
		$root = $orig ? $orig : $id;
		$list = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => 'publish',
				'meta_key'       => Translate::OF, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small list.
				'meta_value'     => (string) $root, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 20,
				'post__not_in'   => array( $id ),
			)
		);
		foreach ( $list as $t ) {
			$links[] = '<a href="' . esc_url( (string) get_permalink( $t ) ) . '">' . esc_html( (string) get_post_meta( $t->ID, Translate::LANG, true ) ) . '</a>';
		}
		return $links ? '<p class="dkaip-langs">' . esc_html__( 'Also available in:', 'docuknow-ai-pro' ) . ' ' . implode( ', ', $links ) . '</p>' : '';
	}
}
