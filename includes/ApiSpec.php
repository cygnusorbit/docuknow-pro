<?php
/**
 * API spec reader: turns an OpenAPI 3.x, Swagger 2.0 or Postman 2.x collection (JSON, or YAML when the
 * server has the yaml extension) into a flat list of endpoints, and renders one endpoint as doc HTML.
 * Pure PHP: no WordPress calls, so it can be tested on its own.
 *
 * @package DocuKnowPro
 */

namespace DocuKnowPro;

defined( 'ABSPATH' ) || exit;

final class ApiSpec {

	private const METHODS = array( 'get', 'post', 'put', 'patch', 'delete', 'head', 'options' );

	/**
	 * Decode spec text.
	 *
	 * @param string $text JSON or YAML.
	 * @return array|null Decoded array, or null when it cannot be read.
	 */
	public static function decode( string $text ): ?array {
		$text = trim( $text );
		if ( '' === $text ) {
			return null;
		}
		$data = json_decode( $text, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		if ( function_exists( 'yaml_parse' ) ) {
			$data = @yaml_parse( $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad YAML returns false.
			return is_array( $data ) ? $data : null;
		}
		return null;
	}

	/**
	 * Which format a decoded document is.
	 *
	 * @param array $doc Decoded spec.
	 * @return string openapi, swagger, postman or ''.
	 */
	public static function format( array $doc ): string {
		if ( isset( $doc['openapi'] ) && 0 === strpos( (string) $doc['openapi'], '3' ) ) {
			return 'openapi';
		}
		if ( isset( $doc['swagger'] ) && 0 === strpos( (string) $doc['swagger'], '2' ) ) {
			return 'swagger';
		}
		if ( isset( $doc['info']['schema'] ) && false !== strpos( (string) $doc['info']['schema'], 'getpostman.com' ) ) {
			return 'postman';
		}
		if ( isset( $doc['item'] ) && is_array( $doc['item'] ) && isset( $doc['info'] ) ) {
			return 'postman';
		}
		return '';
	}

	/**
	 * Read a spec into its title, version, base address and endpoints.
	 *
	 * @param array $doc Decoded spec.
	 * @return array{format:string,title:string,version:string,base:string,ops:array<int,array>}
	 */
	public static function parse( array $doc ): array {
		$format = self::format( $doc );
		$out    = array(
			'format'  => $format,
			'title'   => '',
			'version' => '',
			'base'    => '',
			'ops'     => array(),
		);
		if ( 'openapi' === $format || 'swagger' === $format ) {
			$out['title']   = (string) ( $doc['info']['title'] ?? '' );
			$out['version'] = (string) ( $doc['info']['version'] ?? '' );
			if ( 'openapi' === $format ) {
				$out['base'] = (string) ( $doc['servers'][0]['url'] ?? '' );
			} else {
				$scheme      = isset( $doc['schemes'][0] ) ? (string) $doc['schemes'][0] : 'https';
				$out['base'] = isset( $doc['host'] ) ? $scheme . '://' . $doc['host'] . (string) ( $doc['basePath'] ?? '' ) : '';
			}
			foreach ( (array) ( $doc['paths'] ?? array() ) as $path => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$shared = isset( $item['parameters'] ) && is_array( $item['parameters'] ) ? $item['parameters'] : array();
				foreach ( self::METHODS as $method ) {
					if ( empty( $item[ $method ] ) || ! is_array( $item[ $method ] ) ) {
						continue;
					}
					$out['ops'][] = self::oas_op( $doc, (string) $path, $method, $item[ $method ], $shared, $format );
				}
			}
		} elseif ( 'postman' === $format ) {
			$out['title'] = (string) ( $doc['info']['name'] ?? '' );
			foreach ( self::postman_vars( $doc ) as $name => $value ) {
				if ( in_array( strtolower( $name ), array( 'baseurl', 'base_url', 'url', 'host' ), true ) ) {
					$out['base'] = $value;
				}
			}
			self::postman_walk( (array) ( $doc['item'] ?? array() ), array(), $out['ops'] );
		}
		return $out;
	}

	/**
	 * One OpenAPI or Swagger operation.
	 *
	 * @param array  $doc    Whole spec (for $ref).
	 * @param string $path   Path.
	 * @param string $method Method.
	 * @param array  $op     Operation.
	 * @param array  $shared Path-level parameters.
	 * @param string $format openapi or swagger.
	 */
	private static function oas_op( array $doc, string $path, string $method, array $op, array $shared, string $format ): array {
		$params = array();
		$body   = '';
		foreach ( array_merge( $shared, (array) ( $op['parameters'] ?? array() ) ) as $p ) {
			$p = self::deref( $doc, $p );
			if ( ! is_array( $p ) || empty( $p['name'] ) ) {
				continue;
			}
			if ( 'body' === ( $p['in'] ?? '' ) ) {
				$body = self::example( $doc, $p['schema'] ?? array() );
				continue;
			}
			$schema   = isset( $p['schema'] ) ? self::deref( $doc, $p['schema'] ) : $p;
			$params[] = array(
				'name'     => (string) $p['name'],
				'in'       => (string) ( $p['in'] ?? '' ),
				'required' => ! empty( $p['required'] ),
				'type'     => self::type_of( is_array( $schema ) ? $schema : array() ),
				'desc'     => (string) ( $p['description'] ?? '' ),
			);
		}
		if ( 'openapi' === $format && ! empty( $op['requestBody'] ) ) {
			$rb      = self::deref( $doc, $op['requestBody'] );
			$content = is_array( $rb ) ? (array) ( $rb['content'] ?? array() ) : array();
			$media   = $content['application/json'] ?? ( $content ? reset( $content ) : array() );
			if ( is_array( $media ) ) {
				if ( isset( $media['example'] ) ) {
					$body = self::pretty( $media['example'] );
				} elseif ( isset( $media['schema'] ) ) {
					$body = self::example( $doc, $media['schema'] );
				}
			}
		}
		$responses = array();
		foreach ( (array) ( $op['responses'] ?? array() ) as $code => $resp ) {
			$resp        = self::deref( $doc, $resp );
			$responses[] = array(
				'code' => (string) $code,
				'desc' => is_array( $resp ) ? (string) ( $resp['description'] ?? '' ) : '',
			);
		}
		$tags = array_values( array_filter( array_map( 'strval', (array) ( $op['tags'] ?? array() ) ) ) );
		return array(
			'key'         => strtoupper( $method ) . ' ' . $path,
			'method'      => strtoupper( $method ),
			'path'        => $path,
			'summary'     => (string) ( $op['summary'] ?? ( $op['operationId'] ?? '' ) ),
			'description' => (string) ( $op['description'] ?? '' ),
			'group'       => $tags ? $tags[0] : '',
			'params'      => $params,
			'body'        => $body,
			'responses'   => $responses,
			'deprecated'  => ! empty( $op['deprecated'] ),
		);
	}

	/**
	 * Postman collection variables.
	 *
	 * @param array $doc Collection.
	 * @return array<string,string>
	 */
	private static function postman_vars( array $doc ): array {
		$out = array();
		foreach ( (array) ( $doc['variable'] ?? array() ) as $v ) {
			if ( is_array( $v ) && isset( $v['key'] ) ) {
				$out[ (string) $v['key'] ] = (string) ( $v['value'] ?? '' );
			}
		}
		return $out;
	}

	/**
	 * Walk Postman folders; the first folder name becomes the group.
	 *
	 * @param array $items  Items.
	 * @param array $folder Folder names so far.
	 * @param array $ops    Collected operations (by reference).
	 */
	private static function postman_walk( array $items, array $folder, array &$ops ): void {
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( isset( $item['item'] ) && is_array( $item['item'] ) ) {
				self::postman_walk( $item['item'], array_merge( $folder, array( (string) ( $item['name'] ?? '' ) ) ), $ops );
				continue;
			}
			if ( empty( $item['request'] ) ) {
				continue;
			}
			$req    = is_array( $item['request'] ) ? $item['request'] : array( 'url' => (string) $item['request'] );
			$method = strtoupper( (string) ( $req['method'] ?? 'GET' ) );
			$url    = $req['url'] ?? '';
			$params = array();
			if ( is_array( $url ) ) {
				$raw  = (string) ( $url['raw'] ?? '' );
				$path = '/' . implode( '/', array_map( 'strval', (array) ( $url['path'] ?? array() ) ) );
				foreach ( (array) ( $url['query'] ?? array() ) as $q ) {
					if ( is_array( $q ) && isset( $q['key'] ) ) {
						$params[] = array( 'name' => (string) $q['key'], 'in' => 'query', 'required' => empty( $q['disabled'] ), 'type' => 'string', 'desc' => (string) ( $q['description'] ?? '' ) );
					}
				}
				foreach ( (array) ( $url['variable'] ?? array() ) as $q ) {
					if ( is_array( $q ) && isset( $q['key'] ) ) {
						$params[] = array( 'name' => (string) $q['key'], 'in' => 'path', 'required' => true, 'type' => 'string', 'desc' => (string) ( $q['description'] ?? '' ) );
					}
				}
			} else {
				$raw  = (string) $url;
				$path = (string) preg_replace( '#^(\{\{[^}]+\}\}|https?://[^/]+)#', '', $raw );
				$path = '' === $path ? '/' : $path;
				$path = (string) strtok( $path, '?' );
			}
			foreach ( (array) ( $req['header'] ?? array() ) as $h ) {
				if ( is_array( $h ) && isset( $h['key'] ) && 'content-type' !== strtolower( (string) $h['key'] ) ) {
					$params[] = array( 'name' => (string) $h['key'], 'in' => 'header', 'required' => empty( $h['disabled'] ), 'type' => 'string', 'desc' => (string) ( $h['description'] ?? '' ) );
				}
			}
			$body = '';
			if ( isset( $req['body']['raw'] ) ) {
				$decoded = json_decode( (string) $req['body']['raw'], true );
				$body    = is_array( $decoded ) ? self::pretty( $decoded ) : (string) $req['body']['raw'];
			}
			$desc = $req['description'] ?? '';
			$desc = is_array( $desc ) ? (string) ( $desc['content'] ?? '' ) : (string) $desc;
			$ops[] = array(
				'key'         => $method . ' ' . $path . ( $folder ? ' @' . implode( '/', $folder ) : '' ) . ' #' . (string) ( $item['name'] ?? '' ),
				'method'      => $method,
				'path'        => $path,
				'summary'     => (string) ( $item['name'] ?? $path ),
				'description' => $desc,
				'group'       => $folder ? (string) $folder[0] : '',
				'params'      => $params,
				'body'        => $body,
				'responses'   => array(),
				'deprecated'  => false,
			);
		}
	}

	/**
	 * Follow a local $ref (#/components/... or #/definitions/...), up to a few levels.
	 *
	 * @param array $doc   Spec.
	 * @param mixed $node  Node.
	 * @param int   $depth Depth guard.
	 * @return mixed
	 */
	public static function deref( array $doc, $node, int $depth = 0 ) {
		while ( is_array( $node ) && isset( $node['$ref'] ) && is_string( $node['$ref'] ) && $depth < 8 ) {
			$ref = $node['$ref'];
			if ( 0 !== strpos( $ref, '#/' ) ) {
				return array();
			}
			$node = $doc;
			foreach ( explode( '/', substr( $ref, 2 ) ) as $part ) {
				$part = str_replace( array( '~1', '~0' ), array( '/', '~' ), $part );
				if ( ! is_array( $node ) || ! array_key_exists( $part, $node ) ) {
					return array();
				}
				$node = $node[ $part ];
			}
			++$depth;
		}
		return $node;
	}

	/**
	 * Short type label for a schema.
	 *
	 * @param array $s Schema.
	 */
	private static function type_of( array $s ): string {
		$type = (string) ( $s['type'] ?? '' );
		if ( 'array' === $type && isset( $s['items']['type'] ) ) {
			return 'array of ' . (string) $s['items']['type'];
		}
		if ( isset( $s['enum'] ) && is_array( $s['enum'] ) ) {
			return ( '' !== $type ? $type . ': ' : '' ) . implode( ' | ', array_map( 'strval', array_slice( $s['enum'], 0, 8 ) ) );
		}
		return '' !== $type ? $type . ( isset( $s['format'] ) ? ' (' . (string) $s['format'] . ')' : '' ) : 'string';
	}

	/**
	 * Example JSON for a schema: uses example values when present, otherwise placeholders.
	 *
	 * @param array $doc    Spec.
	 * @param mixed $schema Schema.
	 */
	public static function example( array $doc, $schema ): string {
		$value = self::sample( $doc, $schema, 0 );
		return null === $value ? '' : self::pretty( $value );
	}

	/**
	 * Build a sample value.
	 *
	 * @param array $doc    Spec.
	 * @param mixed $schema Schema.
	 * @param int   $depth  Depth guard.
	 * @return mixed
	 */
	private static function sample( array $doc, $schema, int $depth ) {
		$schema = self::deref( $doc, $schema );
		if ( ! is_array( $schema ) || $depth > 5 ) {
			return null;
		}
		if ( array_key_exists( 'example', $schema ) ) {
			return $schema['example'];
		}
		if ( isset( $schema['allOf'] ) && is_array( $schema['allOf'] ) ) {
			$merged = array();
			foreach ( $schema['allOf'] as $part ) {
				$v = self::sample( $doc, $part, $depth + 1 );
				if ( is_array( $v ) ) {
					$merged = array_merge( $merged, $v );
				}
			}
			return $merged;
		}
		foreach ( array( 'oneOf', 'anyOf' ) as $k ) {
			if ( isset( $schema[ $k ][0] ) ) {
				return self::sample( $doc, $schema[ $k ][0], $depth + 1 );
			}
		}
		if ( isset( $schema['enum'][0] ) ) {
			return $schema['enum'][0];
		}
		$type = (string) ( $schema['type'] ?? ( isset( $schema['properties'] ) ? 'object' : 'string' ) );
		switch ( $type ) {
			case 'object':
				$out = array();
				foreach ( (array) ( $schema['properties'] ?? array() ) as $name => $prop ) {
					$out[ (string) $name ] = self::sample( $doc, $prop, $depth + 1 );
				}
				return $out;
			case 'array':
				$item = self::sample( $doc, $schema['items'] ?? array(), $depth + 1 );
				return null === $item ? array() : array( $item );
			case 'integer':
				return 0;
			case 'number':
				return 0.0;
			case 'boolean':
				return true;
			default:
				return isset( $schema['format'] ) ? (string) $schema['format'] : 'string';
		}
	}

	/**
	 * Pretty JSON.
	 *
	 * @param mixed $value Value.
	 */
	private static function pretty( $value ): string {
		$json = json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure class, tested without WordPress.
		return false === $json ? '' : $json;
	}

	/**
	 * Escape for HTML.
	 *
	 * @param string $s Text.
	 */
	private static function e( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Light Markdown for descriptions: paragraphs, `code`, **bold** and links.
	 *
	 * @param string $s Text.
	 */
	private static function text( string $s ): string {
		$s = trim( $s );
		if ( '' === $s ) {
			return '';
		}
		$out = '';
		foreach ( preg_split( '/\n\s*\n/', $s ) ?: array() as $para ) {
			$p    = self::e( trim( $para ) );
			$p    = (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', $p );
			$p    = (string) preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $p );
			$p    = (string) preg_replace( '/\[([^\]]+)\]\((https?:[^)\s]+)\)/', '<a href="$2">$1</a>', $p );
			$out .= '<p>' . nl2br( $p, false ) . '</p>';
		}
		return $out;
	}

	/**
	 * Doc HTML for one endpoint. Labels are passed in so the caller can translate them.
	 *
	 * @param array  $op     Operation from parse().
	 * @param string $base   Base address.
	 * @param array  $labels Keys: parameters, name, in, type, required, yes, no, description, body, responses, status, example, deprecated.
	 */
	public static function render( array $op, string $base, array $labels = array() ): string {
		$l      = array_merge(
			array(
				'parameters'  => 'Parameters',
				'name'        => 'Name',
				'in'          => 'In',
				'type'        => 'Type',
				'required'    => 'Required',
				'yes'         => 'Yes',
				'no'          => 'No',
				'description' => 'Description',
				'body'        => 'Request body',
				'responses'   => 'Responses',
				'status'      => 'Status',
				'example'     => 'Example request',
				'deprecated'  => 'Deprecated',
			),
			$labels
		);
		$method = strtoupper( (string) $op['method'] );
		$html   = '<div class="dkp-api"><p class="dkp-api__line"><span class="dkp-api__method dkp-api__method--' . self::e( strtolower( $method ) ) . '">' . self::e( $method ) . '</span> <code class="dkp-api__path">' . self::e( (string) $op['path'] ) . '</code>'
			. ( ! empty( $op['deprecated'] ) ? ' <span class="dkp-api__deprecated">' . self::e( $l['deprecated'] ) . '</span>' : '' ) . '</p>';
		$html  .= self::text( (string) $op['description'] );
		if ( ! empty( $op['params'] ) ) {
			$html .= '<h2>' . self::e( $l['parameters'] ) . '</h2><table class="dkp-api__table"><thead><tr><th>' . self::e( $l['name'] ) . '</th><th>' . self::e( $l['in'] ) . '</th><th>' . self::e( $l['type'] ) . '</th><th>' . self::e( $l['required'] ) . '</th><th>' . self::e( $l['description'] ) . '</th></tr></thead><tbody>';
			foreach ( $op['params'] as $p ) {
				$html .= '<tr><td><code>' . self::e( (string) $p['name'] ) . '</code></td><td>' . self::e( (string) $p['in'] ) . '</td><td>' . self::e( (string) $p['type'] ) . '</td><td>' . self::e( $p['required'] ? $l['yes'] : $l['no'] ) . '</td><td>' . self::e( (string) $p['desc'] ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		if ( '' !== (string) $op['body'] ) {
			$html .= '<h2>' . self::e( $l['body'] ) . '</h2><pre class="dkp-api__code"><code>' . self::e( (string) $op['body'] ) . '</code></pre>';
		}
		if ( ! empty( $op['responses'] ) ) {
			$html .= '<h2>' . self::e( $l['responses'] ) . '</h2><table class="dkp-api__table"><thead><tr><th>' . self::e( $l['status'] ) . '</th><th>' . self::e( $l['description'] ) . '</th></tr></thead><tbody>';
			foreach ( $op['responses'] as $r ) {
				$html .= '<tr><td><code>' . self::e( (string) $r['code'] ) . '</code></td><td>' . self::e( (string) $r['desc'] ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		$html .= '<h2>' . self::e( $l['example'] ) . '</h2><pre class="dkp-api__code"><code>' . self::e( self::curl( $op, $base ) ) . '</code></pre>';
		return $html . '</div>';
	}

	/**
	 * A curl line for the endpoint.
	 *
	 * @param array  $op   Operation.
	 * @param string $base Base address.
	 */
	public static function curl( array $op, string $base ): string {
		$base  = '' !== $base ? rtrim( $base, '/' ) : 'https://api.example.com';
		$query = array();
		$lines = array();
		foreach ( (array) $op['params'] as $p ) {
			if ( 'query' === $p['in'] && $p['required'] ) {
				$query[] = $p['name'] . '=…';
			} elseif ( 'header' === $p['in'] ) {
				$lines[] = "  -H '" . $p['name'] . ": …'";
			}
		}
		$url = $base . (string) $op['path'] . ( $query ? '?' . implode( '&', $query ) : '' );
		$cmd = 'curl -X ' . strtoupper( (string) $op['method'] ) . " '" . $url . "'";
		if ( '' !== (string) $op['body'] ) {
			$lines[] = "  -H 'Content-Type: application/json'";
			$lines[] = "  -d '" . str_replace( "'", "'\\''", (string) $op['body'] ) . "'";
		}
		return $lines ? $cmd . " \\\n" . implode( " \\\n", $lines ) : $cmd;
	}
}
