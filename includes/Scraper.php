<?php
/**
 * Generic page scraper: finds the title and the main content of an HTML page. Pure, unit tested.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Scraper {

	private const DROP = array( 'script', 'style', 'noscript', 'nav', 'header', 'footer', 'aside', 'form', 'iframe', 'svg', 'button', 'select' );

	/**
	 * Extract from HTML.
	 *
	 * @param string $html Page HTML.
	 * @return array{title:string,content:string}
	 */
	public static function extract( string $html ): array {
		$empty = array(
			'title'   => '',
			'content' => '',
		);
		if ( '' === trim( $html ) ) {
			return $empty;
		}
		$previous = libxml_use_internal_errors( true );
		$doc      = new \DOMDocument();
		$ok       = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $ok ) {
			return $empty;
		}
		foreach ( self::DROP as $tag ) {
			$nodes = array();
			foreach ( $doc->getElementsByTagName( $tag ) as $node ) {
				$nodes[] = $node;
			}
			foreach ( $nodes as $node ) {
				if ( $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					$node->parentNode->removeChild( $node ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			}
		}
		$title = '';
		$h1    = $doc->getElementsByTagName( 'h1' )->item( 0 );
		if ( $h1 ) {
			$title = trim( (string) $h1->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		if ( '' === $title ) {
			$t     = $doc->getElementsByTagName( 'title' )->item( 0 );
			$title = $t ? trim( (string) $t->textContent ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		$main = $doc->getElementsByTagName( 'article' )->item( 0 );
		if ( ! $main ) {
			$main = $doc->getElementsByTagName( 'main' )->item( 0 );
		}
		if ( ! $main ) {
			$main = $doc->getElementsByTagName( 'body' )->item( 0 );
		}
		if ( ! $main ) {
			return array(
				'title'   => $title,
				'content' => '',
			);
		}
		if ( $h1 && $h1->parentNode && self::inside( $h1, $main ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$h1->parentNode->removeChild( $h1 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		$out = '';
		foreach ( $main->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$out .= $doc->saveHTML( $child );
		}
		return array(
			'title'   => $title,
			'content' => trim( $out ),
		);
	}

	/**
	 * Whether a node sits inside another.
	 *
	 * @param \DOMNode $node  Node.
	 * @param \DOMNode $outer Outer node.
	 */
	private static function inside( \DOMNode $node, \DOMNode $outer ): bool {
		for ( $n = $node->parentNode; $n; $n = $n->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( $n->isSameNode( $outer ) ) {
				return true;
			}
		}
		return false;
	}
}
