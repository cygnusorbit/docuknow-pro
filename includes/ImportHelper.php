<?php
/**
 * Shared helpers for API Docs, Git sync and help desk imports: categories inside a product, and
 * create-or-update of a doc found by its source key, so a second run updates instead of duplicating.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class ImportHelper {

	public const KEY  = 'dkp_source_key';
	public const HASH = 'dkp_source_hash';

	/**
	 * Products as id => name.
	 *
	 * @return array<int,string>
	 */
	public static function products(): array {
		$out   = array();
		$terms = taxonomy_exists( 'docuknow_product' ) ? get_terms(
			array(
				'taxonomy'   => 'docuknow_product',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$out[ (int) $t->term_id ] = $t->name;
		}
		return $out;
	}

	/**
	 * Product select field.
	 *
	 * @param string $name     Field name.
	 * @param int    $selected Selected id.
	 */
	public static function product_select( string $name, int $selected ): string {
		$current = class_exists( '\DocuKnow\Modules\Docs\Product' ) ? \DocuKnow\Modules\Docs\Product::current() : 0;
		$selected = $selected ? $selected : $current;
		$html     = '<select name="' . esc_attr( $name ) . '">';
		foreach ( self::products() as $id => $label ) {
			$html .= '<option value="' . esc_attr( (string) $id ) . '"' . selected( $selected, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * A valid product id, or the current product.
	 *
	 * @param int $product Product id.
	 */
	public static function product( int $product ): int {
		if ( $product && term_exists( $product, 'docuknow_product' ) ) {
			return $product;
		}
		return class_exists( '\DocuKnow\Modules\Docs\Product' ) ? \DocuKnow\Modules\Docs\Product::current() : 0;
	}

	/**
	 * Find or make a doc category by name under a parent, tied to the product.
	 *
	 * @param string $name    Category name.
	 * @param int    $parent  Parent term id (0 = top level).
	 * @param int    $product Product id.
	 * @return int Term id, or 0.
	 */
	public static function category( string $name, int $parent, int $product ): int {
		$name = trim( wp_strip_all_tags( $name ) );
		if ( '' === $name || ! taxonomy_exists( 'docuknow_doc_cat' ) ) {
			return 0;
		}
		$found = get_terms(
			array(
				'taxonomy'   => 'docuknow_doc_cat',
				'hide_empty' => false,
				'name'       => $name,
				'parent'     => $parent,
				'fields'     => 'ids',
			)
		);
		foreach ( is_array( $found ) ? $found : array() as $id ) {
			$own = (int) get_term_meta( (int) $id, 'docuknow_product', true );
			if ( ! $product || ! $own || $own === $product ) {
				return (int) $id;
			}
		}
		$slug = sanitize_title( $name . ( $parent ? '-' . $parent : '' ) );
		$made = wp_insert_term( $name, 'docuknow_doc_cat', array( 'parent' => $parent, 'slug' => term_exists( $slug, 'docuknow_doc_cat' ) ? $slug . '-' . wp_rand( 100, 999 ) : $slug ) );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		if ( $product ) {
			update_term_meta( (int) $made['term_id'], 'docuknow_product', $product );
		}
		return (int) $made['term_id'];
	}

	/**
	 * The doc that came from a source key, or 0.
	 *
	 * @param string $key Source key.
	 */
	public static function find( string $key ): int {
		$ids = get_posts(
			array(
				'post_type'      => 'docuknow_doc',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per imported item.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Create or update a doc from imported content. Unchanged content (same hash) is left alone.
	 * An existing doc keeps its status, so a published doc stays published.
	 *
	 * @param string $key  Source key (unique per source item).
	 * @param array  $data title, content, status, product, cats (int[]), order, source_url, excerpt.
	 * @return array{id:int,state:string} state: created, updated, same or failed.
	 */
	public static function upsert( string $key, array $data ): array {
		$title   = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		$content = wp_kses_post( (string) ( $data['content'] ?? '' ) );
		if ( '' === $title ) {
			return array( 'id' => 0, 'state' => 'failed' );
		}
		$hash   = md5( $title . "\n" . $content . "\n" . implode( ',', (array) ( $data['cats'] ?? array() ) ) . "\n" . (string) ( $data['order'] ?? '' ) );
		$id     = self::find( $key );
		$status = in_array( (string) ( $data['status'] ?? 'draft' ), array( 'draft', 'publish', 'pending', 'private' ), true ) ? (string) $data['status'] : 'draft';
		if ( $id && get_post_meta( $id, self::HASH, true ) === $hash ) {
			return array( 'id' => $id, 'state' => 'same' );
		}
		$post = array(
			'post_type'    => 'docuknow_doc',
			'post_title'   => $title,
			'post_content' => $content,
		);
		if ( isset( $data['order'] ) && '' !== (string) $data['order'] ) {
			$post['menu_order'] = (int) $data['order'];
		}
		if ( isset( $data['excerpt'] ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( (string) $data['excerpt'] );
		}
		if ( $id ) {
			$post['ID'] = $id;
			$res        = wp_update_post( wp_slash( $post ), true );
			$state      = 'updated';
		} else {
			$post['post_status'] = $status;
			$res                 = wp_insert_post( wp_slash( $post ), true );
			$state               = 'created';
		}
		if ( is_wp_error( $res ) || ! $res ) {
			return array( 'id' => 0, 'state' => 'failed' );
		}
		$id = (int) $res;
		update_post_meta( $id, self::KEY, $key );
		update_post_meta( $id, self::HASH, $hash );
		update_post_meta( $id, 'docuknow_imported_at', time() );
		if ( ! empty( $data['source_url'] ) ) {
			update_post_meta( $id, 'docuknow_source_url', esc_url_raw( (string) $data['source_url'] ) );
		}
		$product = (int) ( $data['product'] ?? 0 );
		if ( $product ) {
			wp_set_object_terms( $id, array( $product ), 'docuknow_product' );
		}
		$cats = array_values( array_filter( array_map( 'intval', (array) ( $data['cats'] ?? array() ) ) ) );
		if ( $cats ) {
			wp_set_object_terms( $id, $cats, 'docuknow_doc_cat' );
		}
		return array( 'id' => $id, 'state' => $state );
	}

	/**
	 * Docs that came from a source (key prefix) but are not in the given key list.
	 *
	 * @param string   $prefix Key prefix.
	 * @param string[] $keep   Keys still present.
	 * @return int[]
	 */
	public static function orphans( string $prefix, array $keep ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", self::KEY, $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one admin action, keys only.
		$keep = array_flip( $keep );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			if ( ! isset( $keep[ (string) $r->meta_value ] ) ) {
				$out[] = (int) $r->post_id;
			}
		}
		return $out;
	}

	/**
	 * Short result line.
	 *
	 * @param array<string,int> $counts created, updated, same, failed, drafted.
	 */
	public static function summary( array $counts ): string {
		/* translators: 1: created, 2: updated, 3: unchanged, 4: failed. */
		$text = sprintf( __( '%1$d created, %2$d updated, %3$d unchanged, %4$d failed.', 'docuknow-pro' ), (int) ( $counts['created'] ?? 0 ), (int) ( $counts['updated'] ?? 0 ), (int) ( $counts['same'] ?? 0 ), (int) ( $counts['failed'] ?? 0 ) );
		if ( ! empty( $counts['drafted'] ) ) {
			/* translators: %d: number of docs. */
			$text .= ' ' . sprintf( _n( '%d doc whose source is gone was moved to drafts.', '%d docs whose source is gone were moved to drafts.', (int) $counts['drafted'], 'docuknow-pro' ), (int) $counts['drafted'] );
		}
		return $text;
	}

	/**
	 * Store a one-time notice for the current user.
	 *
	 * @param string $text Text.
	 * @param string $type success, warning or error.
	 */
	public static function notice( string $text, string $type = 'success' ): void {
		set_transient( 'dkp_notice_' . get_current_user_id(), array( 'text' => $text, 'type' => $type ), 120 );
	}

	/**
	 * Print and clear the notice.
	 */
	public static function print_notice(): void {
		$key = 'dkp_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( is_array( $n ) && ! empty( $n['text'] ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-' . esc_attr( in_array( $n['type'], array( 'success', 'warning', 'error' ), true ) ? $n['type'] : 'info' ) . '"><p>' . esc_html( (string) $n['text'] ) . '</p></div>';
		}
	}

	/**
	 * Guard for admin-post actions: capability, license, nonce.
	 *
	 * @param string $nonce Nonce action.
	 */
	public static function guard( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	/**
	 * Back to the Integrations screen, at a section.
	 *
	 * @param string $section Anchor.
	 */
	public static function back( string $section ): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . IntegrationsScreen::SLUG ) . '#' . $section );
		exit;
	}

	/**
	 * Toggle-slide switch row (DocuKnow style).
	 *
	 * @param string $name  Field name.
	 * @param bool   $on    Checked.
	 * @param string $label Label.
	 */
	public static function switch_row( string $name, bool $on, string $label ): string {
		return '<p class="dkp-switch"><label class="dk dk-switch-row" data-dk-scheme="light"><input type="checkbox" class="dk-switch" role="switch" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . ' /> <span class="dk-switch-row__label">' . esc_html( $label ) . '</span></label></p>';
	}

	/**
	 * Secret stored lightly obscured (not plain text in exports of the options table). This is not
	 * encryption: anyone with database access and the site salts can read it.
	 *
	 * @param string $value Secret.
	 */
	public static function seal( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$out = '';
		$len = strlen( $value );
		for ( $i = 0; $i < $len; $i++ ) {
			$out .= $value[ $i ] ^ $key[ $i % 32 ];
		}
		return 'dk1:' . base64_encode( $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- reversible storage of the user's own token.
	}

	/**
	 * Read a sealed secret.
	 *
	 * @param string $value Stored value.
	 */
	public static function unseal( string $value ): string {
		if ( 0 !== strpos( $value, 'dk1:' ) ) {
			return $value;
		}
		$raw = base64_decode( substr( $value, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see seal().
		if ( false === $raw ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$out = '';
		$len = strlen( $raw );
		for ( $i = 0; $i < $len; $i++ ) {
			$out .= $raw[ $i ] ^ $key[ $i % 32 ];
		}
		return $out;
	}
}
