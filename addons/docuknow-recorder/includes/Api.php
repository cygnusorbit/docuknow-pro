<?php
/**
 * REST routes the extension calls. The extension signs in with a WordPress Application Password, so the normal
 * user capability check applies. Guides are always created as drafts.
 *
 * @package DocuKnowRecorder
 */

namespace DocuKnowRecorder;

defined( 'ABSPATH' ) || exit;

final class Api {

	public const MAX_STEPS = 30;
	public const MAX_IMAGE = 3145728;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes(): void {
		register_rest_route(
			'docuknow-recorder/v1',
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'ping' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			'docuknow-recorder/v1',
			'/guides',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
	}

	/**
	 * Who may use the routes: a signed-in user who can publish docs, when the switch is on and Pro is active.
	 *
	 * @return bool|\WP_Error
	 */
	public static function can() {
		if ( ! Settings::enabled() || ! Addon::licensed() ) {
			return new \WP_Error( 'docuknow_rec_off', __( 'The recorder is turned off on this site.', 'docuknow-recorder' ), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error( 'docuknow_rec_auth', __( 'Please sign in with an application password.', 'docuknow-recorder' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * Connection test.
	 */
	public static function ping(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'ok'   => true,
				'site' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'user' => wp_get_current_user()->display_name,
			)
		);
	}

	/**
	 * Save one image from a data URL into the media library.
	 *
	 * @param string $data    Data URL (png or jpeg).
	 * @param int    $post_id Parent doc.
	 * @param int    $n       Step number.
	 * @param string $alt     Alt text.
	 * @return int Attachment id, or 0.
	 */
	private static function image( string $data, int $post_id, int $n, string $alt ): int {
		$ext = 0 === strpos( $data, 'data:image/png;base64,' ) ? 'png' : ( 0 === strpos( $data, 'data:image/jpeg;base64,' ) ? 'jpg' : '' );
		if ( '' === $ext || strlen( $data ) > self::MAX_IMAGE * 1.4 ) {
			return 0;
		}
		$bytes = base64_decode( substr( $data, strpos( $data, ',' ) + 1 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- screenshot upload, checked below.
		$info  = is_string( $bytes ) && strlen( $bytes ) <= self::MAX_IMAGE ? getimagesizefromstring( $bytes ) : false;
		if ( ! $info || ! in_array( $info['mime'], array( 'image/png', 'image/jpeg' ), true ) ) {
			return 0;
		}
		$up = wp_upload_bits( 'docuknow-guide-' . $post_id . '-' . $n . '.' . ( 'image/png' === $info['mime'] ? 'png' : 'jpg' ), null, $bytes );
		if ( ! empty( $up['error'] ) ) {
			return 0;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => $info['mime'],
				'post_title'     => $alt,
				'post_status'    => 'inherit',
			),
			$up['file'],
			$post_id
		);
		if ( ! $att || is_wp_error( $att ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, '_wp_attachment_image_alt', $alt );
		return (int) $att;
	}

	/**
	 * Create a draft doc from recorded steps.
	 *
	 * @param \WP_REST_Request $req Request with title and steps [{text,image}].
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create( \WP_REST_Request $req ) {
		$title = trim( mb_substr( sanitize_text_field( (string) $req->get_param( 'title' ) ), 0, 120 ) );
		$steps = $req->get_param( 'steps' );
		if ( '' === $title || ! is_array( $steps ) || ! $steps || count( $steps ) > self::MAX_STEPS ) {
			return new \WP_Error( 'docuknow_rec_bad', __( 'A title and 1 to 30 steps are needed.', 'docuknow-recorder' ), array( 'status' => 400 ) );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => 'docuknow_doc',
				'post_status' => 'draft',
				'post_title'  => $title,
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$html = '';
		$n    = 0;
		foreach ( array_values( $steps ) as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			++$n;
			$text  = trim( mb_substr( sanitize_text_field( (string) ( $step['text'] ?? '' ) ), 0, 300 ) );
			$text  = '' === $text ? sprintf( /* translators: %d: step number. */ __( 'Step %d', 'docuknow-recorder' ), $n ) : $text;
			$html .= "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . esc_html( $n . '. ' . $text ) . "</h3>\n<!-- /wp:heading -->\n\n";
			$att   = isset( $step['image'] ) && is_string( $step['image'] ) ? self::image( $step['image'], (int) $id, $n, $text ) : 0;
			if ( $att ) {
				$src   = (string) wp_get_attachment_url( $att );
				$html .= '<!-- wp:image {"id":' . $att . ",\"sizeSlug\":\"large\"} -->\n<figure class=\"wp-block-image size-large\"><img src=\"" . esc_url( $src ) . '" alt="' . esc_attr( $text ) . '" class="wp-image-' . $att . "\"/></figure>\n<!-- /wp:image -->\n\n";
			}
		}
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $html,
			)
		);
		return rest_ensure_response(
			array(
				'id'   => (int) $id,
				'edit' => esc_url_raw( (string) get_edit_post_link( $id, 'raw' ) ),
			)
		);
	}
}
