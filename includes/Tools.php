<?php
/**
 * Pro tools page: settings, website import (importer framework + generic scraper) and Markdown export.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Tools {

	public const SLUG = 'docuknow-pro';
	private const MAX_URLS = 20;

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 40 );
		add_action( 'admin_post_docuknow_pro_import', array( self::class, 'import' ) );
		add_action( 'admin_post_docuknow_pro_markdown', array( self::class, 'markdown' ) );
		add_action( 'admin_post_docuknow_pro_localize', array( self::class, 'localize' ) );
	}

	/**
	 * Importers by id. Other plugins add theirs with the 'docuknow_pro_importers' filter:
	 * id => array( 'label' => string, 'run' => callable( string $url ): array{title:string,content:string} ).
	 *
	 * @return array<string,array{label:string,run:callable}>
	 */
	public static function importers(): array {
		$list = array(
			'generic' => array(
				'label' => __( 'Any web page (title and main content)', 'docuknow-pro' ),
				'run'   => array( self::class, 'fetch_generic' ),
			),
		);
		$list = apply_filters( 'docuknow_pro_importers', $list );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'Pro tools', 'docuknow-pro' ), __( 'Pro tools', 'docuknow-pro' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Fetch and extract one URL with the generic scraper.
	 *
	 * @param string $url Page URL.
	 * @return array{title:string,content:string}
	 */
	public static function fetch_generic( string $url, array $opts = array() ): array {
		$empty = array(
			'title'   => '',
			'content' => '',
		);
		$res   = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => 3145728,
				'user-agent'          => 'DocuKnow Pro importer; ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return $empty;
		}
		if ( false === stripos( (string) wp_remote_retrieve_header( $res, 'content-type' ), 'html' ) ) {
			return $empty;
		}
		return Scraper::extract( (string) wp_remote_retrieve_body( $res ), $url, isset( $opts['selector'] ) ? (string) $opts['selector'] : '' );
	}

	/**
	 * Whether the site's robots.txt allows fetching this address (cached for an hour per site).
	 *
	 * @param string $url Page address.
	 */
	private static function robots_ok( string $url ): bool {
		$p = wp_parse_url( $url );
		if ( empty( $p['host'] ) ) {
			return false;
		}
		$origin = ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		$key    = 'dkp_robots_' . md5( $origin );
		$txt    = get_transient( $key );
		if ( false === $txt ) {
			$res = wp_safe_remote_get(
				$origin . '/robots.txt',
				array(
					'timeout'             => 8,
					'redirection'         => 3,
					'limit_response_size' => 262144,
					'user-agent'          => 'DocuKnow Pro importer; ' . home_url( '/' ),
				)
			);
			$txt = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) ? (string) wp_remote_retrieve_body( $res ) : '';
			set_transient( $key, $txt, HOUR_IN_SECONDS );
		}
		return Scraper::robots_allows( (string) $txt, ( $p['path'] ?? '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' ), 'docuknow' );
	}

	/**
	 * Import the URLs from the form as draft docs.
	 */
	public static function import(): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_import' );
		if ( empty( $_POST['confirm'] ) ) {
			wp_safe_redirect( add_query_arg( 'dkp_msg', 'noconfirm', admin_url( 'admin.php?page=' . self::SLUG ) ) );
			exit;
		}
		$raw   = isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '';
		$id    = isset( $_POST['importer'] ) ? sanitize_key( wp_unslash( $_POST['importer'] ) ) : 'generic';
		$all   = self::importers();
		$run   = isset( $all[ $id ]['run'] ) && is_callable( $all[ $id ]['run'] ) ? $all[ $id ]['run'] : array( self::class, 'fetch_generic' );
		$made    = 0;
		$count   = 0;
		$failed  = 0;
		$blocked = 0;
		$opts    = array( 'selector' => isset( $_POST['selector'] ) ? sanitize_text_field( wp_unslash( $_POST['selector'] ) ) : '' );
		foreach ( preg_split( '/\R/', $raw ) ?: array() as $line ) {
			$url = esc_url_raw( trim( $line ), array( 'http', 'https' ) );
			if ( '' === $url || ! wp_http_validate_url( $url ) ) {
				continue;
			}
			if ( ++$count > self::MAX_URLS ) {
				break;
			}
			if ( 'generic' === $id && ! self::robots_ok( $url ) ) {
				++$blocked;
				continue;
			}
			$page = (array) call_user_func( $run, $url, $opts );
			if ( empty( $page['title'] ) || empty( $page['content'] ) ) {
				++$failed;
				continue;
			}
			$post = wp_insert_post(
				array(
					'post_type'    => 'dk_doc',
					'post_status'  => 'draft',
					'post_title'   => sanitize_text_field( (string) $page['title'] ),
					'post_content' => wp_kses_post( (string) $page['content'] ),
				),
				true
			);
			if ( ! is_wp_error( $post ) && $post ) {
				update_post_meta( (int) $post, 'dk_source_url', esc_url_raw( $url ) );
				update_post_meta( (int) $post, 'dk_imported_at', time() );
				Images::localize( (int) $post );
				if ( class_exists( '\\DocuKnow\\Modules\\Docs\\Product' ) && \DocuKnow\Modules\Docs\Product::current() ) {
					wp_set_object_terms( (int) $post, array( \DocuKnow\Modules\Docs\Product::current() ), \DocuKnow\Modules\Docs\Product::TAX );
				}
				++$made;
			} else {
				++$failed;
			}
		}
		wp_safe_redirect( add_query_arg( array( 'dkp_msg' => 'imported', 'dkp_n' => $made, 'dkp_blocked' => $blocked, 'dkp_failed' => $failed ), admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Copy remote images of imported docs into the Media Library.
	 */
	public static function localize(): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_localize' );
		$r = Images::localize_all();
		wp_safe_redirect( add_query_arg( array( 'dkp_msg' => 'localized', 'dkp_n' => $r['done'], 'dkp_failed' => $r['failed'] ), admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Download all docs as Markdown files in a zip.
	 */
	public static function markdown(): void {
		if ( ! current_user_can( 'manage_options' ) || ! License::is_active() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docuknow_pro_markdown' );
		if ( ! class_exists( '\ZipArchive' ) ) {
			wp_safe_redirect( add_query_arg( 'dkp_msg', 'nozip', admin_url( 'admin.php?page=' . self::SLUG ) ) );
			exit;
		}
		$tmp = wp_tempnam( 'docuknow-md' );
		$zip = new \ZipArchive();
		if ( ! $tmp || true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create the file.', 'docuknow-pro' ) );
		}
		$posts = get_posts(
			array(
				'post_type'      => 'dk_doc',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 500,
				'no_found_rows'  => true,
			)
		);
		$used  = array();
		foreach ( $posts as $post ) {
			$name = Markdown::file_name( $post->post_name ? $post->post_name : $post->post_title );
			for ( $i = 2; isset( $used[ $name ] ); $i++ ) {
				$name = Markdown::file_name( ( $post->post_name ? $post->post_name : $post->post_title ) . '-' . $i );
			}
			$used[ $name ] = true;
			$cats          = wp_get_object_terms( $post->ID, 'dk_doc_cat', array( 'fields' => 'names' ) );
			$zip->addFromString(
				$name,
				Markdown::front_matter(
					array(
						'title'      => $post->post_title,
						'status'     => $post->post_status,
						'categories' => is_wp_error( $cats ) ? '' : implode( ', ', $cats ),
					)
				) . Markdown::from_html( (string) apply_filters( 'the_content', $post->post_content ) )
			);
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="docuknow-docs-' . gmdate( 'Ymd' ) . '.zip"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming our own temp file.
		wp_delete_file( $tmp );
		exit;
	}

	/**
	 * Page output.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( '\DocuKnow\Core\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue();
		}
		$active = License::is_active();
		$msg    = isset( $_GET['dkp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dkp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only message.
		$n      = isset( $_GET['dkp_n'] ) ? absint( wp_unslash( $_GET['dkp_n'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$s      = Settings::get();
		$ui = class_exists( '\DocuKnow\Core\Admin\Ui' );
		if ( $ui ) {
			\DocuKnow\Core\Admin\Ui::open( __( 'Settings', 'docuknow' ) );
			echo '<div class="dkx-settings">' . \DocuKnow\Core\Admin\Ui::nav( 'pro' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
		} else {
			echo '<div class="wrap dk-admin"><h1>' . esc_html__( 'DocuKnow Pro tools', 'docuknow-pro' ) . '</h1>';
		}
		if ( ! $active ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Activate your DocuKnow Pro license to use these tools.', 'docuknow-pro' ) . '</p></div>';
		}
		LicenseScreen::render();
		AddonsScreen::render();
		UserPacks::render();
		Access::render();
		if ( 'imported' === $msg ) {
			$blocked = isset( $_GET['dkp_blocked'] ) ? absint( wp_unslash( $_GET['dkp_blocked'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only message.
			$failed  = isset( $_GET['dkp_failed'] ) ? absint( wp_unslash( $_GET['dkp_failed'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %d: number of docs. */
			$text = sprintf( _n( '%d draft doc created.', '%d draft documentations created.', $n, 'docuknow-pro' ), $n );
			if ( $blocked ) {
				/* translators: %d: number of addresses. */
				$text .= ' ' . sprintf( _n( '%d address was skipped because the site\'s robots.txt does not allow it.', '%d addresses were skipped because the site\'s robots.txt does not allow it.', $blocked, 'docuknow-pro' ), $blocked );
			}
			if ( $failed ) {
				/* translators: %d: number of addresses. */
				$text .= ' ' . sprintf( _n( '%d address could not be read (no page, no text, or the page needs JavaScript to show its text). Try the content selector.', '%d addresses could not be read (no page, no text, or the page needs JavaScript to show its text). Try the content selector.', $failed, 'docuknow-pro' ), $failed );
			}
			echo '<div class="notice ' . ( $n ? 'notice-success' : 'notice-warning' ) . '"><p>' . esc_html( $text ) . '</p></div>';
		} elseif ( 'localized' === $msg ) {
			/* translators: 1: images copied, 2: images that failed. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( '%1$d images copied to the Media Library, %2$d could not be copied.', 'docuknow-pro' ), $n, isset( $_GET['dkp_failed'] ) ? absint( wp_unslash( $_GET['dkp_failed'] ) ) : 0 ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( 'access' === $msg ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Access saved.', 'docuknow-pro' ) . '</p></div>';
		} elseif ( 'noconfirm' === $msg ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Nothing was imported. Switch on "I own this content or have permission to copy it" first.', 'docuknow-pro' ) . '</p></div>';
		} elseif ( 'nozip' === $msg ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'This server has no zip support.', 'docuknow-pro' ) . '</p></div>';
		}

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Email report and custom CSS', 'docuknow-pro' ) . '</h2><form method="post" action="options.php">';
		settings_fields( 'docuknow_pro' );
		echo '<label class="dk dk-switch-row" data-dk-scheme="light"><input type="checkbox" class="dk-switch" role="switch" name="' . esc_attr( Settings::OPTION ) . '[report_on]" value="1"' . checked( 1, $s['report_on'], false ) . ' /> <span class="dk-switch-row__label">' . esc_html__( 'Send a weekly email with helpful votes and documentations overdue for review', 'docuknow-pro' ) . '</span></label>';
		echo '<p><label>' . esc_html__( 'Send to', 'docuknow-pro' ) . '<br /><input type="email" class="regular-text" name="' . esc_attr( Settings::OPTION ) . '[report_to]" value="' . esc_attr( $s['report_to'] ) . '" /></label></p>';
		echo '<p><label>' . esc_html__( 'Font Awesome Kit address (used when Icons is set to Font Awesome Kit)', 'docuknow-pro' ) . '<br /><input type="url" class="regular-text code" name="' . esc_attr( Settings::OPTION ) . '[kit_url]" value="' . esc_attr( $s['kit_url'] ) . '" placeholder="https://kit.fontawesome.com/xxxxxxxxxx.js" /></label></p>';
		echo '<p><label>' . esc_html__( 'Custom CSS (applied to all DocuKnow output)', 'docuknow-pro' ) . '<br /><textarea class="large-text code" rows="8" name="' . esc_attr( Settings::OPTION ) . '[css]">' . esc_textarea( $s['css'] ) . '</textarea></label></p>';
		submit_button();
		echo '</form></div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Import from a website', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One address per line, up to 20. Each page becomes a draft doc. Only import content you have the right to copy.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_import" />';
		wp_nonce_field( 'docuknow_pro_import' );
		echo '<p><select name="importer">';
		foreach ( self::importers() as $id => $imp ) {
			echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( (string) ( $imp['label'] ?? $id ) ) . '</option>';
		}
		echo '</select></p><p><textarea class="large-text code" rows="5" name="urls" placeholder="https://example.com/docs/page"></textarea></p>';
		echo '<p><label>' . esc_html__( 'Content selector (optional)', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="selector" placeholder="#content or .article-body" autocomplete="off" /></label><br /><span class="description">' . esc_html__( 'Leave empty to find the article automatically. Use it only when the guess picks the wrong part of the page.', 'docuknow-pro' ) . '</span></p>';
		echo '<label class="dk dk-switch-row" data-dk-scheme="light"><input type="checkbox" class="dk-switch" role="switch" name="confirm" value="1" /> <span class="dk-switch-row__label">' . esc_html__( 'I own this content or have permission to copy it', 'docuknow-pro' ) . '</span></label>';
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Import', 'docuknow-pro' ) . '</button></p></form></div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Images of imported docs', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'New imports copy their images into your Media Library automatically. Use this for docs imported earlier that still load images from the original site.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_localize" />';
		wp_nonce_field( 'docuknow_pro_localize' );
		echo '<p><button type="submit" class="button" id="dkp-localize"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Copy images to Media Library', 'docuknow-pro' ) . '</button></p></form></div>';

		echo '<div class="dkx-card"><h2>' . esc_html__( 'Markdown export (Git sync, preview)', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Download all documentations as Markdown files with front matter, ready to commit to a Git repository. Pushing to a repository from here is planned and not available yet.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_markdown" />';
		wp_nonce_field( 'docuknow_pro_markdown' );
		echo '<p><button type="submit" class="button"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Download Markdown zip', 'docuknow-pro' ) . '</button></p></form></div></div>';
		if ( $ui ) {
			echo '</div>';
			\DocuKnow\Core\Admin\Ui::close();
		}
	}
}
