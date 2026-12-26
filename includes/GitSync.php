<?php
/**
 * Git sync: pull Markdown files from a GitHub repository folder into docs. Folders become categories,
 * front matter (title, order, status, excerpt) is read, unchanged files are skipped, and docs whose file
 * was removed can be moved to drafts. Runs on demand or on a schedule. Pull only: nothing is written to
 * the repository. A token is only needed for private repositories.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class GitSync {

	public const OPTION    = 'docuknow_pro_git';
	public const HOOK      = 'docuknow_pro_git_sync';
	private const NONCE    = 'docuknow_pro_git';
	private const MAX_FILE = 200;
	private const API      = 'https://api.github.com';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_docuknow_pro_git', array( self::class, 'handle' ) );
		add_action( self::HOOK, array( self::class, 'cron' ) );
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array{repo:string,branch:string,folder:string,token:string,product:int,publish:bool,folders:bool,drop:bool,auto:string,last:int,result:string}
	 */
	public static function get(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'repo'    => (string) ( $s['repo'] ?? '' ),
			'branch'  => (string) ( $s['branch'] ?? 'main' ),
			'folder'  => (string) ( $s['folder'] ?? 'docs' ),
			'token'   => (string) ( $s['token'] ?? '' ),
			'product' => (int) ( $s['product'] ?? 0 ),
			'publish' => ! empty( $s['publish'] ),
			'folders' => ! isset( $s['folders'] ) || ! empty( $s['folders'] ),
			'drop'    => ! isset( $s['drop'] ) || ! empty( $s['drop'] ),
			'auto'    => in_array( (string) ( $s['auto'] ?? '' ), array( 'hourly', 'daily' ), true ) ? (string) $s['auto'] : '',
			'last'    => (int) ( $s['last'] ?? 0 ),
			'result'  => (string) ( $s['result'] ?? '' ),
		);
	}

	/**
	 * owner/repo from what the user typed (also accepts a github.com address).
	 *
	 * @param string $raw Input.
	 */
	public static function clean_repo( string $raw ): string {
		$raw = trim( $raw );
		$raw = (string) preg_replace( '#^(https?://)?(www\.)?github\.com/#i', '', $raw );
		$raw = (string) preg_replace( '#\.git$#', '', trim( $raw, '/' ) );
		return preg_match( '#^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$#', $raw ) ? $raw : '';
	}

	/**
	 * Save settings or run.
	 */
	public static function handle(): void {
		ImportHelper::guard( self::NONCE );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		$old = self::get();
		if ( 'save' === $do || 'save_run' === $do ) {
			$token = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
			$new   = array(
				'repo'    => self::clean_repo( isset( $_POST['repo'] ) ? sanitize_text_field( wp_unslash( $_POST['repo'] ) ) : '' ),
				'branch'  => isset( $_POST['branch'] ) ? (string) preg_replace( '#[^A-Za-z0-9_.\-/]#', '', sanitize_text_field( wp_unslash( $_POST['branch'] ) ) ) : 'main',
				'folder'  => isset( $_POST['folder'] ) ? trim( (string) preg_replace( '#[^A-Za-z0-9_.\-/ ]#', '', sanitize_text_field( wp_unslash( $_POST['folder'] ) ) ), '/' ) : '',
				'token'   => ! empty( $_POST['forget_token'] ) ? '' : ( '' !== $token ? ImportHelper::seal( $token ) : $old['token'] ),
				'product' => ImportHelper::product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 ),
				'publish' => ! empty( $_POST['publish'] ),
				'folders' => ! empty( $_POST['folders'] ),
				'drop'    => ! empty( $_POST['drop'] ),
				'auto'    => isset( $_POST['auto'] ) && in_array( sanitize_key( wp_unslash( $_POST['auto'] ) ), array( 'hourly', 'daily' ), true ) ? sanitize_key( wp_unslash( $_POST['auto'] ) ) : '',
				'last'    => $old['last'],
				'result'  => $old['result'],
			);
			$new['branch'] = '' !== $new['branch'] ? $new['branch'] : 'main';
			update_option( self::OPTION, $new, false );
			self::schedule( $new['auto'] );
			if ( '' === $new['repo'] ) {
				ImportHelper::notice( __( 'Enter the repository as owner/name, for example acme/docs.', 'docuknow-pro' ), 'error' );
				ImportHelper::back( 'git' );
			}
			if ( 'save' === $do ) {
				ImportHelper::notice( __( 'Git sync settings saved.', 'docuknow-pro' ) );
				ImportHelper::back( 'git' );
			}
		}
		$res = self::run();
		ImportHelper::notice( $res['text'], $res['ok'] ? 'success' : 'error' );
		ImportHelper::back( 'git' );
	}

	/**
	 * Keep the schedule in line with the setting.
	 *
	 * @param string $auto '', hourly or daily.
	 */
	public static function schedule( string $auto ): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( $next ) {
			wp_unschedule_event( $next, self::HOOK );
		}
		if ( '' !== $auto ) {
			wp_schedule_event( time() + 300, $auto, self::HOOK );
		}
	}

	/**
	 * Scheduled run.
	 */
	public static function cron(): void {
		if ( License::is_active() ) {
			self::run();
		}
	}

	/**
	 * GitHub request.
	 *
	 * @param string $url   Address.
	 * @param string $token Token ('' = public).
	 * @param bool   $raw   Ask for the raw file.
	 * @return array{ok:bool,code:int,body:string}
	 */
	private static function get_url( string $url, string $token, bool $raw = false ): array {
		$headers = array(
			'Accept'               => $raw ? 'application/vnd.github.raw' : 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'User-Agent'           => 'DocuKnow-Pro/' . DOCUKNOW_PRO_VERSION,
		);
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$res = wp_safe_remote_get( $url, array( 'timeout' => 20, 'headers' => $headers, 'limit_response_size' => 2 * 1024 * 1024 ) );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'code' => 0, 'body' => '' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return array( 'ok' => 200 === $code, 'code' => $code, 'body' => (string) wp_remote_retrieve_body( $res ) );
	}

	/**
	 * Pull the folder now.
	 *
	 * @return array{ok:bool,text:string}
	 */
	public static function run(): array {
		$s = self::get();
		if ( '' === $s['repo'] ) {
			return array( 'ok' => false, 'text' => __( 'Set a repository first.', 'docuknow-pro' ) );
		}
		$token = ImportHelper::unseal( $s['token'] );
		$tree  = self::get_url( self::API . '/repos/' . $s['repo'] . '/git/trees/' . rawurlencode( $s['branch'] ) . '?recursive=1', $token );
		if ( ! $tree['ok'] ) {
			$text = 404 === $tree['code'] ? __( 'Repository or branch not found. For a private repository add a token with read access to its contents.', 'docuknow-pro' )
				: ( in_array( $tree['code'], array( 401, 403 ), true ) ? __( 'GitHub refused the request. Check the token, or wait if the hourly limit for requests without a token was reached.', 'docuknow-pro' ) : __( 'GitHub could not be reached.', 'docuknow-pro' ) );
			return self::finish( false, $text );
		}
		$data   = json_decode( $tree['body'], true );
		$prefix = '' !== $s['folder'] ? $s['folder'] . '/' : '';
		$files  = array();
		foreach ( (array) ( $data['tree'] ?? array() ) as $node ) {
			$path = (string) ( $node['path'] ?? '' );
			if ( 'blob' !== ( $node['type'] ?? '' ) || ! preg_match( '/\.(md|markdown)$/i', $path ) || ( '' !== $prefix && 0 !== strpos( $path, $prefix ) ) ) {
				continue;
			}
			$base = strtolower( basename( $path ) );
			if ( in_array( $base, array( 'readme.md', 'changelog.md', 'license.md', 'contributing.md' ), true ) && '' === $prefix ) {
				continue;
			}
			$files[ $path ] = (string) ( $node['sha'] ?? '' );
		}
		if ( ! $files ) {
			return self::finish( false, __( 'No Markdown files found in that folder.', 'docuknow-pro' ) );
		}
		ksort( $files );
		$counts  = array( 'created' => 0, 'updated' => 0, 'same' => 0, 'failed' => 0, 'drafted' => 0 );
		$keys    = array();
		$product = ImportHelper::product( $s['product'] );
		$root    = 0;
		$id      = substr( md5( $s['repo'] . '|' . $s['folder'] ), 0, 8 );
		foreach ( array_slice( $files, 0, self::MAX_FILE, true ) as $path => $sha ) {
			$key    = 'git:' . $id . ':' . $path;
			$keys[] = $key;
			$doc_id = ImportHelper::find( $key );
			if ( $doc_id && get_post_meta( $doc_id, 'dkp_git_sha', true ) === $sha ) {
				++$counts['same'];
				continue;
			}
			$file = self::get_url( self::API . '/repos/' . $s['repo'] . '/contents/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) ) . '?ref=' . rawurlencode( $s['branch'] ), $token, true );
			if ( ! $file['ok'] ) {
				++$counts['failed'];
				continue;
			}
			$fm    = MdParse::front_matter( $file['body'] );
			$title = $fm['meta']['title'] ?? MdParse::first_h1( $fm['body'] );
			if ( '' === $title ) {
				$title = ucwords( str_replace( array( '-', '_' ), ' ', (string) preg_replace( '/\.(md|markdown)$/i', '', basename( $path ) ) ) );
				$title = (string) preg_replace( '/^\d+\s+/', '', $title );
			}
			$dir  = trim( dirname( substr( $path, strlen( $prefix ) ) ), './' );
			$cats = array();
			if ( $s['folders'] && '' !== $dir ) {
				$parent = $root;
				foreach ( explode( '/', $dir ) as $part ) {
					$name   = ucwords( str_replace( array( '-', '_' ), ' ', (string) preg_replace( '/^\d+[-_.\s]*/', '', $part ) ) );
					$parent = ImportHelper::category( '' !== $name ? $name : $part, $parent, $product );
				}
				if ( $parent ) {
					$cats[] = $parent;
				}
			}
			$raw_base = 'https://raw.githubusercontent.com/' . $s['repo'] . '/' . rawurlencode( $s['branch'] ) . '/' . ( '.' !== dirname( $path ) ? dirname( $path ) . '/' : '' );
			$status   = $fm['meta']['status'] ?? ( $s['publish'] ? 'publish' : 'draft' );
			$res      = ImportHelper::upsert(
				$key,
				array(
					'title'      => $title,
					'content'    => MdParse::to_html( $fm['body'], ! isset( $fm['meta']['title'] ) || 0 === strcasecmp( MdParse::first_h1( $fm['body'] ), $title ), '' === $token ? $raw_base : '' ),
					'status'     => 'published' === $status ? 'publish' : $status,
					'product'    => $product,
					'cats'       => $cats,
					'order'      => $fm['meta']['order'] ?? ( $fm['meta']['sidebar_position'] ?? '' ),
					'excerpt'    => $fm['meta']['description'] ?? ( $fm['meta']['excerpt'] ?? '' ),
					'source_url' => 'https://github.com/' . $s['repo'] . '/blob/' . $s['branch'] . '/' . $path,
				)
			);
			if ( $res['id'] ) {
				update_post_meta( $res['id'], 'dkp_git_sha', $sha );
			}
			++$counts[ $res['state'] ];
		}
		if ( $s['drop'] ) {
			foreach ( ImportHelper::orphans( 'git:' . $id . ':', $keys ) as $post_id ) {
				if ( 'draft' !== get_post_status( $post_id ) ) {
					wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
					++$counts['drafted'];
				}
			}
		}
		$text = ImportHelper::summary( $counts );
		if ( count( $files ) > self::MAX_FILE ) {
			/* translators: %d: limit. */
			$text .= ' ' . sprintf( __( 'Only the first %d files were read.', 'docuknow-pro' ), self::MAX_FILE );
		}
		return self::finish( true, $text );
	}

	/**
	 * Store the last result.
	 *
	 * @param bool   $ok   Success.
	 * @param string $text Result text.
	 * @return array{ok:bool,text:string}
	 */
	private static function finish( bool $ok, string $text ): array {
		$s           = get_option( self::OPTION, array() );
		$s           = is_array( $s ) ? $s : array();
		$s['last']   = time();
		$s['result'] = $text;
		update_option( self::OPTION, $s, false );
		return array( 'ok' => $ok, 'text' => $text );
	}

	/**
	 * Card on the Integrations screen.
	 *
	 * @param bool $active License active.
	 */
	public static function render( bool $active ): void {
		$s = self::get();
		echo '<section class="dkx-card dkx-card--sec" id="git"><h2>' . esc_html__( 'Git sync (GitHub)', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Keep docs in Markdown files on GitHub and pull them into DocuKnow. Folders become categories; front matter title, order, status and description are used. Pull only: nothing is written to your repository.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_git" />';
		wp_nonce_field( self::NONCE );
		echo '<p><label>' . esc_html__( 'Repository', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="repo" value="' . esc_attr( $s['repo'] ) . '" placeholder="owner/repository" autocomplete="off" /></label></p>';
		echo '<p><label>' . esc_html__( 'Branch', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="branch" value="' . esc_attr( $s['branch'] ) . '" /></label></p>';
		echo '<p><label>' . esc_html__( 'Folder (empty = whole repository)', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="folder" value="' . esc_attr( $s['folder'] ) . '" /></label></p>';
		echo '<p><label>' . esc_html__( 'Access token (private repositories only)', 'docuknow-pro' ) . '<br /><input type="password" class="regular-text code" name="token" value="" autocomplete="new-password" placeholder="' . esc_attr( '' !== $s['token'] ? __( 'Saved. Leave empty to keep it.', 'docuknow-pro' ) : 'github_pat_…' ) . '" /></label><br /><span class="description">' . esc_html__( 'Use a fine-grained token with read-only access to this repository\'s contents. It is stored obscured in your database.', 'docuknow-pro' ) . '</span></p>';
		if ( '' !== $s['token'] ) {
			echo ImportHelper::switch_row( 'forget_token', false, __( 'Remove the saved token', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in switch_row().
		}
		echo '<p><label>' . esc_html__( 'Product', 'docuknow-pro' ) . '<br />' . ImportHelper::product_select( 'product', $s['product'] ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in product_select().
		echo ImportHelper::switch_row( 'folders', $s['folders'], __( 'Folders become categories', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ImportHelper::switch_row( 'publish', $s['publish'], __( 'Publish new docs right away (off: drafts, unless the file says status: publish)', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ImportHelper::switch_row( 'drop', $s['drop'], __( 'Move docs whose file was deleted to drafts', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><label>' . esc_html__( 'Sync automatically', 'docuknow-pro' ) . '<br /><select name="auto">';
		foreach ( array( '' => __( 'Never (only when I press Sync now)', 'docuknow-pro' ), 'hourly' => __( 'Every hour', 'docuknow-pro' ), 'daily' => __( 'Once a day', 'docuknow-pro' ) ) as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['auto'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		if ( $s['last'] ) {
			/* translators: 1: date, 2: result. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last run %1$s: %2$s', 'docuknow-pro' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $s['last'] ), $s['result'] ) ) . '</p>';
		}
		echo '<p><button type="submit" name="do" value="save" class="button"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Save', 'docuknow-pro' ) . '</button> <button type="submit" name="do" value="save_run" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Save and sync now', 'docuknow-pro' ) . '</button></p></form></section>';
	}
}
