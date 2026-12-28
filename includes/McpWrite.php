<?php
/**
 * MCP write access (Pro): lets a connected app create draft docs and edit existing ones.
 * The core MCP server is read-only. This class adds two tools and one switch through core filters.
 * Off by default. New docs are always drafts. Content goes through wp_kses_post().
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

use DocuKnow\Modules\Docs\Components;
use DocuKnow\Core\Mcp;

defined( 'ABSPATH' ) || exit;

final class McpWrite {

	public const OPTION = 'docuknow_pro_mcp_write';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		if ( ! class_exists( '\DocuKnow\Core\Mcp' ) ) {
			return;
		}
		add_filter( 'docuknow_mcp_tools', array( self::class, 'tools' ) );
		add_filter( 'docuknow_mcp_call', array( self::class, 'call' ), 10, 3 );
		add_action( 'docuknow_mcp_settings', array( self::class, 'field' ) );
		add_action( 'docuknow_mcp_save', array( self::class, 'save' ) );
	}

	/**
	 * Whether write access is switched on.
	 */
	public static function enabled(): bool {
		return (bool) get_option( self::OPTION, 0 );
	}

	/**
	 * Add the write tools to the tool list.
	 *
	 * @param array $tools Tools from core.
	 */
	public static function tools( $tools ): array {
		$tools = (array) $tools;
		if ( ! self::enabled() ) {
			return $tools;
		}
		$obj = static function ( array $props, array $req ): array {
			return array( 'type' => 'object', 'properties' => $props, 'required' => $req );
		};
		$str = array( 'type' => 'string' );
		$int = array( 'type' => 'integer' );

		$tools[] = array( 'name' => 'create_doc', 'description' => 'Create a draft doc (never published by this tool).', 'inputSchema' => $obj( array( 'title' => $str, 'content' => $str, 'category' => $str ), array( 'title' ) ) );
		$tools[] = array( 'name' => 'update_doc', 'description' => 'Change the title or content of an existing doc. Keeps its status.', 'inputSchema' => $obj( array( 'id' => $int, 'title' => $str, 'content' => $str ), array( 'id' ) ) );
		return $tools;
	}

	/**
	 * Answer a write tool call.
	 *
	 * @param mixed  $res  Result so far (null when no one answered).
	 * @param string $name Tool name.
	 * @param array  $a    Arguments.
	 */
	public static function call( $res, $name, $a ) {
		if ( null !== $res || ! in_array( $name, array( 'create_doc', 'update_doc' ), true ) ) {
			return $res;
		}
		if ( ! self::enabled() ) {
			return Mcp::result( 'Write access is off for this site.', true );
		}
		$a = (array) $a;
		return 'create_doc' === $name ? self::create( $a ) : self::update( $a );
	}

	/**
	 * Create a draft doc.
	 *
	 * @param array $a Arguments.
	 */
	private static function create( array $a ): array {
		$title = isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '';
		if ( '' === $title ) {
			return Mcp::result( 'title is required', true );
		}
		$id = wp_insert_post(
			array(
				'post_type'    => Components::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => isset( $a['content'] ) ? wp_kses_post( (string) $a['content'] ) : '',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return Mcp::result( $id->get_error_message(), true );
		}
		if ( ! empty( $a['category'] ) ) {
			wp_set_object_terms( (int) $id, sanitize_title( (string) $a['category'] ), Components::TAX_CAT );
		}
		return Mcp::result( array( 'id' => (int) $id, 'status' => 'draft' ) );
	}

	/**
	 * Change the title or content of an existing doc. Keeps its status.
	 *
	 * @param array $a Arguments.
	 */
	private static function update( array $a ): array {
		$post = get_post( (int) ( $a['id'] ?? 0 ) );
		if ( ! $post || Components::POST_TYPE !== $post->post_type ) {
			return Mcp::result( 'Doc not found.', true );
		}
		$upd = array( 'ID' => $post->ID );
		if ( isset( $a['title'] ) ) {
			$upd['post_title'] = sanitize_text_field( (string) $a['title'] );
		}
		if ( isset( $a['content'] ) ) {
			$upd['post_content'] = wp_kses_post( (string) $a['content'] );
		}
		$r = wp_update_post( $upd, true );
		return is_wp_error( $r ) ? Mcp::result( $r->get_error_message(), true ) : Mcp::result( array( 'id' => $post->ID, 'status' => $post->post_status ) );
	}

	/**
	 * Switch shown on the core MCP screen.
	 */
	public static function field(): void {
		echo \DocuKnow\Core\Admin\Ui::switch_row( self::OPTION, self::enabled(), __( 'Allow write access (Pro)', 'docuknow-pro' ), __( 'Lets connected apps create draft docs and edit existing ones. Leave off for read-only.', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Ui::switch_row().
	}

	/**
	 * Save the switch. Core has already checked the nonce and manage_options.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::OPTION, empty( $_POST[ self::OPTION ] ) ? 0 : 1, false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- core McpPage::handle() verified the nonce before this hook.
	}
}
