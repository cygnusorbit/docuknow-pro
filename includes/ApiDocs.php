<?php
/**
 * API Docs: import an OpenAPI 3.x, Swagger 2.0 or Postman collection (upload or URL) as one doc per
 * endpoint, grouped into categories by tag or folder. Specs loaded from an address can be synced again;
 * a second run updates changed endpoints and leaves the rest alone.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class ApiDocs {

	public const OPTION   = 'docuknow_pro_api_sets';
	private const NONCE   = 'docuknow_pro_api';
	private const MAX_OPS = 300;
	private const MAX_KB  = 5120;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_docuknow_pro_api', array( self::class, 'handle' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ), 30 );
	}

	/**
	 * Saved API sets.
	 *
	 * @return array<string,array>
	 */
	public static function sets(): array {
		$sets = get_option( self::OPTION, array() );
		return is_array( $sets ) ? $sets : array();
	}

	/**
	 * Endpoint styles on single docs made from a spec.
	 */
	public static function styles(): void {
		if ( ! is_singular( 'docuknow_doc' ) || 0 !== strpos( (string) get_post_meta( (int) get_queried_object_id(), ImportHelper::KEY, true ), 'api:' ) ) {
			return;
		}
		$css = '.dkp-api__line{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 16px}'
			. '.dkp-api__method{display:inline-block;padding:3px 10px;border-radius:6px;font:600 12px/1.4 ui-monospace,SFMono-Regular,Menlo,monospace;color:#fff;background:#475467}'
			. '.dkp-api__method--get{background:#027a48}.dkp-api__method--post{background:#175cd3}.dkp-api__method--put,.dkp-api__method--patch{background:#b54708}.dkp-api__method--delete{background:#b42318}'
			. '.dkp-api__path{font-size:14px;padding:3px 8px;border-radius:6px;background:var(--dk-color-muted,#f4f4f5);word-break:break-all}'
			. '.dkp-api__deprecated{padding:2px 8px;border-radius:999px;font-size:12px;background:#fef3f2;color:#b42318}'
			. '.dkp-api__table{width:100%;border-collapse:collapse;margin:0 0 16px;font-size:14px}.dkp-api__table th,.dkp-api__table td{padding:8px 10px;border:1px solid var(--dk-color-border,#e4e4e7);text-align:left;vertical-align:top}'
			. '.dkp-api__table th{background:var(--dk-color-muted,#fafafa);font-weight:600}'
			. '.dkp-api__code{overflow-x:auto;font-size:13px;line-height:1.5}';
		wp_register_style( 'docuknow-pro-api', false, array(), DOCUKNOW_PRO_VERSION );
		wp_enqueue_style( 'docuknow-pro-api' );
		wp_add_inline_style( 'docuknow-pro-api', $css );
	}

	/**
	 * Form actions: import, sync, forget.
	 */
	public static function handle(): void {
		ImportHelper::guard( self::NONCE );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'forget' === $do || 'sync' === $do ) {
			$id   = isset( $_POST['set'] ) ? sanitize_key( wp_unslash( $_POST['set'] ) ) : '';
			$sets = self::sets();
			if ( ! isset( $sets[ $id ] ) ) {
				ImportHelper::back( 'api' );
			}
			if ( 'forget' === $do ) {
				unset( $sets[ $id ] );
				update_option( self::OPTION, $sets, false );
				ImportHelper::notice( __( 'API removed from the list. Its docs were kept.', 'docuknow-pro' ) );
				ImportHelper::back( 'api' );
			}
			$set  = $sets[ $id ];
			$text = self::fetch( (string) $set['url'] );
			if ( is_wp_error( $text ) ) {
				ImportHelper::notice( $text->get_error_message(), 'error' );
				ImportHelper::back( 'api' );
			}
			self::run( $id, $set, $text );
			ImportHelper::back( 'api' );
		}

		$url  = isset( $_POST['url'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ) ), array( 'http', 'https' ) ) : '';
		$text = '';
		if ( ! empty( $_FILES['spec']['tmp_name'] ) && is_uploaded_file( (string) $_FILES['spec']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary file path from PHP.
			if ( (int) ( $_FILES['spec']['size'] ?? 0 ) > self::MAX_KB * 1024 ) {
				ImportHelper::notice( __( 'The file is larger than 5 MB.', 'docuknow-pro' ), 'error' );
				ImportHelper::back( 'api' );
			}
			$text = (string) file_get_contents( (string) $_FILES['spec']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reading the uploaded temporary file.
			$url  = '';
		} elseif ( '' !== $url ) {
			$text = self::fetch( $url );
			if ( is_wp_error( $text ) ) {
				ImportHelper::notice( $text->get_error_message(), 'error' );
				ImportHelper::back( 'api' );
			}
		}
		if ( '' === $text ) {
			ImportHelper::notice( __( 'Choose a spec file or enter its address.', 'docuknow-pro' ), 'error' );
			ImportHelper::back( 'api' );
		}
		$set = array(
			'name'    => '',
			'url'     => $url,
			'product' => ImportHelper::product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 ),
			'status'  => ! empty( $_POST['publish'] ) ? 'publish' : 'draft',
			'group'   => ! empty( $_POST['group'] ),
			'drop'    => ! empty( $_POST['drop'] ),
			'last'    => 0,
			'count'   => 0,
		);
		$id  = substr( md5( ( '' !== $url ? $url : wp_generate_uuid4() ) . '|' . $set['product'] ), 0, 10 );
		self::run( $id, $set, $text );
		ImportHelper::back( 'api' );
	}

	/**
	 * Download a spec.
	 *
	 * @param string $url Address.
	 * @return string|\WP_Error
	 */
	private static function fetch( string $url ) {
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new \WP_Error( 'dkp_api_url', __( 'That address is not valid.', 'docuknow-pro' ) );
		}
		$res = wp_safe_remote_get( $url, array( 'timeout' => 20, 'limit_response_size' => self::MAX_KB * 1024 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new \WP_Error( 'dkp_api_fetch', __( 'The spec could not be downloaded. Check the address and that it is public.', 'docuknow-pro' ) );
		}
		return (string) wp_remote_retrieve_body( $res );
	}

	/**
	 * Import or sync one spec.
	 *
	 * @param string $id   Set id.
	 * @param array  $set  Set settings.
	 * @param string $text Spec text.
	 */
	private static function run( string $id, array $set, string $text ): void {
		$doc = ApiSpec::decode( $text );
		if ( null === $doc ) {
			ImportHelper::notice( function_exists( 'yaml_parse' ) ? __( 'The spec could not be read. Use JSON or YAML.', 'docuknow-pro' ) : __( 'The spec could not be read. Use JSON (this server cannot read YAML; most tools can save the spec as JSON).', 'docuknow-pro' ), 'error' );
			return;
		}
		$spec = ApiSpec::parse( $doc );
		if ( '' === $spec['format'] || ! $spec['ops'] ) {
			ImportHelper::notice( __( 'No endpoints found. Supported: OpenAPI 3.x, Swagger 2.0 and Postman collections.', 'docuknow-pro' ), 'error' );
			return;
		}
		$title   = '' !== $spec['title'] ? $spec['title'] : __( 'API reference', 'docuknow-pro' );
		$product = (int) $set['product'];
		$root    = ImportHelper::category( $title, 0, $product );
		$labels  = array(
			'parameters'  => __( 'Parameters', 'docuknow-pro' ),
			'name'        => __( 'Name', 'docuknow-pro' ),
			'in'          => __( 'In', 'docuknow-pro' ),
			'type'        => __( 'Type', 'docuknow-pro' ),
			'required'    => __( 'Required', 'docuknow-pro' ),
			'yes'         => __( 'Yes', 'docuknow-pro' ),
			'no'          => __( 'No', 'docuknow-pro' ),
			'description' => __( 'Description', 'docuknow-pro' ),
			'body'        => __( 'Request body', 'docuknow-pro' ),
			'responses'   => __( 'Responses', 'docuknow-pro' ),
			'status'      => __( 'Status', 'docuknow-pro' ),
			'example'     => __( 'Example request', 'docuknow-pro' ),
			'deprecated'  => __( 'Deprecated', 'docuknow-pro' ),
		);
		$counts = array( 'created' => 0, 'updated' => 0, 'same' => 0, 'failed' => 0, 'drafted' => 0 );
		$keys   = array();
		$order  = 0;
		foreach ( array_slice( $spec['ops'], 0, self::MAX_OPS ) as $op ) {
			$cat = $root;
			if ( $set['group'] && '' !== $op['group'] && $root ) {
				$cat = ImportHelper::category( (string) $op['group'], $root, $product );
			}
			$key    = 'api:' . $id . ':' . $op['key'];
			$keys[] = $key;
			$res    = ImportHelper::upsert(
				$key,
				array(
					'title'   => '' !== (string) $op['summary'] ? (string) $op['summary'] : (string) $op['key'],
					'content' => ApiSpec::render( $op, (string) $spec['base'], $labels ),
					'status'  => (string) $set['status'],
					'product' => $product,
					'cats'    => $cat ? array( $cat ) : array(),
					'order'   => ++$order,
					'excerpt' => $op['method'] . ' ' . $op['path'],
				)
			);
			++$counts[ $res['state'] ];
		}
		if ( ! empty( $set['drop'] ) ) {
			foreach ( ImportHelper::orphans( 'api:' . $id . ':', $keys ) as $post_id ) {
				if ( 'draft' !== get_post_status( $post_id ) ) {
					wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
					++$counts['drafted'];
				}
			}
		}
		$set['name']  = $title;
		$set['last']  = time();
		$set['count'] = count( $keys );
		$sets         = self::sets();
		$sets[ $id ]  = $set;
		update_option( self::OPTION, $sets, false );
		$text = ImportHelper::summary( $counts );
		if ( count( $spec['ops'] ) > self::MAX_OPS ) {
			/* translators: %d: limit. */
			$text .= ' ' . sprintf( __( 'Only the first %d endpoints were imported.', 'docuknow-pro' ), self::MAX_OPS );
		}
		/* translators: 1: API name, 2: result line. */
		ImportHelper::notice( sprintf( __( '%1$s: %2$s', 'docuknow-pro' ), $title, $text ), $counts['failed'] ? 'warning' : 'success' );
	}

	/**
	 * Card on the Integrations screen.
	 *
	 * @param bool $active License active.
	 */
	public static function render( bool $active ): void {
		echo '<section class="dkx-card dkx-card--sec" id="api"><h2>' . esc_html__( 'API Docs', 'docuknow-pro' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Turn an OpenAPI 3.x, Swagger 2.0 or Postman collection into one doc per endpoint, with parameters, request body, responses and a curl example. Import it again or press Sync to update changed endpoints.', 'docuknow-pro' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="docuknow_pro_api" /><input type="hidden" name="do" value="import" />';
		wp_nonce_field( self::NONCE );
		echo '<p><label>' . esc_html__( 'Spec file (JSON or YAML)', 'docuknow-pro' ) . '<br /><input type="file" name="spec" accept=".json,.yaml,.yml,application/json" /></label></p>';
		echo '<p><label>' . esc_html__( 'Or the spec address', 'docuknow-pro' ) . '<br /><input type="url" class="regular-text code" name="url" placeholder="https://api.example.com/openapi.json" /></label></p>';
		echo '<p><label>' . esc_html__( 'Product', 'docuknow-pro' ) . '<br />' . ImportHelper::product_select( 'product', 0 ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in product_select().
		echo ImportHelper::switch_row( 'group', true, __( 'One category per tag or folder', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in switch_row().
		echo ImportHelper::switch_row( 'publish', false, __( 'Publish new endpoint docs right away (off: drafts)', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ImportHelper::switch_row( 'drop', true, __( 'On sync, move docs of removed endpoints to drafts', 'docuknow-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><button type="submit" class="button button-primary"' . disabled( ! $active, true, false ) . '>' . esc_html__( 'Import API', 'docuknow-pro' ) . '</button></p></form>';
		$sets = self::sets();
		if ( $sets ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'API', 'docuknow-pro' ) . '</th><th>' . esc_html__( 'Endpoints', 'docuknow-pro' ) . '</th><th>' . esc_html__( 'Last run', 'docuknow-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $sets as $id => $set ) {
				echo '<tr><td><strong>' . esc_html( (string) $set['name'] ) . '</strong><br /><span class="description">' . esc_html( '' !== (string) $set['url'] ? (string) $set['url'] : __( 'Uploaded file', 'docuknow-pro' ) ) . '</span></td><td>' . esc_html( (string) (int) $set['count'] ) . '</td><td>' . esc_html( $set['last'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $set['last'] ) : '—' ) . '</td><td>';
				foreach ( array( 'sync' => __( 'Sync', 'docuknow-pro' ), 'forget' => __( 'Remove from list', 'docuknow-pro' ) ) as $do => $label ) {
					if ( 'sync' === $do && '' === (string) $set['url'] ) {
						continue;
					}
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 0 0"><input type="hidden" name="action" value="docuknow_pro_api" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" /><input type="hidden" name="set" value="' . esc_attr( (string) $id ) . '" />';
					wp_nonce_field( self::NONCE );
					echo '<button type="submit" class="button button-small"' . disabled( ! $active, true, false ) . '>' . esc_html( $label ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section>';
	}
}
