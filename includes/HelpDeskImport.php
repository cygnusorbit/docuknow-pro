<?php
/**
 * Ready-made importers for help desk knowledge bases: Help Scout Docs and Zendesk Guide. Articles become
 * docs, collections or sections become categories, images are copied to the Media Library. Large help
 * centres are imported in batches (about 20 seconds each) with a Continue button, so no request times out.
 * More platforms can be added with the 'docuknow_pro_helpdesk_sources' filter.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class HelpDeskImport {

	public const JOB    = 'docuknow_pro_helpdesk_job';
	private const NONCE = 'docuknow_pro_helpdesk';
	private const TIME  = 15;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_docuknow_pro_helpdesk', array( self::class, 'handle' ) );
	}

	/**
	 * Sources as id => label.
	 *
	 * @return array<string,string>
	 */
	public static function sources(): array {
		$list = array(
			'helpscout' => __( 'Help Scout Docs', 'docuknow-pro' ),
			'zendesk'   => __( 'Zendesk Guide (Help Center)', 'docuknow-pro' ),
		);
		$list = apply_filters( 'docuknow_pro_helpdesk_sources', $list );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Help Scout article to doc fields.
	 *
	 * @param array $a       Article from the Docs API.
	 * @param array $catmap  Help Scout category id => name.
	 * @return array{id:string,title:string,content:string,cats:string[],url:string,published:bool}
	 */
	public static function map_helpscout( array $a, array $catmap ): array {
		$cats = array();
		foreach ( (array) ( $a['categories'] ?? array() ) as $cid ) {
			if ( isset( $catmap[ (string) $cid ] ) && 'Uncategorized' !== $catmap[ (string) $cid ] ) {
				$cats[] = (string) $catmap[ (string) $cid ];
			}
		}
		return array(
			'id'        => (string) ( $a['id'] ?? '' ),
			'title'     => (string) ( $a['name'] ?? '' ),
			'content'   => (string) ( $a['text'] ?? '' ),
			'cats'      => array_slice( $cats, 0, 1 ),
			'url'       => (string) ( $a['publicUrl'] ?? '' ),
			'published' => 'published' === ( $a['status'] ?? 'published' ),
		);
	}

	/**
	 * Zendesk article to doc fields.
	 *
	 * @param array $a        Article.
	 * @param array $sections Section id => array( name, category name ).
	 * @return array{id:string,title:string,content:string,cats:string[],url:string,published:bool}
	 */
	public static function map_zendesk( array $a, array $sections ): array {
		$sec  = $sections[ (string) ( $a['section_id'] ?? '' ) ] ?? null;
		$cats = array();
		if ( is_array( $sec ) ) {
			if ( '' !== (string) ( $sec[1] ?? '' ) ) {
				$cats[] = (string) $sec[1];
			}
			$cats[] = (string) $sec[0];
		}
		return array(
			'id'        => (string) ( $a['id'] ?? '' ),
			'title'     => (string) ( $a['title'] ?? '' ),
			'content'   => (string) ( $a['body'] ?? '' ),
			'cats'      => $cats,
			'url'       => (string) ( $a['html_url'] ?? '' ),
			'published' => empty( $a['draft'] ),
		);
	}

	/**
	 * Zendesk sub-domain from what the user typed.
	 *
	 * @param string $raw Input (acme, acme.zendesk.com or a full address).
	 */
	public static function zendesk_sub( string $raw ): string {
		$raw = strtolower( trim( $raw ) );
		$raw = (string) preg_replace( '#^https?://#', '', $raw );
		$raw = (string) preg_replace( '#\.zendesk\.com.*$#', '', $raw );
		return preg_match( '/^[a-z0-9][a-z0-9\-]{0,62}$/', $raw ) ? $raw : '';
	}

	/**
	 * HTTP GET returning decoded JSON.
	 *
	 * @param string $url  Address.
	 * @param string $auth Authorization header ('' = none).
	 * @return array|null
	 */
	private static function json( string $url, string $auth ): ?array {
		$args = array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/json' ) );
		if ( '' !== $auth ) {
			$args['headers']['Authorization'] = $auth;
		}
		$res = wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Current job, or null.
	 *
	 * @return array|null
	 */
	public static function job(): ?array {
		$job = get_option( self::JOB );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Start, continue or cancel.
	 */
	public static function handle(): void {
		ImportHelper::guard( self::NONCE );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'start';
		if ( 'cancel' === $do ) {
			delete_option( self::JOB );
			ImportHelper::notice( __( 'Import stopped. Docs imported so far were kept.', 'docuknow-pro' ) );
			ImportHelper::back( 'helpdesk' );
		}
		if ( 'start' === $do ) {
			if ( empty( $_POST['confirm'] ) ) {
				ImportHelper::notice( __( 'Nothing was imported. Switch on "I own this content or have permission to copy it" first.', 'docuknow-pro' ), 'error' );
				ImportHelper::back( 'helpdesk' );
			}
			$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
			$job    = array(
				'source'  => $source,
				'product' => ImportHelper::product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 ),
				'publish' => ! empty( $_POST['publish'] ),
				'page'    => 1,
				'queue'   => array(),
				'counts'  => array( 'created' => 0, 'updated' => 0, 'same' => 0, 'failed' => 0 ),
				'images'  => array(),
				'maps'    => array(),
				'done'    => false,
			);
			if ( 'helpscout' === $source ) {
				$key  = isset( $_POST['hs_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['hs_key'] ) ) ) : '';
				$coll = isset( $_POST['hs_collection'] ) ? sanitize_text_field( wp_unslash( $_POST['hs_collection'] ) ) : '';
				if ( '' === $key ) {
					ImportHelper::notice( __( 'Enter your Help Scout Docs API key.', 'docuknow-pro' ), 'error' );
					ImportHelper::back( 'helpdesk' );
				}
				$job['auth'] = ImportHelper::seal( 'Basic ' . base64_encode( $key . ':X' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header.
				$job['coll'] = $coll;
				if ( ! self::hs_prepare( $job ) ) {
					ImportHelper::notice( __( 'Help Scout did not accept the key, or the collection was not found.', 'docuknow-pro' ), 'error' );
					ImportHelper::back( 'helpdesk' );
				}
			} elseif ( 'zendesk' === $source ) {
				$sub = self::zendesk_sub( isset( $_POST['zd_sub'] ) ? sanitize_text_field( wp_unslash( $_POST['zd_sub'] ) ) : '' );
				if ( '' === $sub ) {
					ImportHelper::notice( __( 'Enter your Zendesk address, for example acme.zendesk.com.', 'docuknow-pro' ), 'error' );
					ImportHelper::back( 'helpdesk' );
				}
				$email        = isset( $_POST['zd_email'] ) ? sanitize_email( wp_unslash( $_POST['zd_email'] ) ) : '';
				$token        = isset( $_POST['zd_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['zd_token'] ) ) ) : '';
				$job['sub']    = $sub;
				$job['locale'] = isset( $_POST['zd_locale'] ) ? (string) preg_replace( '/[^a-zA-Z\-]/', '', sanitize_text_field( wp_unslash( $_POST['zd_locale'] ) ) ) : 'en-us';
				$job['locale'] = '' !== $job['locale'] ? strtolower( $job['locale'] ) : 'en-us';
				$job['auth']   = ( '' !== $email && '' !== $token ) ? ImportHelper::seal( 'Basic ' . base64_encode( $email . '/token:' . $token ) ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header.
				if ( ! self::zd_prepare( $job ) ) {
					ImportHelper::notice( __( 'The Zendesk help center could not be read. Check the address and language, or add an API token if the help center is private.', 'docuknow-pro' ), 'error' );
					ImportHelper::back( 'helpdesk' );
				}
			} else {
				$job = (array) apply_filters( 'docuknow_pro_helpdesk_start', $job, $source );
				if ( empty( $job['custom'] ) ) {
					ImportHelper::notice( __( 'Choose a source.', 'docuknow-pro' ), 'error' );
					ImportHelper::back( 'helpdesk' );
				}
			}
			update_option( self::JOB, $job, false );
		}
		$job = self::job();
		if ( ! $job ) {
			ImportHelper::back( 'helpdesk' );
		}
		$job = self::step( $job );
		if ( $job['done'] ) {
			delete_option( self::JOB );
			ImportHelper::notice( __( 'Import finished.', 'docuknow-pro' ) . ' ' . ImportHelper::summary( $job['counts'] ) );
		} else {
			update_option( self::JOB, $job, false );
			ImportHelper::notice( __( 'Batch done. Press Continue import for the next batch.', 'docuknow-pro' ) . ' ' . ImportHelper::summary( $job['counts'] ), 'warning' );
		}
		ImportHelper::back( 'helpdesk' );
	}

	/**
	 * Help Scout: check the key, find collections and categories.
	 *
	 * @param array $job Job (by reference).
	 */
	private static function hs_prepare( array &$job ): bool {
		$auth = ImportHelper::unseal( $job['auth'] );
		$list = self::json( 'https://docsapi.helpscout.net/v1/collections?pageSize=100', $auth );
		if ( ! $list ) {
			return false;
		}
		$colls = array();
		foreach ( (array) ( $list['collections']['items'] ?? array() ) as $c ) {
			if ( '' === $job['coll'] || (string) $c['id'] === $job['coll'] || 0 === strcasecmp( (string) $c['name'], $job['coll'] ) ) {
				$colls[ (string) $c['id'] ] = (string) $c['name'];
			}
		}
		if ( ! $colls ) {
			return false;
		}
		$cats = array();
		foreach ( array_keys( $colls ) as $cid ) {
			$res = self::json( 'https://docsapi.helpscout.net/v1/collections/' . rawurlencode( $cid ) . '/categories?pageSize=100', $auth );
			foreach ( (array) ( $res['categories']['items'] ?? array() ) as $cat ) {
				$cats[ (string) $cat['id'] ] = (string) $cat['name'];
			}
		}
		$job['colls']   = $colls;
		$job['cindex']  = 0;
		$job['maps']    = array( 'cats' => $cats );
		return true;
	}

	/**
	 * Zendesk: read sections and categories.
	 *
	 * @param array $job Job (by reference).
	 */
	private static function zd_prepare( array &$job ): bool {
		$auth = ImportHelper::unseal( (string) $job['auth'] );
		$base = 'https://' . $job['sub'] . '.zendesk.com/api/v2/help_center/' . rawurlencode( $job['locale'] );
		$cats = self::json( $base . '/categories.json?per_page=100', $auth );
		$secs = self::json( $base . '/sections.json?per_page=100', $auth );
		if ( ! $cats || ! $secs ) {
			return false;
		}
		$cnames = array();
		foreach ( (array) ( $cats['categories'] ?? array() ) as $c ) {
			$cnames[ (string) $c['id'] ] = (string) $c['name'];
		}
		$smap = array();
		foreach ( (array) ( $secs['sections'] ?? array() ) as $s ) {
			$smap[ (string) $s['id'] ] = array( (string) $s['name'], $cnames[ (string) ( $s['category_id'] ?? '' ) ] ?? '' );
		}
		$job['maps'] = array( 'sections' => $smap );
		return true;
	}

	/**
	 * Run one batch.
	 *
	 * @param array $job Job.
	 */
	private static function step( array $job ): array {
		$start = time();
		$auth  = ImportHelper::unseal( (string) ( $job['auth'] ?? '' ) );
		while ( time() - $start < self::TIME ) {
			if ( ! $job['queue'] && ! empty( $job['listed'] ) ) {
				// All articles are in. Copy their images, one doc at a time, within the time budget.
				if ( empty( $job['images'] ) ) {
					$job['done'] = true;
					break;
				}
				Images::localize( (int) array_shift( $job['images'] ) );
				continue;
			}
			if ( ! $job['queue'] ) {
				if ( ! self::next_page( $job, $auth ) ) {
					$job['listed'] = true;
				}
				continue;
			}
			$item = array_shift( $job['queue'] );
			if ( 'helpscout' === $job['source'] ) {
				$full = self::json( 'https://docsapi.helpscout.net/v1/articles/' . rawurlencode( (string) $item ), $auth );
				$art  = $full ? self::map_helpscout( (array) ( $full['article'] ?? array() ), (array) ( $job['maps']['cats'] ?? array() ) ) : null;
				if ( $art && ! empty( $full['article']['collectionId'] ) && isset( $job['colls'][ (string) $full['article']['collectionId'] ] ) && count( $job['colls'] ) > 1 ) {
					array_unshift( $art['cats'], (string) $job['colls'][ (string) $full['article']['collectionId'] ] );
				}
			} elseif ( 'zendesk' === $job['source'] ) {
				$art = self::map_zendesk( (array) $item, (array) ( $job['maps']['sections'] ?? array() ) );
			} else {
				$art = apply_filters( 'docuknow_pro_helpdesk_article', null, $item, $job );
			}
			if ( ! is_array( $art ) || '' === $art['title'] || ! $art['published'] ) {
				if ( ! is_array( $art ) || '' === ( $art['title'] ?? '' ) ) {
					++$job['counts']['failed'];
				}
				continue;
			}
			$parent = 0;
			$cats   = array();
			foreach ( $art['cats'] as $name ) {
				$parent = ImportHelper::category( $name, $parent, (int) $job['product'] );
			}
			if ( $parent ) {
				$cats[] = $parent;
			}
			$res = ImportHelper::upsert(
				$job['source'] . ':' . ( $job['sub'] ?? '' ) . ':' . $art['id'],
				array(
					'title'      => $art['title'],
					'content'    => $art['content'],
					'status'     => $job['publish'] ? 'publish' : 'draft',
					'product'    => (int) $job['product'],
					'cats'       => $cats,
					'source_url' => $art['url'],
				)
			);
			++$job['counts'][ $res['state'] ];
			if ( ( 'created' === $res['state'] || 'updated' === $res['state'] ) && false !== stripos( $art['content'], '<img' ) ) {
				$job['images'][] = $res['id'];
			}
		}
		return $job;
	}

	/**
	 * Fill the queue with the next page of articles.
	 *
	 * @param array  $job  Job (by reference).
	 * @param string $auth Auth header.
	 * @return bool False when there is nothing more.
	 */
	private static function next_page( array &$job, string $auth ): bool {
		if ( 'helpscout' === $job['source'] ) {
			$ids = array_keys( (array) $job['colls'] );
			while ( isset( $ids[ $job['cindex'] ] ) ) {
				$res = self::json( 'https://docsapi.helpscout.net/v1/collections/' . rawurlencode( $ids[ $job['cindex'] ] ) . '/articles?status=published&pageSize=100&page=' . (int) $job['page'], $auth );
				$items = (array) ( $res['articles']['items'] ?? array() );
				$pages = (int) ( $res['articles']['pages'] ?? 0 );
				if ( $items ) {
					$job['queue'] = array_map( static function ( $a ) { return (string) $a['id']; }, $items );
				}
				if ( ! $res || $job['page'] >= $pages ) {
					++$job['cindex'];
					$job['page'] = 1;
				} else {
					++$job['page'];
				}
				if ( $items ) {
					return true;
				}
			}
			return false;
		}
		if ( 'zendesk' === $job['source'] ) {
			if ( ! empty( $job['last_page'] ) ) {
				return false;
			}
			$res = self::json( 'https://' . $job['sub'] . '.zendesk.com/api/v2/help_center/' . rawurlencode( $job['locale'] ) . '/articles.json?per_page=50&page=' . (int) $job['page'], $auth );
			if ( ! $res ) {
				return false;
			}
			$job['queue'] = array_map(
				static function ( $a ) {
					return array_intersect_key( (array) $a, array_flip( array( 'id', 'title', 'body', 'section_id', 'html_url', 'draft' ) ) );
				},
				(array) ( $res['articles'] ?? array() )
			);
			++$job['page'];
			if ( empty( $res['next_page'] ) ) {
				$job['last_page'] = true;
			}
			return (bool) $job['queue'];
		}
		$job = (array) apply_filters( 'docuknow_pro_helpdesk_next', $job, $auth );
		return ! empty( $job['queue'] );
	}

	/**
	 * Card on the Integrations screen.
	 *
	 * @param bool $active License active.
	 */
	public static function render( bool $active ): void {
		$job = self::job();
		echo '<section class="dkx-card dkx-card--sec" id="helpdesk"><h2>' . esc_html__( 'Import from a help desk', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Move your knowledge base from Help Scout or Zendesk. Articles become docs, collections and sections become categories, and images are copied to your Media Library. Running it again updates changed articles instead of adding copies.', 'docuknow-pro' ) . '</p>';
		if ( $job ) {
			$left = ! empty( $job['listed'] ) && ! empty( $job['images'] ) ? ' ' . sprintf( /* translators: %d: number of docs. */ _n( 'Copying images: %d doc left.', 'Copying images: %d docs left.', count( (array) $job['images'] ), 'docuknow-pro' ), count( (array) $job['images'] ) ) : '';
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'An import is in progress.', 'docuknow-pro' ) . ' ' . esc_html( ImportHelper::summary( (array) $job['counts'] ) . $left ) . '</p></div>';
			foreach ( array( 'continue' => __( 'Continue import', 'docuknow-pro' ), 'cancel' => __( 'Stop import', 'docuknow-pro' ) ) as $do => $label ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 12px 0"><input type="hidden" name="action" value="docuknow_pro_helpdesk" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" />';
				wp_nonce_field( self::NONCE );
				echo '<button type="submit" class="button' . ( 'continue' === $do ? ' button-primary' : '' ) . '"' . disabled( ! $active, true, false ) . '>' . esc_html( $label ) . '</button></form>';
			}
			echo '</section>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dkp-hd"><input type="hidden" name="action" value="docuknow_pro_helpdesk" /><input type="hidden" name="do" value="start" />';
		wp_nonce_field( self::NONCE );
		echo '<p><label>' . esc_html__( 'Source', 'docuknow-pro' ) . '<br /><select name="source" data-dkp-source>';
		foreach ( self::sources() as $id => $label ) {
			echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( (string) $label ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<fieldset data-dkp-for="helpscout"><p><label>' . esc_html__( 'Help Scout Docs API key', 'docuknow-pro' ) . '<br /><input type="password" class="regular-text code" name="hs_key" autocomplete="new-password" /></label><br /><span class="description">' . esc_html__( 'In Help Scout: your profile, Authentication, Docs API Key. It is used for this import only and is not saved after the import ends.', 'docuknow-pro' ) . '</span></p>';
		echo '<p><label>' . esc_html__( 'Collection name or id (empty = all collections)', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text" name="hs_collection" /></label></p></fieldset>';
		echo '<fieldset data-dkp-for="zendesk" hidden><p><label>' . esc_html__( 'Zendesk address', 'docuknow-pro' ) . '<br /><input type="text" class="regular-text code" name="zd_sub" placeholder="acme.zendesk.com" /></label></p>';
		echo '<p><label>' . esc_html__( 'Language', 'docuknow-pro' ) . '<br /><input type="text" class="small-text code" name="zd_locale" value="en-us" /></label></p>';
		echo '<p><label>' . esc_html__( 'Agent email (private help centers only)', 'docuknow-pro' ) . '<br /><input type="email" class="regular-text" name="zd_email" /></label></p>';
		echo '<p><label>' . esc_html__( 'API token (private help centers only)', 'docuknow-pro' ) . '<br /><input type="password" class="regular-text code" name="zd_token" autocomplete="new-password" /></label></p></fieldset>';
		echo '<p><label>' . esc_html__( 'Product', 'docuknow-pro' ) . '<br />' . ImportHelper::product_select( 'product', 0 ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in product_select().
		echo ImportHelper::switch_row( 'publish', false, __( 'Publish imported docs right away (off: drafts)', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in switch_row().
		echo ImportHelper::switch_row( 'confirm', false, __( 'I own this content or have permission to copy it', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Start import', 'docuknow-pro' ) . '</button></p></form>';
		echo '<script>(function(){var s=document.querySelector("[data-dkp-source]");if(!s){return;}function u(){document.querySelectorAll("[data-dkp-for]").forEach(function(f){f.hidden=f.getAttribute("data-dkp-for")!==s.value;});}s.addEventListener("change",u);u();}());</script>';
		echo '</section>';
	}
}
