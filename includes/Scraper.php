<?php
/**
 * Generic page scraper: finds the title and the main content of an HTML page, cleans the markup and
 * reads robots.txt rules. Pure (no WordPress calls), unit tested.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class Scraper {

	/**
	 * Elements removed before anything is read.
	 */
	private const DROP = array( 'script', 'style', 'noscript', 'nav', 'header', 'footer', 'aside', 'form', 'iframe', 'svg', 'button', 'select', 'template', 'dialog', 'canvas', 'object', 'embed' );

	/**
	 * Elements kept in the result (everything else is unwrapped, its text stays).
	 */
	private const KEEP = array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'code', 'strong', 'b', 'em', 'i', 'a', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'figure', 'figcaption', 'sup', 'sub' );

	/**
	 * Wrappers that only group content: unwrapped, but they end a paragraph.
	 */
	private const BLOCK = array( 'div', 'section', 'article', 'main', 'details', 'summary', 'center', 'address' );

	/**
	 * Attributes that hold the real image address on lazy-loading pages, best first.
	 */
	private const LAZY = array( 'data-src', 'data-lazy-src', 'data-original', 'data-lazy', 'src' );

	/**
	 * Extract from HTML.
	 *
	 * @param string $html     Page HTML.
	 * @param string $base     Page address, used to make links and images absolute.
	 * @param string $selector Optional simple CSS selector for the content (#id, .class, tag.class, descendant with spaces).
	 * @return array{title:string,content:string}
	 */
	public static function extract( string $html, string $base = '', string $selector = '' ): array {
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
		$title = self::title( $doc );
		self::drop( $doc );
		$main = self::pick( $doc, $selector );
		if ( ! $main ) {
			return array(
				'title'   => $title,
				'content' => '',
			);
		}
		$content = self::tidy( self::render( $main, $base, false ) );
		if ( '' !== $title ) {
			$content = (string) preg_replace( '#^\s*<h[1-3]>\s*' . preg_quote( $title, '#' ) . '\s*</h[1-3]>#iu', '', $content, 1 );
		}
		return array(
			'title'   => $title,
			'content' => trim( $content ),
		);
	}

	/**
	 * Page title: the h1 that matches the title tag, else the only h1, else the title tag without the site name.
	 *
	 * @param \DOMDocument $doc Document.
	 */
	private static function title( \DOMDocument $doc ): string {
		$tag = '';
		$t   = $doc->getElementsByTagName( 'title' )->item( 0 );
		if ( $t ) {
			$tag = self::text( $t );
		}
		$h1s = array();
		foreach ( $doc->getElementsByTagName( 'h1' ) as $h ) {
			$txt = self::text( $h );
			if ( '' !== $txt ) {
				$h1s[] = $txt;
			}
		}
		if ( '' !== $tag ) {
			foreach ( $h1s as $h ) {
				if ( 0 === stripos( $tag, $h ) ) {
					return $h;
				}
			}
		}
		if ( 1 === count( $h1s ) ) {
			return $h1s[0];
		}
		if ( '' !== $tag ) {
			$parts = preg_split( '/\s+[|\x{2013}\x{2014}\x{00B7}\x{00BB}-]\s+/u', $tag );
			return trim( is_array( $parts ) && $parts ? (string) $parts[0] : $tag );
		}
		return $h1s ? $h1s[0] : '';
	}

	/**
	 * Remove page furniture (menus, scripts, forms, footers).
	 *
	 * @param \DOMDocument $doc Document.
	 */
	private static function drop( \DOMDocument $doc ): void {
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
	}

	/**
	 * Find the element that holds the article: the selector when it matches, else the block with the most
	 * real text (link-heavy blocks such as menus and sidebars score low), else article, main or body.
	 *
	 * @param \DOMDocument $doc      Document.
	 * @param string       $selector Optional selector.
	 */
	private static function pick( \DOMDocument $doc, string $selector ): ?\DOMNode {
		$xp = new \DOMXPath( $doc );
		if ( '' !== $selector ) {
			$query = self::xpath( $selector );
			$found = '' !== $query ? $xp->query( $query ) : false;
			if ( $found && $found->length ) {
				return $found->item( 0 );
			}
		}
		$score = array();
		$node  = array();
		$list  = $xp->query( '//p|//pre|//li|//td|//blockquote|//dd' );
		foreach ( $list ? $list : array() as $el ) {
			$text = self::text( $el );
			$len  = self::len( $text );
			if ( $len < 25 ) {
				continue;
			}
			$link = 0;
			foreach ( $el->getElementsByTagName( 'a' ) as $a ) {
				$link += self::len( self::text( $a ) );
			}
			$points = ( $len + 2 * substr_count( $text, ',' ) + 1 ) * max( 0, 1 - ( $link / $len ) );
			$parent = $el->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			$grand  = $parent ? $parent->parentNode : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			foreach ( array( array( $parent, 1 ), array( $grand, 0.5 ) ) as $pair ) {
				if ( $pair[0] instanceof \DOMElement ) {
					$id          = spl_object_id( $pair[0] );
					$node[ $id ] = $pair[0];
					$score[ $id ] = ( $score[ $id ] ?? 0 ) + $points * $pair[1];
				}
			}
		}
		if ( $score ) {
			arsort( $score );
			$best = (int) key( $score );
			// A wrapper that holds several equally good sections beats one of them.
			for ( $i = 0; $i < 3; $i++ ) {
				$up = $node[ $best ]->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( ! $up instanceof \DOMElement || 'body' === strtolower( $up->nodeName ) || ! isset( $score[ spl_object_id( $up ) ] ) || $score[ spl_object_id( $up ) ] < 0.75 * $score[ $best ] ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					break;
				}
				$best = spl_object_id( $up );
			}
			return $node[ $best ];
		}
		foreach ( array( 'article', 'main', 'body' ) as $tag ) {
			$el = $doc->getElementsByTagName( $tag )->item( 0 );
			if ( $el ) {
				return $el;
			}
		}
		return null;
	}

	/**
	 * Simple CSS selector to XPath: tag, #id, .class and descendants separated by spaces. Empty when not supported.
	 *
	 * @param string $selector Selector.
	 */
	public static function xpath( string $selector ): string {
		$selector = trim( $selector );
		if ( '' === $selector || ! preg_match( '/^[A-Za-z0-9_#.\-\s]+$/', $selector ) ) {
			return '';
		}
		$out = '';
		foreach ( preg_split( '/\s+/', $selector, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $part ) {
			if ( ! preg_match( '/^([A-Za-z][A-Za-z0-9]*)?(#[A-Za-z0-9_\-]+)?((?:\.[A-Za-z0-9_\-]+)*)$/', $part, $m ) ) {
				return '';
			}
			$out .= '//' . ( '' !== $m[1] ? strtolower( $m[1] ) : '*' );
			if ( '' !== $m[2] ) {
				$out .= '[@id="' . substr( $m[2], 1 ) . '"]';
			}
			foreach ( array_filter( explode( '.', $m[3] ) ) as $class ) {
				$out .= '[contains(concat(" ",normalize-space(@class)," ")," ' . $class . ' ")]';
			}
		}
		return $out;
	}

	/**
	 * Clean HTML of a node: only KEEP elements, no classes, ids, styles or scripts; images and links made absolute.
	 *
	 * @param \DOMNode $node Node.
	 * @param string   $base Page address.
	 * @param bool     $pre  Inside a pre element (keep whitespace).
	 */
	private static function render( \DOMNode $node, string $base, bool $pre ): string {
		$out = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$value = (string) $child->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$out  .= htmlspecialchars( $pre ? $value : (string) preg_replace( '/\s+/u', ' ', $value ), ENT_NOQUOTES, 'UTF-8' );
				continue;
			}
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( 'img' === $tag ) {
				$out .= self::img( $child, $base );
				continue;
			}
			if ( 'br' === $tag || 'hr' === $tag ) {
				$out .= '<' . $tag . ' />';
				continue;
			}
			$inner = self::render( $child, $base, $pre || 'pre' === $tag );
			if ( 'a' === $tag && ! preg_match( '/[\p{L}\p{N}]/u', strip_tags( $inner ) ) && false === stripos( $inner, '<img' ) ) {
				continue; // Icon-only links such as heading anchors (#).
			}
			if ( in_array( $tag, self::BLOCK, true ) ) {
				$out .= '' !== trim( $inner ) ? $inner . "\n\n" : '';
				continue;
			}
			if ( ! in_array( $tag, self::KEEP, true ) ) {
				$out .= $inner;
				continue;
			}
			if ( ! in_array( $tag, array( 'td', 'th', 'tr' ), true ) && '' === trim( strip_tags( $inner, '<img><br><hr>' ) ) ) {
				continue;
			}
			if ( 'a' === $tag ) {
				$href = self::url( $child->getAttribute( 'href' ), $base );
				$out .= '' === $href ? $inner : '<a href="' . htmlspecialchars( $href, ENT_QUOTES, 'UTF-8' ) . '">' . $inner . '</a>';
				continue;
			}
			$out .= '<' . $tag . '>' . $inner . '</' . $tag . '>';
		}
		return $out;
	}

	/**
	 * An image with its real address (lazy-loading placeholders skipped).
	 *
	 * @param \DOMElement $el   img element.
	 * @param string      $base Page address.
	 */
	private static function img( \DOMElement $el, string $base ): string {
		$src = '';
		foreach ( self::LAZY as $attr ) {
			$value = trim( $el->getAttribute( $attr ) );
			if ( '' !== $value && 0 !== stripos( $value, 'data:' ) ) {
				$src = $value;
				break;
			}
		}
		if ( '' === $src ) {
			$set = trim( $el->getAttribute( 'data-srcset' ) );
			$set = '' !== $set ? $set : trim( $el->getAttribute( 'srcset' ) );
			if ( '' !== $set ) {
				$first = preg_split( '/[\s,]+/', $set, 2 );
				$src   = $first ? (string) $first[0] : '';
			}
		}
		$src = self::url( $src, $base );
		if ( '' === $src ) {
			return '';
		}
		return '<img src="' . htmlspecialchars( $src, ENT_QUOTES, 'UTF-8' ) . '" alt="' . htmlspecialchars( trim( $el->getAttribute( 'alt' ) ), ENT_QUOTES, 'UTF-8' ) . '" />';
	}

	/**
	 * Make an address absolute against the page address. Empty for in-page anchors, javascript: and data: addresses.
	 *
	 * @param string $url  Address as found.
	 * @param string $base Page address.
	 */
	public static function url( string $url, string $base ): string {
		$url = trim( $url );
		if ( '' === $url || '#' === $url[0] || preg_match( '#^(javascript|data|vbscript):#i', $url ) ) {
			return '';
		}
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $url ) ) {
			return $url;
		}
		$p = '' !== $base ? parse_url( $base ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class, no WordPress.
		if ( ! is_array( $p ) || empty( $p['host'] ) ) {
			return $url;
		}
		$scheme = $p['scheme'] ?? 'https';
		$origin = $scheme . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		if ( 0 === strpos( $url, '//' ) ) {
			return $scheme . ':' . $url;
		}
		if ( '/' === $url[0] ) {
			return $origin . $url;
		}
		$path = $p['path'] ?? '/';
		if ( '?' === $url[0] ) {
			return $origin . $path . $url;
		}
		$dir  = (string) preg_replace( '#[^/]*$#', '', $path );
		$tail = '';
		if ( false !== strpos( $url, '?' ) ) {
			$tail = substr( $url, (int) strpos( $url, '?' ) );
			$url  = substr( $url, 0, (int) strpos( $url, '?' ) );
		}
		$segs = array();
		foreach ( explode( '/', $dir . $url ) as $seg ) {
			if ( '..' === $seg ) {
				array_pop( $segs );
			} elseif ( '.' !== $seg ) {
				$segs[] = $seg;
			}
		}
		return $origin . implode( '/', $segs ) . $tail;
	}

	/**
	 * Tidy the cleaned HTML: stray blank lines and spaces.
	 *
	 * @param string $html Cleaned HTML.
	 */
	private static function tidy( string $html ): string {
		$html = (string) preg_replace( '/[ \t]*\n[ \t]*\n[ \t\n]*/', "\n\n", $html );
		$html = (string) preg_replace( '#<(p|li|h[1-6])>\s+#', '<$1>', $html );
		$html = (string) preg_replace( '#\s+</(p|li|h[1-6])>#', '</$1>', $html );
		return trim( $html );
	}

	/**
	 * Text of a node with spaces collapsed.
	 *
	 * @param \DOMNode $node Node.
	 */
	private static function text( \DOMNode $node ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $node->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 */
	private static function len( string $text ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Whether robots.txt allows an agent to fetch a path (longest matching rule wins, Allow wins a tie).
	 *
	 * @param string $robots Contents of robots.txt (empty when there is none).
	 * @param string $path   Path with query, as in the address.
	 * @param string $agent  Lower case agent name.
	 */
	public static function robots_allows( string $robots, string $path, string $agent = 'docuknow' ): bool {
		$path   = '' === $path ? '/' : $path;
		$groups = array();
		$was    = false;
		foreach ( preg_split( '/\R/', $robots ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			$kv  = explode( ':', $line, 2 );
			$key = strtolower( trim( $kv[0] ) );
			$val = trim( $kv[1] );
			if ( 'user-agent' === $key ) {
				if ( ! $was ) {
					$groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
				}
				$groups[ count( $groups ) - 1 ]['agents'][] = strtolower( $val );
				$was = true;
				continue;
			}
			$was = false;
			if ( $groups && ( 'allow' === $key || 'disallow' === $key ) ) {
				$groups[ count( $groups ) - 1 ]['rules'][] = array( $key, $val );
			}
		}
		$agent    = strtolower( $agent );
		$specific = array();
		$star     = array();
		foreach ( $groups as $g ) {
			foreach ( $g['agents'] as $a ) {
				if ( '*' === $a ) {
					$star = array_merge( $star, $g['rules'] );
				} elseif ( '' !== $a && false !== strpos( $agent, $a ) ) {
					$specific = array_merge( $specific, $g['rules'] );
				}
			}
		}
		$rules   = $specific ? $specific : $star;
		$best    = -1;
		$allowed = true;
		foreach ( $rules as $rule ) {
			if ( '' === $rule[1] ) {
				continue;
			}
			$re = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $rule[1], '#' ) ) . '#';
			if ( 1 === preg_match( $re, $path ) ) {
				$len = strlen( $rule[1] );
				if ( $len > $best || ( $len === $best && 'allow' === $rule[0] ) ) {
					$best    = $len;
					$allowed = 'allow' === $rule[0];
				}
			}
		}
		return $allowed;
	}
}
