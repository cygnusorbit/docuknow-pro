<?php
/**
 * Add-ons that come with the Pro license. The list comes from the license store (signed answer of the
 * KeyLion "check" call); each add-on is installed or updated from a signed, checksum-verified download.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Addons {

	public const ACTION = 'docuknow_pro_addon';
	private const CACHE = 'docuknow_pro_addons';
	private const HOURS = 6;

	/**
	 * Hook registration (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		}
	}

	/**
	 * Clean the add-on list from the store. Entries without a product id or a plugin file are dropped.
	 *
	 * @param mixed $raw The "addons" part of the store answer.
	 * @return array<int,array{product_id:int,name:string,slug:string,version:string}>
	 */
	public static function normalize( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id   = isset( $row['product_id'] ) ? (int) $row['product_id'] : 0;
			$slug = isset( $row['slug'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.\/]/', '', (string) $row['slug'] ) : '';
			if ( $id < 1 || ! self::valid_slug( (string) $slug ) ) {
				continue;
			}
			$out[] = array(
				'product_id' => $id,
				'name'       => trim( strip_tags( isset( $row['name'] ) ? (string) $row['name'] : '' ) ),
				'slug'       => (string) $slug,
				'version'    => preg_replace( '/[^0-9A-Za-z.\-+]/', '', isset( $row['version'] ) ? (string) $row['version'] : '' ),
			);
		}
		return $out;
	}

	/**
	 * A plugin file path such as my-addon/my-addon.php.
	 *
	 * @param string $slug Candidate.
	 */
	public static function valid_slug( string $slug ): bool {
		return 1 === preg_match( '#^[A-Za-z0-9_\-]+/[A-Za-z0-9_\-\.]+\.php$#', $slug );
	}

	/**
	 * Where one add-on stands on this site.
	 *
	 * @param array{slug:string,version:string}                    $addon     From normalize().
	 * @param array<string,array{version:string,active:bool}>      $installed Plugin file => details.
	 * @return string missing, update, inactive or active.
	 */
	public static function state( array $addon, array $installed ): string {
		if ( ! isset( $installed[ $addon['slug'] ] ) ) {
			return 'missing';
		}
		$have = $installed[ $addon['slug'] ];
		if ( '' !== $addon['version'] && version_compare( $addon['version'], $have['version'], '>' ) ) {
			return 'update';
		}
		return $have['active'] ? 'active' : 'inactive';
	}

	/**
	 * Installed plugins in the shape state() wants.
	 *
	 * @return array<string,array{version:string,active:bool}>
	 */
	public static function installed(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$out[ $file ] = array(
				'version' => (string) ( $data['Version'] ?? '' ),
				'active'  => is_plugin_active( $file ),
			);
		}
		return $out;
	}

	/**
	 * The add-ons this license covers, cached for a few hours.
	 *
	 * @param bool $force Skip the cache.
	 * @return array<int,array{product_id:int,name:string,slug:string,version:string}>|\WP_Error
	 */
	public static function fetch( bool $force = false ) {
		$client = Keylion::client();
		if ( ! $client || ! Keylion::is_valid() ) {
			return new \WP_Error( 'docuknow_pro_addons', __( 'Activate your license to see your add-ons.', 'docuknow-pro' ) );
		}
		if ( ! $force ) {
			$cached = get_transient( self::CACHE );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$data = $client->request( 'check' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['success'] ) ) {
			return new \WP_Error( 'docuknow_pro_addons', isset( $data['message'] ) ? (string) $data['message'] : __( 'The license store did not return your add-ons.', 'docuknow-pro' ) );
		}
		$list = self::normalize( $data['addons'] ?? array() );
		set_transient( self::CACHE, $list, self::HOURS * HOUR_IN_SECONDS );
		return $list;
	}

	/**
	 * Download, verify and install (or update) one add-on, then clear the caches.
	 *
	 * @param int $product_id Store product id from the list.
	 * @return string|\WP_Error The plugin file on success.
	 */
	public static function install( int $product_id ) {
		$client = Keylion::client();
		if ( ! $client || ! Keylion::is_valid() ) {
			return new \WP_Error( 'docuknow_pro_addons', __( 'Activate your license first.', 'docuknow-pro' ) );
		}
		$list  = self::fetch();
		$known = is_wp_error( $list ) ? array() : wp_list_pluck( $list, 'product_id' );
		if ( ! in_array( $product_id, $known, true ) ) {
			return new \WP_Error( 'docuknow_pro_addons', __( 'That add-on is not part of your license.', 'docuknow-pro' ) );
		}
		$data = $client->request( 'version', array( 'product_id' => $product_id ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$url  = isset( $data['download_url'] ) ? (string) $data['download_url'] : '';
		$sum  = isset( $data['checksum'] ) ? (string) $data['checksum'] : '';
		$slug = isset( $data['slug'] ) ? (string) $data['slug'] : '';
		if ( empty( $data['success'] ) || '' === $url || '' === $sum || ! self::valid_slug( $slug ) ) {
			return new \WP_Error( 'docuknow_pro_addons', isset( $data['message'] ) && '' !== $data['message'] ? (string) $data['message'] : __( 'The store did not offer a download for this add-on.', 'docuknow-pro' ) );
		}
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( $client->store_url(), PHP_URL_HOST ) ) {
			return new \WP_Error( 'docuknow_pro_addons', __( 'The download is not on your license store, so it was refused.', 'docuknow-pro' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$file = download_url( $url, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( $sum, (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new \WP_Error( 'docuknow_pro_addons', __( 'The download did not match its checksum and was discarded.', 'docuknow-pro' ) );
		}

		$skin     = new \Automatic_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $file, array( 'overwrite_package' => true ) );
		wp_delete_file( $file );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			$errors = $skin->get_errors();
			return is_wp_error( $errors ) && $errors->has_errors() ? $errors : new \WP_Error( 'docuknow_pro_addons', __( 'The add-on could not be installed.', 'docuknow-pro' ) );
		}
		wp_clean_plugins_cache( true );
		return (string) $upgrader->plugin_info();
	}

	/**
	 * One message for the next screen load (the current user only).
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 */
	private static function flash( string $type, string $text ): void {
		set_transient( 'docuknow_pro_addon_msg_' . get_current_user_id(), array( $type, $text ), 60 );
	}

	/**
	 * Take the waiting message, if any.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function take_flash(): ?array {
		$key = 'docuknow_pro_addon_msg_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( ! is_array( $msg ) || 2 !== count( $msg ) ) {
			return null;
		}
		delete_transient( $key );
		return array( (string) $msg[0], (string) $msg[1] );
	}

	/**
	 * Button handler: refresh, install or update, activate.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		if ( 'refresh' === $do ) {
			if ( current_user_can( 'manage_options' ) ) {
				delete_transient( self::CACHE );
				self::fetch( true );
			}
		} elseif ( 'install' === $do ) {
			if ( ! current_user_can( 'install_plugins' ) ) {
				self::flash( 'error', __( 'You are not allowed to install plugins.', 'docuknow-pro' ) );
			} else {
				$file = self::install( $id );
				if ( is_wp_error( $file ) ) {
					self::flash( 'error', $file->get_error_message() );
				} else {
					$on = current_user_can( 'activate_plugins' ) ? activate_plugin( $file ) : null;
					self::flash( 'success', is_wp_error( $on ) ? __( 'Installed. Activate it from the Plugins screen.', 'docuknow-pro' ) : __( 'Add-on installed and active.', 'docuknow-pro' ) );
				}
			}
		} elseif ( 'activate' === $do ) {
			$slug  = isset( $_POST['slug'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.\/]/', '', wp_unslash( $_POST['slug'] ) ) : '';
			$known = is_array( get_transient( self::CACHE ) ) ? wp_list_pluck( get_transient( self::CACHE ), 'slug' ) : array();
			if ( current_user_can( 'activate_plugins' ) && in_array( $slug, $known, true ) ) {
				$on = activate_plugin( $slug );
				self::flash( is_wp_error( $on ) ? 'error' : 'success', is_wp_error( $on ) ? $on->get_error_message() : __( 'Add-on activated.', 'docuknow-pro' ) );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . AddonsScreen::SLUG ) );
		exit;
	}
}
