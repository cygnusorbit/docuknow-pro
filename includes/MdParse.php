<?php
/**
 * Markdown to HTML for Git sync: front matter, headings, paragraphs, lists (nested by indent), ordered
 * lists, task items, fenced code, block quotes, rules, tables, images, links, bold, italic, inline code.
 * Raw HTML is escaped (the caller still runs wp_kses_post). Pure PHP, testable without WordPress.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class MdParse {

	/**
	 * Split YAML-style front matter (simple key: value lines) from the body.
	 *
	 * @param string $text Markdown file.
	 * @return array{meta:array<string,string>,body:string}
	 */
	public static function front_matter( string $text ): array {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$meta = array();
		if ( preg_match( '/^---\n(.*?)\n---\n?/s', $text, $m ) ) {
			foreach ( explode( "\n", $m[1] ) as $line ) {
				if ( preg_match( '/^([A-Za-z0-9_\-]+)\s*:\s*(.*)$/', $line, $kv ) ) {
					$meta[ strtolower( $kv[1] ) ] = trim( $kv[2], " \t\"'" );
				}
			}
			$text = substr( $text, strlen( $m[0] ) );
		}
		return array(
			'meta' => $meta,
			'body' => $text,
		);
	}

	/**
	 * First level-1 heading of a Markdown body, or ''.
	 *
	 * @param string $body Markdown.
	 */
	public static function first_h1( string $body ): string {
		return preg_match( '/^#\s+(.+?)\s*#*\s*$/m', $body, $m ) ? trim( $m[1] ) : '';
	}

	/**
	 * Convert Markdown to HTML.
	 *
	 * @param string $md       Markdown.
	 * @param bool   $drop_h1  Leave out the first level-1 heading (used as the title).
	 * @param string $base_url Base for relative links and images ('' keeps them as written).
	 */
	public static function to_html( string $md, bool $drop_h1 = false, string $base_url = '' ): string {
		$lines = explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $md ) );
		$out   = array();
		$para  = array();
		$i     = 0;
		$n     = count( $lines );
		$h1    = $drop_h1;
		$flush = static function () use ( &$para, &$out, $base_url ): void {
			if ( $para ) {
				$out[] = '<p>' . self::inline( implode( "\n", $para ), $base_url ) . '</p>';
				$para  = array();
			}
		};
		while ( $i < $n ) {
			$line = $lines[ $i ];
			if ( preg_match( '/^\s*(```|~~~)\s*([\w+\-#.]*)\s*$/', $line, $f ) ) {
				$flush();
				$fence = $f[1];
				$lang  = $f[2];
				$code  = array();
				++$i;
				while ( $i < $n && ! preg_match( '/^\s*' . preg_quote( $fence, '/' ) . '\s*$/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					++$i;
				}
				++$i;
				$out[] = '<pre><code' . ( '' !== $lang ? ' class="language-' . self::e( $lang ) . '"' : '' ) . '>' . self::e( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}
			if ( '' === trim( $line ) ) {
				$flush();
				++$i;
				continue;
			}
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $h ) ) {
				$flush();
				++$i;
				if ( $h1 && 1 === strlen( $h[1] ) ) {
					$h1 = false;
					continue;
				}
				$level = strlen( $h[1] );
				$text  = trim( $h[2] );
				$out[] = '<h' . $level . ' id="' . self::e( self::slug( $text ) ) . '">' . self::inline( $text, $base_url ) . '</h' . $level . '>';
				continue;
			}
			if ( preg_match( '/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line ) ) {
				$flush();
				$out[] = '<hr />';
				++$i;
				continue;
			}
			if ( preg_match( '/^\s*>/', $line ) ) {
				$flush();
				$quote = array();
				while ( $i < $n && preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $q ) ) {
					$quote[] = $q[1];
					++$i;
				}
				$out[] = '<blockquote>' . self::to_html( implode( "\n", $quote ), false, $base_url ) . '</blockquote>';
				continue;
			}
			if ( preg_match( '/^\s*\|.*\|\s*$/', $line ) && $i + 1 < $n && preg_match( '/^\s*\|?\s*:?-{2,}/', $lines[ $i + 1 ] ) ) {
				$flush();
				$head  = self::cells( $line );
				$align = array_map(
					static function ( string $c ): string {
						$c = trim( $c );
						if ( ':' === substr( $c, 0, 1 ) && ':' === substr( $c, -1 ) ) {
							return 'center';
						}
						return ':' === substr( $c, -1 ) ? 'right' : '';
					},
					self::cells( $lines[ $i + 1 ] )
				);
				$i    += 2;
				$html  = '<table><thead><tr>';
				foreach ( $head as $k => $c ) {
					$html .= '<th' . ( ! empty( $align[ $k ] ) ? ' style="text-align:' . $align[ $k ] . '"' : '' ) . '>' . self::inline( $c, $base_url ) . '</th>';
				}
				$html .= '</tr></thead><tbody>';
				while ( $i < $n && preg_match( '/^\s*\|.*\|\s*$/', $lines[ $i ] ) ) {
					$html .= '<tr>';
					foreach ( self::cells( $lines[ $i ] ) as $k => $c ) {
						$html .= '<td' . ( ! empty( $align[ $k ] ) ? ' style="text-align:' . $align[ $k ] . '"' : '' ) . '>' . self::inline( $c, $base_url ) . '</td>';
					}
					$html .= '</tr>';
					++$i;
				}
				$out[] = $html . '</tbody></table>';
				continue;
			}
			if ( preg_match( '/^(\s*)([-*+]|\d+[.)])\s+/', $line ) ) {
				$flush();
				$block = array();
				while ( $i < $n && ( preg_match( '/^(\s*)([-*+]|\d+[.)])\s+/', $lines[ $i ] ) || ( '' !== trim( $lines[ $i ] ) && preg_match( '/^\s{2,}\S/', $lines[ $i ] ) ) ) ) {
					$block[] = $lines[ $i ];
					++$i;
				}
				$out[] = self::list_html( $block, $base_url );
				continue;
			}
			$para[] = $line;
			++$i;
		}
		$flush();
		return implode( "\n", $out );
	}

	/**
	 * A list block (with nested lists by indent).
	 *
	 * @param string[] $lines    Lines.
	 * @param string   $base_url Base address.
	 */
	private static function list_html( array $lines, string $base_url ): string {
		preg_match( '/^(\s*)([-*+]|\d+[.)])\s+/', $lines[0], $m );
		$indent  = strlen( $m[1] );
		$ordered = ctype_digit( substr( $m[2], 0, 1 ) );
		$items   = array();
		$cur     = null;
		foreach ( $lines as $line ) {
			if ( preg_match( '/^(\s*)([-*+]|\d+[.)])\s+(.*)$/', $line, $mm ) && strlen( $mm[1] ) <= $indent ) {
				if ( null !== $cur ) {
					$items[] = $cur;
				}
				$cur = array( 'text' => $mm[3], 'sub' => array() );
			} elseif ( null !== $cur ) {
				$cur['sub'][] = $line;
			}
		}
		if ( null !== $cur ) {
			$items[] = $cur;
		}
		$tag  = $ordered ? 'ol' : 'ul';
		$html = '<' . $tag . '>';
		foreach ( $items as $item ) {
			$text = $item['text'];
			$box  = '';
			if ( preg_match( '/^\[( |x|X)\]\s+(.*)$/', $text, $t ) ) {
				$box  = '<input type="checkbox" disabled' . ( ' ' !== $t[1] ? ' checked' : '' ) . ' /> ';
				$text = $t[2];
			}
			$sub     = array_values( array_filter( $item['sub'], static function ( string $l ): bool { return '' !== trim( $l ); } ) );
			$nested  = '';
			$more    = array();
			if ( $sub && preg_match( '/^\s*([-*+]|\d+[.)])\s+/', $sub[0] ) ) {
				$nested = self::list_html( $sub, $base_url );
			} else {
				$more = array_map( 'trim', $sub );
			}
			$html .= '<li>' . $box . self::inline( trim( $text . ( $more ? "\n" . implode( "\n", $more ) : '' ) ), $base_url ) . $nested . '</li>';
		}
		return $html . '</' . $tag . '>';
	}

	/**
	 * Table cells of a row.
	 *
	 * @param string $row Row.
	 * @return string[]
	 */
	private static function cells( string $row ): array {
		$row = trim( trim( $row ), '|' );
		return array_map( 'trim', explode( '|', $row ) );
	}

	/**
	 * Inline Markdown.
	 *
	 * @param string $s        Text.
	 * @param string $base_url Base address.
	 */
	public static function inline( string $s, string $base_url = '' ): string {
		$codes = array();
		$s     = (string) preg_replace_callback(
			'/`([^`]+)`/',
			static function ( array $m ) use ( &$codes ): string {
				$codes[] = '<code>' . self::e( $m[1] ) . '</code>';
				return "\x01" . ( count( $codes ) - 1 ) . "\x01";
			},
			$s
		);
		$s = self::e( $s );
		$s = (string) preg_replace_callback(
			'/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
			static function ( array $m ) use ( $base_url ): string {
				return '<img src="' . self::url( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), $base_url ) . '" alt="' . $m[1] . '"' . ( ! empty( $m[3] ) ? ' title="' . $m[3] . '"' : '' ) . ' />';
			},
			$s
		);
		$s = (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
			static function ( array $m ) use ( $base_url ): string {
				return '<a href="' . self::url( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), $base_url ) . '">' . $m[1] . '</a>';
			},
			$s
		);
		$s = (string) preg_replace( '/&lt;(https?:\/\/[^&\s]+)&gt;/', '<a href="$1">$1</a>', $s );
		$s = (string) preg_replace( '/(\*\*|__)(?=\S)(.+?)(?<=\S)\1/', '<strong>$2</strong>', $s );
		$s = (string) preg_replace( '/(?<![\w*])\*(?=\S)(.+?)(?<=\S)\*(?!\*)/', '<em>$1</em>', $s );
		$s = (string) preg_replace( '/(?<![\w_])_(?=\S)(.+?)(?<=\S)_(?![\w_])/', '<em>$1</em>', $s );
		$s = (string) preg_replace( '/~~(.+?)~~/', '<del>$1</del>', $s );
		$s = str_replace( "  \n", "<br />\n", $s );
		return (string) preg_replace_callback(
			"/\x01(\d+)\x01/",
			static function ( array $m ) use ( $codes ): string {
				return $codes[ (int) $m[1] ];
			},
			$s
		);
	}

	/**
	 * Resolve a link or image address. Only http(s), mailto, anchors and relative paths are kept.
	 *
	 * @param string $url      Address as written.
	 * @param string $base_url Base for relative paths.
	 */
	private static function url( string $url, string $base_url ): string {
		$url = trim( $url );
		if ( preg_match( '#^(https?:|mailto:|\#)#i', $url ) ) {
			return self::e( $url );
		}
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) ) {
			return '#';
		}
		if ( '' !== $base_url ) {
			$url = rtrim( $base_url, '/' ) . '/' . ltrim( (string) preg_replace( '#^\./#', '', $url ), '/' );
		}
		return self::e( $url );
	}

	/**
	 * Anchor id for a heading.
	 *
	 * @param string $text Heading text.
	 */
	public static function slug( string $text ): string {
		$s = strtolower( trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', '-', strip_tags( $text ) ), '-' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class, tested without WordPress.
		return '' !== $s ? $s : 'section';
	}

	/**
	 * Escape.
	 *
	 * @param string $s Text.
	 */
	private static function e( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
	}
}
