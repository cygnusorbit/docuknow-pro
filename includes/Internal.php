<?php
/**
 * Internal knowledge base: docs marked "Internal" are visible to logged-in users only.
 * Hidden from lists, search, the REST API, archives and sitemaps; a direct visit asks for a login.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Internal {

	public const META   = 'docuknow_internal';
	private const NONCE = 'docuknow_pro_internal';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		register_post_meta(
			'docuknow_doc',
			self::META,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		add_filter( 'docuknow_doc_query_args', array( self::class, 'hide_args' ) );
		add_filter( 'rest_docuknow_doc_query', array( self::class, 'hide_args' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'sitemap_args' ), 10, 2 );
		add_action( 'pre_get_posts', array( self::class, 'hide_main' ) );
		add_action( 'template_redirect', array( self::class, 'gate' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'gate_rest' ), 10, 3 );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes_docuknow_doc', array( self::class, 'add_box' ) );
			add_action( 'save_post_docuknow_doc', array( self::class, 'save' ) );
		}
	}

	/**
	 * Meta query that leaves out internal docs, merged with any existing one.
	 *
	 * @param array $args Query arguments.
	 */
	public static function hide_args( $args ): array {
		$args = (array) $args;
		if ( is_user_logged_in() ) {
			return $args;
		}
		$clause = array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::META,
				'value'   => '1',
				'compare' => '!=',
			),
		);
		if ( empty( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
			$args['meta_query'] = $clause; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- needed to hide internal docs from visitors.
		} else {
			$args['meta_query'] = array( 'relation' => 'AND', $args['meta_query'], $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		return $args;
	}

	/**
	 * Sitemap query for docs.
	 *
	 * @param array  $args      Query arguments.
	 * @param string $post_type Post type.
	 */
	public static function sitemap_args( $args, $post_type ): array {
		return 'docuknow_doc' === $post_type ? self::hide_args( $args ) : (array) $args;
	}

	/**
	 * Archives, searches and REST searches on the front end, for every query that can return docs (P200).
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function hide_main( $query ): void {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! $query instanceof \WP_Query || is_user_logged_in() ) {
			return;
		}
		$types   = (array) $query->get( 'post_type' );
		$any     = in_array( 'any', $types, true ) || ( $query->is_search() && array() === array_filter( $types ) );
		$has_doc = in_array( 'docuknow_doc', $types, true ) || $any;
		if ( ! $has_doc && ! ( $query->is_main_query() && $query->is_tax( array( 'docuknow_kb', 'docuknow_doc_cat' ) ) ) ) {
			return;
		}
		$args = self::hide_args( array( 'meta_query' => (array) $query->get( 'meta_query' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$query->set( 'meta_query', $args['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	/**
	 * Whether a doc is internal.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function is_internal( int $post_id ): bool {
		return 1 === (int) get_post_meta( $post_id, self::META, true );
	}

	/**
	 * A direct visit to an internal doc asks visitors to log in.
	 */
	public static function gate(): void {
		if ( is_user_logged_in() || ! is_singular( 'docuknow_doc' ) ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( $id && self::is_internal( $id ) ) {
			wp_safe_redirect( wp_login_url( (string) get_permalink( $id ) ) );
			exit;
		}
	}

	/**
	 * Refuse REST reads of one internal doc.
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function gate_rest( $response, $handler, $request ) {
		unset( $handler );
		if ( is_user_logged_in() || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}
		if ( preg_match( '#^/wp/v2/docuknow_doc/(\d+)#', $request->get_route(), $m ) && self::is_internal( (int) $m[1] ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Log in to read this doc.', 'docuknow-pro' ), array( 'status' => 401 ) );
		}
		return $response;
	}

	/**
	 * Meta box with a switch.
	 */
	public static function add_box(): void {
		if ( ! License::is_active() ) {
			return;
		}
		add_meta_box( 'docuknow_internal', __( 'Visibility', 'docuknow-pro' ), array( self::class, 'render_box' ), 'docuknow_doc', 'side', 'default' );
	}

	/**
	 * Meta box output.
	 *
	 * @param \WP_Post $post Doc.
	 */
	public static function render_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '<label class="dk dk-switch-row" data-dk-scheme="light"><input type="checkbox" class="dk-switch" role="switch" name="docuknow_internal" value="1"' . checked( self::is_internal( $post->ID ), true, false ) . ' /> <span class="dk-switch-row__label">' . esc_html__( 'Internal: logged-in users only', 'docuknow-pro' ) . '</span></label>';
		if ( class_exists( '\DocuKnow\Core\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue();
		}
	}

	/**
	 * Save the switch.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save( int $post_id ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, self::META, isset( $_POST['docuknow_internal'] ) ? 1 : 0 );
	}
}
