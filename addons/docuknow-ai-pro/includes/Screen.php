<?php
/**
 * DocuKnow > AI Pro screen: chatbot extras, conversations, missing topics, related docs.
 *
 * @package DocuKnowAIPro
 */

namespace DocuKnowAIPro;

use DocuKnow\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class Screen {

	public const SLUG = 'docuknow-ai-pro';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 42 );
		add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) ); // @dk-aipro-tab
		add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ), 11 );
		add_action( 'admin_post_docuknow_aipro_save', array( self::class, 'save' ) );
		add_action( 'admin_post_docuknow_aipro_chat_save', array( self::class, 'chat_save' ) );
		add_action( 'docuknow_chatbot_settings', array( self::class, 'chat_card' ), 20 );
		add_action( 'admin_post_docuknow_aipro_reset', array( self::class, 'reset' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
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
	 * The AI Pro Settings tab, placed after AI Settings (or after MCP when that tab is missing).
	 *
	 * @param array $tabs Settings tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs  = (array) $tabs;
		$after = isset( $tabs['ai'] ) ? 'ai' : 'mcp';
		$entry = array( __( 'AI Pro Settings', 'docuknow-ai-pro' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		$out   = array();
		$added = false;
		foreach ( $tabs as $key => $tab ) {
			$out[ $key ] = $tab;
			if ( $after === $key ) {
				$out['aipro'] = $entry;
				$added        = true;
			}
		}
		if ( ! $added ) {
			$out['aipro'] = $entry;
		}
		return $out;
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'AI Pro', 'docuknow-ai-pro' ), __( 'AI Pro', 'docuknow-ai-pro' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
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
		wp_enqueue_script( 'docuknow-aipro-screen', DOCUKNOW_AIPRO_URL . 'assets/js/screen.js', array(), DOCUKNOW_AIPRO_VERSION, true );
		wp_localize_script(
			'docuknow-aipro-screen',
			'dkAiPro',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'intel'     => wp_create_nonce( Intel::NONCE ),
				'related'   => wp_create_nonce( Related::NONCE ),
				'working'   => __( 'Working...', 'docuknow-ai-pro' ),
				'draft'     => __( 'Create draft', 'docuknow-ai-pro' ),
				'open'      => __( 'Open the draft', 'docuknow-ai-pro' ),
				'allDone'   => __( 'Every published doc already has related docs.', 'docuknow-ai-pro' ),
				'progress'  => __( 'Done: %d of %d', 'docuknow-ai-pro' ),
			)
		);
	}

	/**
	 * Save the form.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-ai-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_aipro_save' );
		Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in Settings::save().
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'dkaip_m' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete every stored conversation and lead.
	 */
	public static function reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-ai-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_aipro_reset' );
		Store::reset();
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'dkaip_m' => 'reset' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * One labelled field row.
	 *
	 * @param string $id    Field name.
	 * @param string $label Label.
	 * @param string $input Input HTML, already escaped.
	 * @param string $help  Help text.
	 */
	private static function field( string $id, string $label, string $input, string $help = '' ): void {
		echo '<div class="dkf-field"><span class="dkf-field__text"><label class="dkx-row__label" for="dkaip-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( '' !== $help ) {
			echo '<span class="dkx-row__help">' . esc_html( $help ) . '</span>';
		}
		echo '</span>' . $input . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * A simple table.
	 *
	 * @param string[] $head Column titles.
	 * @param string[] $rows Row HTML (cells already escaped).
	 * @param string   $none Text when empty.
	 */
	private static function table( array $head, array $rows, string $none ): void {
		if ( ! $rows ) {
			echo '<p class="description">' . esc_html( $none ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $head as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>' . $row . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells are escaped where built.
		}
		echo '</tbody></table>';
	}

	/**
	 * Whether core shows chatbot settings on its own screen.
	 */
	private static function on_chatbot_screen(): bool {
		return defined( '\\DocuKnow\\Modules\\Chatbot\\Settings::HOOK' );
	}

	/**
	 * Chatbot switches and fields.
	 *
	 * @param array $s Settings.
	 */
	private static function chat_rows( array $s ): void {
		echo Ui::switch_row( 'save_chats', (bool) $s['save_chats'], __( 'Save chatbot questions', 'docuknow-ai-pro' ), __( 'Keeps the question text and an anonymous conversation id, never an IP address or a name. Needed for history, analytics and the missing topic finder. Mention it in your privacy policy.', 'docuknow-ai-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::switch_row( 'lead_on', (bool) $s['lead_on'], __( 'Lead capture', 'docuknow-ai-pro' ), __( 'When the docs cannot answer, the chatbot offers an email form. The email and the question are stored here.', 'docuknow-ai-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		self::field( 'retention', __( 'Keep stored questions for (days)', 'docuknow-ai-pro' ), '<input id="dkaip-retention" class="dkf-input dkf-input--sm" type="number" min="1" max="730" name="retention" value="' . esc_attr( (string) $s['retention'] ) . '" />' );
		self::field( 'support_url', __( 'Support link', 'docuknow-ai-pro' ), '<input id="dkaip-support_url" class="dkf-input" type="text" name="support_url" value="' . esc_attr( $s['support_url'] ) . '" placeholder="https://example.com/support" />', __( 'Shown when the docs cannot answer. A mailto: link works too.', 'docuknow-ai-pro' ) );
		self::field( 'notify', __( 'Email me new leads at', 'docuknow-ai-pro' ), '<input id="dkaip-notify" class="dkf-input" type="email" name="notify" value="' . esc_attr( $s['notify'] ) . '" />' );
	}

	/**
	 * Card on the Chatbot Settings screen.
	 */
	public static function chat_card(): void {
		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'AI chatbot questions and leads', 'docuknow-ai-pro' ) . ' <span class="dkx-pro">' . esc_html__( 'Pro', 'docuknow-ai-pro' ) . '</span></h2>';
		if ( ! Addon::licensed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use AI Pro.', 'docuknow-ai-pro' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_aipro_chat_save" />';
		wp_nonce_field( 'docuknow_aipro_chat_save' );
		self::chat_rows( Settings::get() );
		echo '<p class="dkx-card__actions"><button type="submit" class="dk-btn dk-btn--primary">' . esc_html__( 'Save', 'docuknow-ai-pro' ) . '</button></p></form></div>';
	}

	/**
	 * Save the chatbot settings only.
	 */
	public static function chat_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-ai-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_aipro_chat_save' );
		Settings::save_chat( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in Settings::save_chat().
		wp_safe_redirect( add_query_arg( array( 'page' => 'docuknow-chatbot', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'docuknow-ai-pro' ) );
		}
		$s   = Settings::get();
		$msg = isset( $_GET['dkaip_m'] ) ? sanitize_key( wp_unslash( $_GET['dkaip_m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( defined( 'DOCUKNOW_URL' ) ) {
			wp_enqueue_style( 'docuknow-features', DOCUKNOW_URL . 'assets/css/features.css', array( 'docuknow-admin-ui' ), \DocuKnow\Core\Assets::ver( 'assets/css/features.css' ) );
		}
		Ui::open( __( 'Settings', 'docuknow-ai-pro' ) );
		echo '<div class="dkx-settings">' . Ui::nav( 'aipro' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		if ( ! Addon::licensed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use AI Pro.', 'docuknow-ai-pro' ) . '</p></div>';
		}
		if ( 'saved' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'docuknow-ai-pro' ) . '</p></div>';
		} elseif ( 'reset' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Stored conversations and leads deleted.', 'docuknow-ai-pro' ) . '</p></div>';
		}
		$st = Store::stats( 30 );
		echo '<div class="dkx-grid">';
		echo Ui::stat( __( 'Questions, last 30 days', 'docuknow-ai-pro' ), $st['asked'], 'bolt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::stat().
		echo Ui::stat( __( 'Answered from the docs', 'docuknow-ai-pro' ), $st['answered'], 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Not answered', 'docuknow-ai-pro' ), $st['unanswered'], 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::stat( __( 'Emails left', 'docuknow-ai-pro' ), $st['leads'], 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Settings', 'docuknow-ai-pro' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_aipro_save" />';
		wp_nonce_field( 'docuknow_aipro_save' );
		if ( self::on_chatbot_screen() ) {
			echo '<input type="hidden" name="keep_chat" value="1" /><p class="description"><a href="' . esc_url( admin_url( 'admin.php?page=docuknow-chatbot' ) ) . '">' . esc_html__( 'Chatbot questions and lead capture are under Chatbot Settings.', 'docuknow-ai-pro' ) . '</a></p>';
		} else {
			self::chat_rows( $s );
		}
		echo Ui::switch_row( 'related_on', (bool) $s['related_on'], __( 'Show related docs under each doc', 'docuknow-ai-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Ui::switch_row( 'trans_on', (bool) $s['trans_on'], __( 'Translation tools and language links', 'docuknow-ai-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="dkx-card__actions"><button type="submit" class="dk-btn dk-btn--primary">' . esc_html__( 'Save', 'docuknow-ai-pro' ) . '</button></p></form></div>';

		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Questions the docs could not answer', 'docuknow-ai-pro' ) . '</h2>';
		$rows = array();
		foreach ( Store::unanswered( 15 ) as $r ) {
			$rows[] = '<td>' . esc_html( $r['question'] ) . '</td><td>' . esc_html( (string) $r['n'] ) . '</td>';
		}
		self::table( array( __( 'Question', 'docuknow-ai-pro' ), __( 'Times asked', 'docuknow-ai-pro' ) ), $rows, __( 'Nothing yet. Turn on "Save chatbot questions" to collect them.', 'docuknow-ai-pro' ) );
		echo '</div>';

		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Missing topics', 'docuknow-ai-pro' ) . '</h2><p class="description">' . esc_html__( 'Groups unanswered questions and searches with no result into topics that need a doc. "Create draft" makes a draft with an outline. Nothing is published.', 'docuknow-ai-pro' ) . '</p><p><button type="button" class="dk-btn dk-btn--outline" data-dkaip-topics>' . esc_html__( 'Find missing topics', 'docuknow-ai-pro' ) . '</button></p><div data-dkaip-topic-out></div></div>';

		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Related docs', 'docuknow-ai-pro' ) . '</h2><p class="description">' . esc_html__( 'The AI picks up to 3 related docs for each published doc that has none yet. Titles and short excerpts of your public docs are sent to your AI provider. Internal and private docs are left out.', 'docuknow-ai-pro' ) . '</p><p><button type="button" class="dk-btn dk-btn--outline" data-dkaip-rel>' . esc_html__( 'Build related docs', 'docuknow-ai-pro' ) . '</button> <span data-dkaip-rel-out role="status"></span></p></div>';

		echo '<div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Recent questions', 'docuknow-ai-pro' ) . '</h2>';
		$rows = array();
		foreach ( Store::recent( 'q', 20 ) as $r ) {
			$rows[] = '<td>' . esc_html( wp_date( 'Y-m-d H:i', strtotime( $r['created'] . ' UTC' ) ) ) . '</td><td>' . esc_html( (string) $r['question'] ) . '</td><td>' . esc_html( (int) $r['answered'] ? __( 'Answered', 'docuknow-ai-pro' ) : __( 'Not answered', 'docuknow-ai-pro' ) ) . '</td>';
		}
		self::table( array( __( 'When', 'docuknow-ai-pro' ), __( 'Question', 'docuknow-ai-pro' ), __( 'Result', 'docuknow-ai-pro' ) ), $rows, __( 'Nothing stored yet.', 'docuknow-ai-pro' ) );
		echo '</div><div class="dkx-card dkx-card--sec"><h2>' . esc_html__( 'Emails left by visitors', 'docuknow-ai-pro' ) . '</h2>';
		$rows = array();
		foreach ( Store::recent( 'lead', 20 ) as $r ) {
			$rows[] = '<td>' . esc_html( wp_date( 'Y-m-d H:i', strtotime( $r['created'] . ' UTC' ) ) ) . '</td><td>' . esc_html( (string) $r['email'] ) . '</td><td>' . esc_html( (string) $r['question'] ) . '</td>';
		}
		self::table( array( __( 'When', 'docuknow-ai-pro' ), __( 'Email', 'docuknow-ai-pro' ), __( 'Question', 'docuknow-ai-pro' ) ), $rows, __( 'No emails yet.', 'docuknow-ai-pro' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_aipro_reset" />';
		wp_nonce_field( 'docuknow_aipro_reset' );
		echo '<p class="dkx-card__actions"><button type="submit" class="dk-btn dk-btn--outline">' . esc_html__( 'Delete all stored questions and emails', 'docuknow-ai-pro' ) . '</button></p></form></div>';
		echo '</div></div>';
		Ui::close();
	}
}
