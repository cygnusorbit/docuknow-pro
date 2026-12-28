<?php
/**
 * Instant Answer: a small help button on the front end. Visitors search the docs and read an answer in
 * the panel without leaving the page, then open the full doc or contact support. Uses the public
 * DocuKnow search and the docs REST address, so internal and private docs stay hidden. Off by default.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class InstantAnswer {

	public const OPTION = 'docuknow_pro_instant';
	private const NONCE = 'docuknow_pro_instant';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_docuknow_pro_instant', array( self::class, 'save' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'markup' ), 5 ); // Before footer scripts, so the script finds it.
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array{on:bool,side:string,where:string,product:string,label:string,title:string,greeting:string,contact_url:string,contact_label:string}
	 */
	public static function get(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'on'            => ! empty( $s['on'] ),
			'side'          => 'left' === ( $s['side'] ?? '' ) ? 'left' : 'right',
			'where'         => in_array( (string) ( $s['where'] ?? '' ), array( 'all', 'docs', 'other' ), true ) ? (string) $s['where'] : 'all',
			'product'       => (string) ( $s['product'] ?? '' ),
			'label'         => '' !== (string) ( $s['label'] ?? '' ) ? (string) $s['label'] : __( 'Help', 'docuknow-pro' ),
			'title'         => '' !== (string) ( $s['title'] ?? '' ) ? (string) $s['title'] : __( 'How can we help?', 'docuknow-pro' ),
			'greeting'      => (string) ( $s['greeting'] ?? __( 'Search our docs for a quick answer.', 'docuknow-pro' ) ),
			'contact_url'   => (string) ( $s['contact_url'] ?? '' ),
			'contact_label' => '' !== (string) ( $s['contact_label'] ?? '' ) ? (string) $s['contact_label'] : __( 'Contact support', 'docuknow-pro' ),
		);
	}

	/**
	 * Save settings.
	 */
	public static function save(): void {
		ImportHelper::guard( self::NONCE );
		$text = static function ( string $key, int $max ): string {
			return isset( $_POST[ $key ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ), 0, $max ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		};
		$contact = isset( $_POST['contact_url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['contact_url'] ) ) ) : '';
		if ( is_email( $contact ) ) {
			$contact = 'mailto:' . $contact;
		} else {
			$contact = esc_url_raw( $contact, array( 'http', 'https', 'mailto' ) );
		}
		$where = $text( 'where', 10 );
		update_option(
			self::OPTION,
			array(
				'on'            => ! empty( $_POST['on'] ),
				'side'          => 'left' === $text( 'side', 10 ) ? 'left' : 'right',
				'where'         => in_array( $where, array( 'all', 'docs', 'other' ), true ) ? $where : 'all',
				'product'       => sanitize_title( $text( 'product', 200 ) ),
				'label'         => $text( 'label', 30 ),
				'title'         => $text( 'title', 80 ),
				'greeting'      => $text( 'greeting', 200 ),
				'contact_url'   => $contact,
				'contact_label' => $text( 'contact_label', 40 ),
			),
			false
		);
		ImportHelper::notice( __( 'Instant Answer saved.', 'docuknow-pro' ) );
		ImportHelper::back( 'instant' );
	}

	/**
	 * Whether the button shows on this page.
	 */
	private static function shows(): bool {
		$s = self::get();
		if ( ! $s['on'] || is_admin() || ! License::is_active() || is_customize_preview() ) {
			return false;
		}
		$on_docs = is_singular( 'docuknow_doc' ) || is_post_type_archive( 'docuknow_doc' ) || is_tax( array( 'docuknow_doc_cat', 'docuknow_kb' ) );
		$show    = 'all' === $s['where'] || ( 'docs' === $s['where'] && $on_docs ) || ( 'other' === $s['where'] && ! $on_docs );
		return (bool) apply_filters( 'docuknow_pro_instant_answer_show', $show );
	}

	/**
	 * Script and styles.
	 */
	public static function enqueue(): void {
		if ( ! self::shows() ) {
			return;
		}
		if ( class_exists( '\DocuKnow\Core\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue(); // Design tokens and the light/dark switch that follows the theme.
		}
		$url = plugin_dir_url( DOCUKNOW_PRO_FILE ) . 'assets/';
		wp_enqueue_style( 'docuknow-pro-instant', $url . 'instant-answer.css', array(), DOCUKNOW_PRO_VERSION );
		wp_enqueue_script( 'docuknow-pro-instant', $url . 'instant-answer.js', array(), DOCUKNOW_PRO_VERSION, true );
		$s = self::get();
		wp_localize_script(
			'docuknow-pro-instant',
			'dkpInstant',
			array(
				'search'  => esc_url_raw( rest_url( 'docuknow/v1/search' ) ),
				'doc'     => esc_url_raw( rest_url( 'wp/v2/docuknow_doc/' ) ),
				'product' => $s['product'],
				'i18n'    => array(
					'searching' => __( 'Searching…', 'docuknow-pro' ),
					'none'      => __( 'No docs found. Try other words.', 'docuknow-pro' ),
					'back'      => __( 'Back to results', 'docuknow-pro' ),
					'open'      => __( 'Open full doc', 'docuknow-pro' ),
					'error'     => __( 'This doc could not be loaded.', 'docuknow-pro' ),
					'loading'   => __( 'Loading…', 'docuknow-pro' ),
				),
			)
		);
	}

	/**
	 * Button and panel markup.
	 */
	public static function markup(): void {
		if ( ! self::shows() ) {
			return;
		}
		$s = self::get();
		echo '<div class="dk dkp-ia dkp-ia--' . esc_attr( $s['side'] ) . '" data-dk-scheme="auto" data-dkp-ia>';
		echo '<button type="button" class="dkp-ia__fab" aria-expanded="false" aria-controls="dkp-ia-panel" data-dkp-ia-toggle><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg><span>' . esc_html( $s['label'] ) . '</span></button>';
		echo '<div class="dkp-ia__panel" id="dkp-ia-panel" role="dialog" aria-modal="false" aria-labelledby="dkp-ia-title" hidden>';
		echo '<div class="dkp-ia__head"><strong id="dkp-ia-title">' . esc_html( $s['title'] ) . '</strong><button type="button" class="dkp-ia__close" aria-label="' . esc_attr__( 'Close', 'docuknow-pro' ) . '" data-dkp-ia-close>&times;</button></div>';
		echo '<div class="dkp-ia__body"><p class="dkp-ia__greet">' . esc_html( $s['greeting'] ) . '</p>';
		echo '<form class="dkp-ia__form" role="search" data-dkp-ia-form><label class="screen-reader-text" for="dkp-ia-q">' . esc_html__( 'Search the docs', 'docuknow-pro' ) . '</label><input id="dkp-ia-q" type="search" autocomplete="off" placeholder="' . esc_attr__( 'Search the docs', 'docuknow-pro' ) . '" data-dkp-ia-q /></form>';
		echo '<div class="dkp-ia__results" aria-live="polite" data-dkp-ia-results></div><div class="dkp-ia__doc" data-dkp-ia-doc hidden></div></div>';
		if ( '' !== $s['contact_url'] ) {
			echo '<div class="dkp-ia__foot"><a class="dkp-ia__contact" href="' . esc_url( $s['contact_url'], array( 'http', 'https', 'mailto' ) ) . '">' . esc_html( $s['contact_label'] ) . '</a></div>';
		}
		echo '</div></div>';
	}

	/**
	 * Card on the Integrations screen.
	 *
	 * @param bool $active License active.
	 */
	public static function render( bool $active ): void {
		$s = self::get();
		echo '<section class="dkx-card dkx-card--sec" id="instant"><h2>' . esc_html__( 'Instant Answer', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A help button in the corner of your site. Visitors search your docs and read the answer in a small panel, without leaving the page. Internal and private docs are never shown.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_instant" />';
		wp_nonce_field( self::NONCE );
		echo ImportHelper::switch_row( 'on', $s['on'], __( 'Show the Instant Answer button', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in switch_row().
		echo '<p><label>' . esc_html__( 'Show on', 'docuknow-pro' ) . '<br /><select name="where">';
		foreach ( array( 'all' => __( 'Every page', 'docuknow-pro' ), 'docs' => __( 'Doc pages only', 'docuknow-pro' ), 'other' => __( 'Every page except doc pages', 'docuknow-pro' ) ) as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['where'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p><p><label>' . esc_html__( 'Position', 'docuknow-pro' ) . '<br /><select name="side"><option value="right"' . selected( $s['side'], 'right', false ) . '>' . esc_html__( 'Bottom right', 'docuknow-pro' ) . '</option><option value="left"' . selected( $s['side'], 'left', false ) . '>' . esc_html__( 'Bottom left', 'docuknow-pro' ) . '</option></select></label></p>';
		echo '<p><label>' . esc_html__( 'Search one product only', 'docuknow-pro' ) . '<br /><select name="product"><option value="">' . esc_html__( 'All products', 'docuknow-pro' ) . '</option>';
		foreach ( ImportHelper::products() as $id => $name ) {
			$term = get_term( $id, 'docuknow_product' );
			if ( $term && ! is_wp_error( $term ) ) {
				echo '<option value="' . esc_attr( $term->slug ) . '"' . selected( $s['product'], $term->slug, false ) . '>' . esc_html( $name ) . '</option>';
			}
		}
		echo '</select></label></p>';
		foreach ( array( 'label' => __( 'Button text', 'docuknow-pro' ), 'title' => __( 'Panel title', 'docuknow-pro' ), 'greeting' => __( 'Greeting', 'docuknow-pro' ), 'contact_url' => __( 'Contact address or email (optional)', 'docuknow-pro' ), 'contact_label' => __( 'Contact link text', 'docuknow-pro' ) ) as $key => $label ) {
			$value = 'contact_url' === $key ? (string) preg_replace( '/^mailto:/', '', $s[ $key ] ) : $s[ $key ];
			echo '<p><label>' . esc_html( $label ) . '<br /><input type="text" class="regular-text" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" /></label></p>';
		}
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Save', 'docuknow-pro' ) . '</button></p></form></section>';
	}
}
