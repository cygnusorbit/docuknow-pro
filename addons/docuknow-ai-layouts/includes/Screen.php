<?php
/**
 * DocuKnow > AI Layouts screen. Describe, preview, save as a pack. All steps use admin AJAX with a nonce and
 * the manage_options capability.
 *
 * @package DocuKnowAILayouts
 */

namespace DocuKnowAILayouts;

use DocuKnow\Core\Admin\Ui;
use DocuKnow\Core\Layout\Choices;

defined( 'ABSPATH' ) || exit;

final class Screen {

	public const SLUG  = 'docuknow-ai-layouts';
	public const NONCE = 'docuknow_ailay';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 43 );
		add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) ); // @dk-ailay-tab
		add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ), 12 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_docuknow_ailay_generate', array( self::class, 'generate' ) );
		add_action( 'wp_ajax_docuknow_ailay_save', array( self::class, 'save' ) );
	}

	/**
	 * Keep this page out of the sidebar: it is a tab inside Settings.
	 *
	 * @param array $slugs Settings tab pages.
	 */
	public static function tab_slug( $slugs ): array {
		$slugs   = (array) $slugs;
		$slugs[] = self::SLUG;
		return $slugs;
	}

	/**
	 * The AI Layouts tab, placed after the other AI tabs.
	 *
	 * @param array $tabs Settings tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs  = (array) $tabs;
		$after = 'mcp';
		foreach ( array( 'aipro', 'ai' ) as $key ) {
			if ( isset( $tabs[ $key ] ) ) {
				$after = $key;
				break;
			}
		}
		$entry = array( __( 'AI Layouts', 'docuknow-ai-layouts' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		$out   = array();
		$added = false;
		foreach ( $tabs as $key => $tab ) {
			$out[ $key ] = $tab;
			if ( $after === $key ) {
				$out['ailay'] = $entry;
				$added        = true;
			}
		}
		if ( ! $added ) {
			$out['ailay'] = $entry;
		}
		return $out;
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'AI Layouts', 'docuknow-ai-layouts' ), __( 'AI Layouts', 'docuknow-ai-layouts' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Script for the screen.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ): void {
		if ( 'docuknow_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'docuknow-ailay', DOCUKNOW_AILAY_URL . 'assets/js/screen.js', array(), DOCUKNOW_AILAY_VERSION, true );
		wp_enqueue_style( 'docuknow-ailay', DOCUKNOW_AILAY_URL . 'assets/css/screen.css', array(), DOCUKNOW_AILAY_VERSION );
		wp_enqueue_style( 'docuknow-features', DOCUKNOW_URL . 'assets/css/features.css', array( 'docuknow-admin-ui' ), \DocuKnow\Core\Assets::ver( 'assets/css/features.css' ) );
		wp_localize_script(
			'docuknow-ailay',
			'dkAiLay',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'working' => __( 'Building your layout...', 'docuknow-ai-layouts' ),
				'saving'  => __( 'Saving...', 'docuknow-ai-layouts' ),
				'saved'   => __( 'Saved as a pack. Pick it under Settings, Frontend Design.', 'docuknow-ai-layouts' ),
				'colors'  => __( 'Colors', 'docuknow-ai-layouts' ),
				'layout'  => __( 'Layout', 'docuknow-ai-layouts' ),
				'none'    => __( 'The AI kept the current colors.', 'docuknow-ai-layouts' ),
			)
		);
	}

	/**
	 * Common checks for AJAX.
	 */
	private static function guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'docuknow-ai-layouts' ) ), 403 );
		}
	}

	/**
	 * Build a draft and keep it for an hour.
	 */
	public static function generate(): void {
		self::guard();
		$module  = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$request = isset( $_POST['request'] ) ? sanitize_textarea_field( wp_unslash( $_POST['request'] ) ) : '';
		$draft   = Builder::generate( $module, $request );
		if ( is_wp_error( $draft ) ) {
			wp_send_json_error( array( 'message' => $draft->get_error_message() ), 422 );
		}
		$id = wp_generate_password( 12, false );
		set_transient( 'dkailay_' . get_current_user_id() . '_' . $id, $draft, HOUR_IN_SECONDS );
		wp_send_json_success(
			array(
				'draft'   => $id,
				'name'    => $draft['name'],
				'colors'  => $draft['colors'],
				'outline' => Builder::outline( $draft['layout'] ),
			)
		);
	}

	/**
	 * Save the draft as a pack.
	 */
	public static function save(): void {
		self::guard();
		$id    = isset( $_POST['draft'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['draft'] ) ) ) : '';
		$name  = isset( $_POST['name'] ) ? trim( mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 60 ) ) : '';
		$draft = get_transient( 'dkailay_' . get_current_user_id() . '_' . $id );
		if ( ! is_array( $draft ) ) {
			wp_send_json_error( array( 'message' => __( 'This draft has expired. Build it again.', 'docuknow-ai-layouts' ) ), 410 );
		}
		if ( '' !== $name ) {
			$draft['name'] = $name;
		}
		$pack = Builder::save( $draft );
		if ( is_wp_error( $pack ) ) {
			wp_send_json_error( array( 'message' => $pack->get_error_message() ), 500 );
		}
		delete_transient( 'dkailay_' . get_current_user_id() . '_' . $id );
		wp_send_json_success( array( 'pack' => $pack ) );
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'docuknow-ai-layouts' ) );
		}
		$labels = array(
			'docs'      => __( 'Docs', 'docuknow-ai-layouts' ),
			'kb'        => __( 'Knowledge base', 'docuknow-ai-layouts' ),
			'changelog' => __( 'Changelog', 'docuknow-ai-layouts' ),
			'pricing'   => __( 'Price Table', 'docuknow-ai-layouts' ),
		);
		Ui::open( __( 'Settings', 'docuknow-ai-layouts' ) );
		echo '<div class="dkx-settings">' . Ui::nav( 'ailay' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		if ( ! Addon::licensed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'You can try the builder, but saving a pack needs an active DocuKnow Pro license.', 'docuknow-ai-layouts' ) . '</p></div>';
		}
		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Describe the look', 'docuknow-ai-layouts' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Your words go to your AI provider. The AI answer is checked against the DocuKnow layout rules before you see it. It is saved as a template pack, so you can pick it or go back at any time.', 'docuknow-ai-layouts' ) . '</p>';
		echo '<label class="dkf-field" for="dkailay-module"><span class="dkf-field__text"><strong>' . esc_html__( 'Page type', 'docuknow-ai-layouts' ) . '</strong></span><select id="dkailay-module" class="dkf-input">';
		foreach ( array_keys( Choices::all() ) as $module ) {
			echo '<option value="' . esc_attr( $module ) . '">' . esc_html( $labels[ $module ] ?? $module ) . '</option>';
		}
		echo '</select></label>';
		echo '<div class="dkf-field dkf-field--stack"><label for="dkailay-request"><strong>' . esc_html__( 'What should it look like?', 'docuknow-ai-layouts' ) . '</strong></label><textarea id="dkailay-request" class="dkf-area" rows="4" maxlength="600" placeholder="' . esc_attr__( 'Example: search on top, categories on the left, a calm green brand', 'docuknow-ai-layouts' ) . '"></textarea></div>';
		echo '<p class="dkx-card__actions dkx-card__actions--bar"><button type="button" class="dk-btn dk-btn--primary" data-dkailay-go>' . esc_html__( 'Build layout', 'docuknow-ai-layouts' ) . '</button> <span data-dkailay-status role="status"></span></p></div>';
		echo '<div class="dkx-card dkx-card--sec" data-dkailay-preview hidden><h2>' . esc_html__( 'Preview', 'docuknow-ai-layouts' ) . '</h2><div data-dkailay-body></div>';
		echo '<label class="dkf-field" for="dkailay-name"><span class="dkf-field__text"><strong>' . esc_html__( 'Pack name', 'docuknow-ai-layouts' ) . '</strong></span><input id="dkailay-name" type="text" class="dkf-input" maxlength="60" /></label>';
		echo '<p class="dkx-card__actions dkx-card__actions--bar"><button type="button" class="dk-btn dk-btn--primary" data-dkailay-save>' . esc_html__( 'Save as a pack', 'docuknow-ai-layouts' ) . '</button> <span data-dkailay-saved role="status"></span></p></div>';
		echo '</div></div>';
		Ui::close();
	}
}
