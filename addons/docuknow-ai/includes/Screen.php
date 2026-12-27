<?php
/**
 * DocuKnow > AI screen: provider and key, chatbot switch, limits, compile helper, usage.
 *
 * @package DocuKnowAI
 */

namespace DocuKnowAI;

use DocuKnow\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class Screen {

	public const SLUG = 'docuknow-ai';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 41 );
		add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) ); // @dk-ai-tab
		add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ) );
		add_action( 'admin_post_docuknow_ai_save', array( self::class, 'save' ) );
		add_action( 'admin_post_docuknow_ai_chat_save', array( self::class, 'chat_save' ) );
		add_action( 'docuknow_chatbot_settings', array( self::class, 'chat_card' ), 10 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Keep the AI page out of the sidebar: it is a tab inside Settings.
	 *
	 * @param array $slugs Settings tab pages.
	 */
	public static function tab_slug( $slugs ): array {
		$slugs   = (array) $slugs;
		$slugs[] = self::SLUG;
		return $slugs;
	}

	/**
	 * The AI Settings tab, placed after MCP.
	 *
	 * @param array $tabs Settings tabs.
	 */
	public static function tab( $tabs ): array {
		$entry = array( __( 'AI Settings', 'docuknow-ai' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		$out   = array();
		$added = false;
		foreach ( (array) $tabs as $key => $tab ) {
			$out[ $key ] = $tab;
			if ( 'mcp' === $key ) {
				$out['ai'] = $entry;
				$added     = true;
			}
		}
		if ( ! $added ) {
			$out['ai'] = $entry;
		}
		return $out;
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'AI', 'docuknow-ai' ), __( 'AI', 'docuknow-ai' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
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
		wp_enqueue_script( 'docuknow-ai-screen', DOCUKNOW_AI_URL . 'assets/js/screen.js', array(), DOCUKNOW_AI_VERSION, true );
		wp_localize_script(
			'docuknow-ai-screen',
			'dkAiScreen',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Compile::NONCE ),
				'testing' => __( 'Testing...', 'docuknow-ai' ),
				'working' => __( 'Working...', 'docuknow-ai' ),
				'none'    => __( 'Every doc already has a category.', 'docuknow-ai' ),
				'nomatch' => __( 'No good match', 'docuknow-ai' ),
				'accept'  => __( 'Accept', 'docuknow-ai' ),
				'skip'    => __( 'Skip', 'docuknow-ai' ),
				'done'    => __( 'Saved', 'docuknow-ai' ),
			)
		);
	}

	/**
	 * Save the form.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-ai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_ai_save' );
		Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in Settings::save().
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => self::SLUG,
					'dkai_m' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Whether core shows chatbot settings on its own screen.
	 */
	private static function on_chatbot_screen(): bool {
		return defined( '\\DocuKnow\\Modules\\Chatbot\\Settings::HOOK' );
	}

	/**
	 * The two chatbot switches.
	 *
	 * @param array $s Settings.
	 */
	private static function chat_rows( array $s ): void {
		echo Ui::switch_row( 'chat_on', (bool) $s['chat_on'], __( 'Turn the AI chatbot on', 'docuknow-ai' ), __( 'Show the chatbot where you place the shortcode [docuknow_chat]. Visitor questions and matching doc excerpts are sent to your AI provider.', 'docuknow-ai' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::switch_row( 'hide_internal', (bool) $s['hide_internal'], __( 'Keep internal docs out of chatbot answers', 'docuknow-ai' ), __( 'Docs marked internal (Pro) are not used by the chatbot. Drafts, private and password docs are never used.', 'docuknow-ai' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Say whether the AI provider is set up, with a link to the setup screen.
	 *
	 * @param array $s Settings.
	 */
	private static function api_notice( array $s ): void {
		$url   = admin_url( 'admin.php?page=' . self::SLUG );
		$local = 'openai' === $s['provider'] && in_array( wp_parse_url( $s['base_url'], PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true );
		if ( 'mock' !== $s['provider'] && ( Settings::has_key() || $local ) ) {
			echo '<p class="description">' . esc_html__( 'Uses the AI provider set up under AI Settings.', 'docuknow-ai' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Change provider or API key', 'docuknow-ai' ) . '</a></p>';
			return;
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The AI chatbot needs an AI provider and an API key before it can give AI answers.', 'docuknow-ai' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Set up the API', 'docuknow-ai' ) . '</a></p></div>';
	}

	/**
	 * Card on the Chatbot Settings screen.
	 */
	public static function chat_card(): void {
		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'AI chatbot', 'docuknow-ai' ) . ' <span class="dkx-pro">' . esc_html__( 'Pro', 'docuknow-ai' ) . '</span></h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_ai_chat_save" />';
		wp_nonce_field( 'docuknow_ai_chat_save' );
		self::api_notice( Settings::get() );
		self::chat_rows( Settings::get() );
		echo '<p><button type="submit" class="dk-btn dk-btn--primary">' . esc_html__( 'Save', 'docuknow-ai' ) . '</button></p></form></div>';
	}

	/**
	 * Save the chatbot switches only.
	 */
	public static function chat_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-ai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_ai_chat_save' );
		Settings::save_chat( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- switches are read as on or off only.
		wp_safe_redirect( add_query_arg( array( 'page' => 'docuknow-chatbot', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'docuknow-ai' ) );
		}
		$s     = Settings::get();
		$usage = Usage::get();
		$msg   = isset( $_GET['dkai_m'] ) ? sanitize_key( wp_unslash( $_GET['dkai_m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		Ui::open( __( 'Settings', 'docuknow-ai' ) );
		echo '<div class="dkx-settings">' . Ui::nav( 'ai' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		if ( 'saved' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'docuknow-ai' ) . '</p></div>';
		}
		echo '<div class="dkx-grid">';
		echo Ui::stat( __( 'AI requests this month', 'docuknow-ai' ), (int) $usage['n'], 'bolt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::stat().
		echo '</div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Provider and key', 'docuknow-ai' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_ai_save" />';
		wp_nonce_field( 'docuknow_ai_save' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="dkai-provider">' . esc_html__( 'Provider', 'docuknow-ai' ) . '</label></th><td><select id="dkai-provider" name="provider" data-dkai-provider>';
		foreach ( Addon::providers() as $provider ) {
			echo '<option value="' . esc_attr( $provider->id() ) . '"' . selected( $s['provider'], $provider->id(), false ) . '>' . esc_html( $provider->label() ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr data-dkai-real><th scope="row"><label for="dkai-model">' . esc_html__( 'Model', 'docuknow-ai' ) . '</label></th><td><input id="dkai-model" class="regular-text" type="text" name="model" value="' . esc_attr( $s['model'] ) . '" placeholder="' . esc_attr__( 'Leave empty for the default', 'docuknow-ai' ) . '" /></td></tr>';
		echo '<tr data-dkai-url><th scope="row"><label for="dkai-url">' . esc_html__( 'Service address', 'docuknow-ai' ) . '</label></th><td><input id="dkai-url" class="regular-text code" type="url" name="base_url" value="' . esc_attr( $s['base_url'] ) . '" placeholder="https://api.openai.com/v1" /><p class="description">' . esc_html__( 'Use https. For a model on this computer, http://localhost is allowed.', 'docuknow-ai' ) . '</p></td></tr>';
		echo '<tr data-dkai-real><th scope="row"><label for="dkai-key">' . esc_html__( 'API key', 'docuknow-ai' ) . '</label></th><td><input id="dkai-key" class="regular-text code" type="password" name="key" value="" autocomplete="new-password" placeholder="' . esc_attr( Settings::has_key() ? __( 'A key is saved. Type a new one to replace it.', 'docuknow-ai' ) : __( 'Paste your key', 'docuknow-ai' ) ) . '" /><p class="description">' . esc_html__( 'Stored encrypted and never shown again. You pay your AI provider directly.', 'docuknow-ai' ) . '</p>';
		if ( Settings::has_key() ) {
			echo Ui::switch_row( 'remove_key', false, __( 'Remove the saved key', 'docuknow-ai' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::switch_row().
		}
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="dkai-cap">' . esc_html__( 'Monthly request limit', 'docuknow-ai' ) . '</label></th><td><input id="dkai-cap" type="number" min="0" max="100000" name="cap" value="' . esc_attr( (string) $s['cap'] ) . '" /><p class="description">' . esc_html__( 'Stops AI calls for the month when reached. 0 means no limit. This counts requests, not money.', 'docuknow-ai' ) . '</p><p class="description"><strong>' . esc_html__( 'About cost:', 'docuknow-ai' ) . '</strong> ' . esc_html__( 'Every chatbot question, writing task and category suggestion is one paid request to your AI provider, billed to your own account, not by DocuKnow. Longer docs and longer answers cost more. Set a spending limit in your provider account as well.', 'docuknow-ai' ) . '</p></td></tr>';
		echo '</table>';
		if ( self::on_chatbot_screen() ) {
			echo '<input type="hidden" name="keep_chat" value="1" /><p class="description"><a href="' . esc_url( admin_url( 'admin.php?page=docuknow-chatbot' ) ) . '">' . esc_html__( 'The chatbot switches are under Chatbot Settings.', 'docuknow-ai' ) . '</a></p>';
		} else {
			self::chat_rows( $s );
		}
		echo '<p><button type="submit" class="dk-btn dk-btn--primary">' . esc_html__( 'Save', 'docuknow-ai' ) . '</button> <button type="button" class="dk-btn" data-dkai-test>' . esc_html__( 'Test connection', 'docuknow-ai' ) . '</button> <span data-dkai-test-out role="status"></span></p></form></div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Suggest categories for imported docs', 'docuknow-ai' ) . '</h2><p class="description">' . esc_html__( 'Looks at up to 10 docs that have no category and proposes one from your existing categories. Nothing changes until you press Accept. The text of each doc is sent to your AI provider.', 'docuknow-ai' ) . '</p>';
		echo '<p><button type="button" class="dk-btn" data-dkai-find>' . esc_html__( 'Find suggestions', 'docuknow-ai' ) . '</button></p><div data-dkai-results></div></div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Recent AI jobs', 'docuknow-ai' ) . '</h2>';
		if ( ! $usage['log'] ) {
			echo '<p class="description">' . esc_html__( 'Nothing yet. The log keeps the task and size only, never the text.', 'docuknow-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'docuknow-ai' ) . '</th><th>' . esc_html__( 'Task', 'docuknow-ai' ) . '</th><th>' . esc_html__( 'Provider', 'docuknow-ai' ) . '</th><th>' . esc_html__( 'Characters sent', 'docuknow-ai' ) . '</th></tr></thead><tbody>';
			foreach ( array_reverse( $usage['log'] ) as $row ) {
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['t'] ) ) . '</td><td>' . esc_html( (string) $row['task'] ) . '</td><td>' . esc_html( (string) $row['provider'] ) . '</td><td>' . esc_html( (string) $row['chars'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		echo '</div></div>';
		Ui::close();
	}
}
