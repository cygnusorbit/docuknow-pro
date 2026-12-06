<?php
/**
 * Pro settings: email report and custom CSS. One option, sanitized on save.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'docuknow_pro';

	/**
	 * Stored settings with defaults.
	 *
	 * @return array{report_on:int,report_to:string,css:string,kit_url:string}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'report_on' => empty( $stored['report_on'] ) ? 0 : 1,
			'report_to' => isset( $stored['report_to'] ) ? (string) $stored['report_to'] : '',
			'css'       => isset( $stored['css'] ) ? (string) $stored['css'] : '',
			'kit_url'   => isset( $stored['kit_url'] ) ? (string) $stored['kit_url'] : '',
		);
	}

	/**
	 * Accept only a Font Awesome Kit script address: https://kit.fontawesome.com/<id>.js
	 *
	 * @param mixed $url Submitted address.
	 */
	public static function clean_kit_url( $url ): string {
		$url = is_string( $url ) ? trim( $url ) : '';
		return 1 === preg_match( '#^https://kit\.fontawesome\.com/[a-z0-9]{6,20}\.js$#', $url ) ? $url : '';
	}

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_filter( 'docuknow_inline_css', array( self::class, 'output_css' ), 50 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'kit' ) );
		add_filter( 'script_loader_tag', array( self::class, 'kit_tag' ), 10, 2 );
	}

	/**
	 * Load the owner's Font Awesome Kit when DocuKnow is set to use it. This is the only outside request Pro makes,
	 * and only after the owner pastes their own Kit address here and picks "Font Awesome Kit" as the icon source.
	 */
	public static function kit(): void {
		if ( ! License::is_active() || 'kit' !== (string) \DocuKnow\Core\Settings::get( 'icon_source' ) ) {
			return;
		}
		$url = self::clean_kit_url( self::get()['kit_url'] );
		if ( '' !== $url ) {
			wp_enqueue_script( 'docuknow-pro-fa-kit', $url, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the Kit address is versioned by Font Awesome.
		}
	}

	/**
	 * Font Awesome Kits are loaded with crossorigin="anonymous".
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 */
	public static function kit_tag( $tag, $handle ): string {
		$tag = (string) $tag;
		return 'docuknow-pro-fa-kit' === $handle ? str_replace( ' src=', ' crossorigin="anonymous" src=', $tag ) : $tag;
	}

	/**
	 * Register the option.
	 */
	public static function register(): void {
		register_setting(
			'docuknow_pro',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Clean submitted values.
	 *
	 * @param mixed $raw Raw values.
	 */
	public static function sanitize( $raw ): array {
		$raw   = is_array( $raw ) ? $raw : array();
		$email = isset( $raw['report_to'] ) ? sanitize_email( (string) $raw['report_to'] ) : '';
		return array(
			'report_on' => empty( $raw['report_on'] ) ? 0 : 1,
			'report_to' => is_email( $email ) ? $email : '',
			'css'       => Css::clean( isset( $raw['css'] ) ? wp_unslash( (string) $raw['css'] ) : '' ),
			'kit_url'   => self::clean_kit_url( $raw['kit_url'] ?? '' ),
		);
	}

	/**
	 * Add the owner's CSS after the token CSS.
	 *
	 * @param string $css CSS so far.
	 */
	public static function output_css( $css ): string {
		$css = (string) $css;
		if ( ! License::is_active() ) {
			return $css;
		}
		$own = self::get()['css'];
		return '' === $own ? $css : $css . "\n" . $own;
	}
}
