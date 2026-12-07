<?php
/**
 * Chatbot extras: saves questions (when the owner turns it on), adds a handoff to support or an email form when
 * the docs had no answer, and takes the lead form posts.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

defined( 'ABSPATH' ) || exit;

final class Chatx {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'docuknow_ai_chat_done', array( self::class, 'record' ), 10, 4 );
		add_filter( 'docuknow_ai_chat_response', array( self::class, 'handoff' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Save a question.
	 *
	 * @param string $q     Question.
	 * @param bool   $found Answered from the docs.
	 * @param int[]  $docs  Doc ids used.
	 * @param string $sid   Conversation id.
	 */
	public static function record( $q, $found, $docs, $sid ): void {
		if ( ! Addon::licensed() || ! Settings::get()['save_chats'] ) {
			return;
		}
		Store::add( 'q', (string) $sid, (string) $q, (bool) $found, (array) $docs );
	}

	/**
	 * Add a handoff to answers that came up empty.
	 *
	 * @param array $resp  Response.
	 * @param bool  $found Answered.
	 * @return array
	 */
	public static function handoff( $resp, $found ) {
		$s = Settings::get();
		if ( $found || ! Addon::licensed() || ! is_array( $resp ) || ( '' === $s['support_url'] && ! $s['lead_on'] ) ) {
			return $resp;
		}
		$h = array( 'message' => __( 'Want a person to help?', 'docuknow-ai-pro' ) );
		if ( '' !== $s['support_url'] ) {
			$h['url']   = $s['support_url'];
			$h['label'] = __( 'Contact support', 'docuknow-ai-pro' );
		}
		if ( $s['lead_on'] ) {
			$h['lead'] = array(
				'url'         => esc_url_raw( rest_url( 'docuknow-ai-pro/v1/lead' ) ),
				'placeholder' => __( 'Your email', 'docuknow-ai-pro' ),
				'button'      => __( 'Send', 'docuknow-ai-pro' ),
				'thanks'      => __( 'Thank you. We will write to you.', 'docuknow-ai-pro' ),
			);
		}
		$resp['handoff'] = $h;
		return $resp;
	}

	/**
	 * Lead route. Public on purpose; the handler checks the switch, the license and a rate limit.
	 */
	public static function routes(): void {
		register_rest_route(
			'docuknow-ai-pro/v1',
			'/lead',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'lead' ),
				'permission_callback' => '__return_true', // Visitors leave an email; limited below.
			)
		);
	}

	/**
	 * Save an email left in the chat.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function lead( \WP_REST_Request $req ) {
		$s = Settings::get();
		if ( ! Addon::licensed() || ! $s['lead_on'] ) {
			return new \WP_Error( 'docuknow_aipro_off', __( 'Not available.', 'docuknow-ai-pro' ), array( 'status' => 403 ) );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'docuknow_aipro_email', __( 'Please enter a valid email.', 'docuknow-ai-pro' ), array( 'status' => 400 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'dkaip_lead_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			return new \WP_Error( 'docuknow_aipro_rate', __( 'Too many tries. Please wait.', 'docuknow-ai-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$q   = mb_substr( trim( wp_strip_all_tags( (string) $req->get_param( 'q' ) ) ), 0, 300 );
		$sid = substr( (string) preg_replace( '/[^a-zA-Z0-9]/', '', (string) $req->get_param( 'sid' ) ), 0, 32 );
		Store::add( 'lead', $sid, $q, false, array(), $email );
		if ( '' !== $s['notify'] ) {
			wp_mail( $s['notify'], __( 'A visitor left an email in the docs chat', 'docuknow-ai-pro' ), sprintf( /* translators: 1: email, 2: question. */ __( "Email: %1\$s\nQuestion: %2\$s", 'docuknow-ai-pro' ), $email, $q ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
