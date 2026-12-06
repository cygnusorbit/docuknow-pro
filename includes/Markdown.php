<?php
/**
 * Small HTML to Markdown converter for the Markdown export. Handles headings, paragraphs, lists,
 * links, emphasis, code and line breaks; anything else keeps its text.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Markdown {

	/**
	 * Convert HTML.
	 *
	 * @param string $html HTML.
	 */
	public static function from_html( string $html ): string {
		$s = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$s = (string) preg_replace_callback(
			'#<pre[^>]*>(.*?)</pre>#is',
			static function ( array $m ): string {
				return "\n\n```\n" . html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) . "\n```\n\n";
			},
			$s
		);
		for ( $i = 6; $i >= 1; $i-- ) {
			$s = (string) preg_replace_callback(
				'#<h' . $i . '[^>]*>(.*?)</h' . $i . '>#is',
				static function ( array $m ) use ( $i ): string {
					return "\n\n" . str_repeat( '#', $i ) . ' ' . trim( strip_tags( $m[1] ) ) . "\n\n";
				},
				$s
			);
		}
		$s = (string) preg_replace( '#<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '[$2]($1)', $s );
		$s = (string) preg_replace( '#<(strong|b)>(.*?)</\1>#is', '**$2**', $s );
		$s = (string) preg_replace( '#<(em|i)>(.*?)</\1>#is', '*$2*', $s );
		$s = (string) preg_replace( '#<code[^>]*>(.*?)</code>#is', '`$1`', $s );
		$s = (string) preg_replace( '#<li[^>]*>(.*?)</li>#is', "\n- $1", $s );
		$s = (string) preg_replace( '#<br\s*/?>#i', "  \n", $s );
		$s = (string) preg_replace( '#</(p|div|ul|ol|blockquote)>#i', "\n\n", $s );
		$s = html_entity_decode( strip_tags( $s ), ENT_QUOTES, 'UTF-8' );
		$s = (string) preg_replace( "/\n{3,}/", "\n\n", $s );
		return trim( $s ) . "\n";
	}

	/**
	 * A safe file name for a doc.
	 *
	 * @param string $slug Slug.
	 */
	public static function file_name( string $slug ): string {
		$slug = strtolower( (string) preg_replace( '/[^a-zA-Z0-9\-]+/', '-', $slug ) );
		$slug = trim( $slug, '-' );
		return ( '' === $slug ? 'doc' : substr( $slug, 0, 80 ) ) . '.md';
	}

	/**
	 * Front matter block.
	 *
	 * @param array<string,string> $fields Key => value.
	 */
	public static function front_matter( array $fields ): string {
		$out = "---\n";
		foreach ( $fields as $k => $v ) {
			$out .= preg_replace( '/[^a-z_]/', '', strtolower( (string) $k ) ) . ': "' . str_replace( array( '\\', '"', "\n", "\r" ), array( '\\\\', '\\"', ' ', ' ' ), (string) $v ) . "\"\n";
		}
		return $out . "---\n\n";
	}
}
