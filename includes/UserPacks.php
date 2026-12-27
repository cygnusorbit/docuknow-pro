<?php
/**
 * Your own template packs (Pro): save the current design as a pack, export a pack as a zip, import one, delete one.
 * A pack is the same folder format as the built-in packs (manifest.json, tokens.json, layouts/<module>.json),
 * stored in uploads/docuknow-packs. No code can be inside: the zip is checked entry by entry, then the pack is
 * validated by the core pack loader before it is kept.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class UserPacks {

	public const SLUG = 'docuknow-packs';

	public const MAX_ENTRIES = 24;
	public const MAX_BYTES   = 2097152;
	public const PREFIX      = 'my-';

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 43 );
		add_filter( 'docuknow_settings_tabs', array( self::class, 'tab' ) );
		add_filter( 'docuknow_settings_tab_slugs', array( self::class, 'tab_slug' ) );
		add_action( 'admin_post_docuknow_pro_pack_save', array( self::class, 'save' ) );
		add_action( 'admin_post_docuknow_pro_pack_export', array( self::class, 'export' ) );
		add_action( 'admin_post_docuknow_pro_pack_import', array( self::class, 'import' ) );
		add_action( 'admin_post_docuknow_pro_pack_delete', array( self::class, 'delete' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_submenu_page( 'docuknow', __( 'My template packs', 'docuknow-pro' ), __( 'My template packs', 'docuknow-pro' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Settings tab, listed under Theme.
	 *
	 * @param array $tabs Tabs.
	 */
	public static function tab( $tabs ): array {
		$tabs            = (array) $tabs;
		$tabs['mypacks'] = array( __( 'My packs', 'docuknow-pro' ), admin_url( 'admin.php?page=' . self::SLUG ), false );
		return $tabs;
	}

	/**
	 * Keep the screen out of the sidebar.
	 *
	 * @param array $slugs Page slugs.
	 */
	public static function tab_slug( $slugs ): array {
		$slugs   = (array) $slugs;
		$slugs[] = self::SLUG;
		return $slugs;
	}

	/**
	 * Whether the owner may use this feature now.
	 */
	public static function allowed(): bool {
		return License::is_active() && class_exists( '\DocuKnow\Core\License' ) && \DocuKnow\Core\License::can( 'pack_export' );
	}

	/**
	 * Folder that holds the packs.
	 */
	public static function base(): string {
		$up = wp_upload_dir( null, false );
		return rtrim( (string) $up['basedir'], '/\\' ) . '/docuknow-packs';
	}

	/**
	 * Register the saved packs with core. Called from the 'docuknow_register_packs' action.
	 */
	public static function register(): void {
		if ( is_dir( self::base() ) ) {
			\DocuKnow\Core\Packs::register_tree( self::base(), 'user' );
		}
	}

	/**
	 * Whether a zip entry name is one a pack may contain.
	 *
	 * @param string $name Entry name.
	 */
	public static function allowed_entry( string $name ): bool {
		return 1 === preg_match( '#^(manifest\.json|tokens\.json|layouts/(docs|kb|changelog|pricing)\.json|assets/[a-z0-9][a-z0-9._-]{0,60}\.(png|jpe?g|webp|gif))$#', $name );
	}

	/**
	 * A free pack id for a name: "my-" plus the name as a slug, with a number when taken.
	 *
	 * @param string   $name  Pack name.
	 * @param string[] $taken Ids already in use.
	 */
	public static function pack_id( string $name, array $taken ): string {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
		$slug = '' === $slug ? 'pack' : $slug;
		$slug = 0 === strpos( $slug, self::PREFIX ) ? substr( $slug, strlen( self::PREFIX ) ) : $slug;
		$base = self::PREFIX . substr( $slug, 0, 30 );
		$id   = $base;
		$n    = 2;
		while ( in_array( $id, $taken, true ) ) {
			$id = $base . '-' . $n++;
		}
		return $id;
	}

	/**
	 * Ids of every pack in use (built-in, Pro, saved).
	 *
	 * @return string[]
	 */
	private static function taken(): array {
		return array_keys( \DocuKnow\Core\Packs::all() );
	}

	/**
	 * Saved packs: id => pack.
	 *
	 * @return array<string,array>
	 */
	public static function mine(): array {
		return array_filter(
			\DocuKnow\Core\Packs::all(),
			static function ( array $pack ): bool {
				return 'user' === ( $pack['source'] ?? '' );
			}
		);
	}

	/**
	 * Back to the packs card with a message.
	 *
	 * @param string $msg Message code.
	 */
	private static function back( string $msg ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'dkp_pack' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Check permission and nonce for every handler.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::allowed() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'docuknow-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Write a file, creating its folder.
	 *
	 * @param string $path    Full path.
	 * @param string $content Content.
	 */
	private static function put( string $path, string $content ): bool {
		return wp_mkdir_p( dirname( $path ) ) && false !== file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own folder in uploads.
	}

	/**
	 * Remove a folder inside the packs folder.
	 *
	 * @param string $dir Folder.
	 */
	private static function remove( string $dir ): void {
		$base = realpath( self::base() );
		$real = realpath( $dir );
		if ( false === $base || false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $real, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- own folder in uploads.
		}
		rmdir( $real );
	}

	/**
	 * Save the current design (colors, fonts, density and layouts as they are now) as a new pack.
	 */
	public static function save(): void {
		self::guard( 'docuknow_pro_pack_save' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$name = trim( mb_substr( $name, 0, 60 ) );
		if ( '' === $name ) {
			self::back( 'noname' );
		}
		$id     = self::pack_id( $name, self::taken() );
		$dir    = self::base() . '/' . $id;
		$active = \DocuKnow\Core\Packs::active();
		$tokens = array_replace_recursive(
			null !== $active ? (array) $active['tokens'] : \DocuKnow\Core\Tokens::empty_set(),
			\DocuKnow\Core\Tokens::density_set( (string) \DocuKnow\Core\Settings::get( 'density' ) ),
			(array) \DocuKnow\Core\Settings::get( 'tokens' )
		);
		$set    = \DocuKnow\Core\Tokens::sanitize_set( $tokens, false );
		$ok     = self::put(
			$dir . '/manifest.json',
			wp_json_encode(
				array(
					'id'          => $id,
					'name'        => $name,
					'version'     => '1.0.0',
					'api'         => defined( 'DOCUKNOW_API_VERSION' ) ? (int) DOCUKNOW_API_VERSION : 1,
					'tier'        => 'pro',
					'modules'     => \DocuKnow\Core\Tokens::MODULES,
					/* translators: %s: date. */
					'description' => sprintf( __( 'Saved from this site on %s.', 'docuknow-pro' ), wp_date( 'Y-m-d' ) ),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			)
		);
		$ok = $ok && self::put( $dir . '/tokens.json', wp_json_encode( $set['set'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		foreach ( \DocuKnow\Core\Tokens::MODULES as $module ) {
			$ok = $ok && self::put( $dir . '/layouts/' . $module . '.json', wp_json_encode( \DocuKnow\Core\Packs::layout_for( $module ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		}
		$check = $ok ? \DocuKnow\Core\Packs::load_dir( $dir ) : array( 'ok' => false );
		if ( empty( $check['ok'] ) ) {
			self::remove( $dir );
			self::back( 'failed' );
		}
		self::back( 'saved' );
	}

	/**
	 * Download a saved pack as a zip.
	 */
	public static function export(): void {
		self::guard( 'docuknow_pro_pack_export' );
		$id   = isset( $_GET['pack'] ) ? sanitize_key( wp_unslash( $_GET['pack'] ) ) : '';
		$mine = self::mine();
		if ( ! isset( $mine[ $id ] ) || ! class_exists( 'ZipArchive' ) ) {
			self::back( 'nozip' );
		}
		$dir = (string) $mine[ $id ]['dir'];
		$tmp = wp_tempnam( $id . '.zip' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			self::back( 'nozip' );
		}
		foreach ( array_merge( array( 'manifest.json', 'tokens.json' ), array_map( static function ( string $m ): string { return 'layouts/' . $m . '.json'; }, \DocuKnow\Core\Tokens::MODULES ) ) as $entry ) {
			if ( is_file( $dir . '/' . $entry ) ) {
				$zip->addFile( $dir . '/' . $entry, $entry );
			}
		}
		foreach ( (array) glob( $dir . '/assets/*' ) as $file ) {
			if ( is_file( $file ) && self::allowed_entry( 'assets/' . basename( $file ) ) ) {
				$zip->addFile( $file, 'assets/' . basename( $file ) );
			}
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="docuknow-pack-' . $id . '.zip"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- temporary zip made above.
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary zip made above.
		exit;
	}

	/**
	 * Import a pack zip. Every entry name is checked, sizes are capped, and the core loader validates the result.
	 */
	public static function import(): void {
		self::guard( 'docuknow_pro_pack_import' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- nonce checked in guard(); the upload is validated below.
		$file = isset( $_FILES['pack'] ) && is_array( $_FILES['pack'] ) ? $_FILES['pack'] : array();
		$tmp  = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) || ! class_exists( 'ZipArchive' ) ) {
			self::back( 'nofile' );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp ) || $zip->numFiles < 2 || $zip->numFiles > self::MAX_ENTRIES ) {
			self::back( 'badzip' );
		}
		$total = 0;
		$parts = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			$name = is_array( $stat ) ? (string) $stat['name'] : '';
			if ( '/' === substr( $name, -1 ) ) {
				continue;
			}
			$total += is_array( $stat ) ? (int) $stat['size'] : 0;
			if ( ! self::allowed_entry( $name ) || $total > self::MAX_BYTES ) {
				$zip->close();
				self::back( 'badzip' );
			}
			$parts[ $name ] = (string) $zip->getFromIndex( $i );
		}
		$zip->close();
		$manifest = isset( $parts['manifest.json'] ) ? json_decode( $parts['manifest.json'], true ) : null;
		if ( ! is_array( $manifest ) || empty( $manifest['name'] ) || ! is_string( $manifest['name'] ) ) {
			self::back( 'badzip' );
		}
		$id                = self::pack_id( (string) ( $manifest['id'] ?? $manifest['name'] ), self::taken() );
		$manifest['id']    = $id;
		$manifest['tier']  = 'pro';
		$parts['manifest.json'] = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$dir = self::base() . '/' . $id;
		foreach ( $parts as $name => $content ) {
			if ( ! self::put( $dir . '/' . $name, $content ) ) {
				self::remove( $dir );
				self::back( 'failed' );
			}
		}
		$check = \DocuKnow\Core\Packs::load_dir( $dir );
		if ( empty( $check['ok'] ) ) {
			self::remove( $dir );
			self::back( 'invalid' );
		}
		self::back( 'imported' );
	}

	/**
	 * Delete a saved pack.
	 */
	public static function delete(): void {
		self::guard( 'docuknow_pro_pack_delete' );
		$id   = isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '';
		$mine = self::mine();
		if ( isset( $mine[ $id ] ) ) {
			self::remove( (string) $mine[ $id ]['dir'] );
		}
		self::back( 'deleted' );
	}

	/**
	 * Card for the Pro tools page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( '\\DocuKnow\\Core\\Assets' ) ) {
			\DocuKnow\Core\Assets::enqueue();
		}
		$ui = class_exists( '\\DocuKnow\\Core\\Admin\\Ui' );
		if ( $ui ) {
			\DocuKnow\Core\Admin\Ui::open( __( 'Settings', 'docuknow' ) );
			echo '<div class="dkx-settings">' . \DocuKnow\Core\Admin\Ui::nav( 'mypacks' ) . '<div class="dkx-main dk-admin">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Ui::nav().
			self::card();
			echo '</div></div>';
			\DocuKnow\Core\Admin\Ui::close();
		} else {
			echo '<div class="wrap dk-admin">';
			self::card();
			echo '</div>';
		}
	}

	/**
	 * Print the card.
	 */
	private static function card(): void {
		$msgs = array(
			'saved'    => array( 'success', __( 'Pack saved. Pick it under Settings, Frontend Design.', 'docuknow-pro' ) ),
			'imported' => array( 'success', __( 'Pack imported. Pick it under Settings, Frontend Design.', 'docuknow-pro' ) ),
			'deleted'  => array( 'success', __( 'Pack deleted.', 'docuknow-pro' ) ),
			'noname'   => array( 'error', __( 'Please type a name for the pack.', 'docuknow-pro' ) ),
			'nofile'   => array( 'error', __( 'Choose a pack zip file first.', 'docuknow-pro' ) ),
			'badzip'   => array( 'error', __( 'This file is not a DocuKnow pack. A pack zip holds manifest.json, tokens.json and layouts/*.json only.', 'docuknow-pro' ) ),
			'invalid'  => array( 'error', __( 'The pack was refused because its content is not valid.', 'docuknow-pro' ) ),
			'failed'   => array( 'error', __( 'The pack could not be written to the uploads folder.', 'docuknow-pro' ) ),
			'nozip'    => array( 'error', __( 'This server has no zip support.', 'docuknow-pro' ) ),
		);
		$code = isset( $_GET['dkp_pack'] ) ? sanitize_key( wp_unslash( $_GET['dkp_pack'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$off  = ! self::allowed();
		echo '<div class="dkx-card"><h2>' . esc_html__( 'My template packs', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Save the design you built (colors, fonts, density and layouts) as a pack, move it to another site as a zip, or import a pack. Packs hold settings only, never code.', 'docuknow-pro' ) . '</p>';
		if ( isset( $msgs[ $code ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $msgs[ $code ][0] ) . ' inline"><p>' . esc_html( $msgs[ $code ][1] ) . '</p></div>';
		}
		$mine = $off ? array() : self::mine();
		if ( $mine ) {
			echo '<div class="dkt"><div class="dkt-wrap"><table class="dkt-table dkc-table"><thead><tr><th>' . esc_html__( 'Pack', 'docuknow-pro' ) . '</th><th class="dkt-act">' . esc_html__( 'Actions', 'docuknow-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $mine as $id => $pack ) {
				$export = wp_nonce_url( admin_url( 'admin-post.php?action=docuknow_pro_pack_export&pack=' . rawurlencode( (string) $id ) ), 'docuknow_pro_pack_export' );
				echo '<tr><td><strong>' . esc_html( (string) $pack['name'] ) . '</strong> <code>' . esc_html( (string) $id ) . '</code></td><td class="dkt-act"><span class="dkc-actions"><a class="dk-btn dk-btn--outline" href="' . esc_url( $export ) . '">' . esc_html__( 'Export zip', 'docuknow-pro' ) . '</a>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="docuknow_pro_pack_delete" /><input type="hidden" name="pack" value="' . esc_attr( (string) $id ) . '" />';
				wp_nonce_field( 'docuknow_pro_pack_delete' );
				echo '<button type="submit" class="dk-btn dk-btn--outline">' . esc_html__( 'Delete', 'docuknow-pro' ) . '</button></form></span></td></tr>';
			}
			echo '</tbody></table></div></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_pack_save" />';
		wp_nonce_field( 'docuknow_pro_pack_save' );
		echo '<p><label>' . esc_html__( 'Save the current design as a pack', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text" name="name" maxlength="60" placeholder="' . esc_attr__( 'Pack name', 'docuknow-pro' ) . '"' . disabled( $off, true, false ) . ' /></label> <button type="submit" class="dk-btn dk-btn--primary"' . disabled( $off, true, false ) . '>' . esc_html__( 'Save pack', 'docuknow-pro' ) . '</button></p></form>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_pack_import" />';
		wp_nonce_field( 'docuknow_pro_pack_import' );
		echo '<p><label>' . esc_html__( 'Import a pack (.zip)', 'docuknow-pro' ) . '<br /><input type="file" name="pack" accept=".zip,application/zip"' . disabled( $off, true, false ) . ' /></label> <button type="submit" class="dk-btn dk-btn--outline"' . disabled( $off, true, false ) . '>' . esc_html__( 'Import', 'docuknow-pro' ) . '</button></p></form></div>';
	}
}
