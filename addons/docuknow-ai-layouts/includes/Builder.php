<?php
/**
 * Turns a plain-words request into a checked layout tree and color set, and saves it as a user template pack.
 * Nothing the AI returns is trusted: the tree goes through the core Tree validator with the module's known
 * components, colors go through the core color check, and the finished pack is loaded by the core pack loader.
 *
 * @package DocuKnowAILayouts
 */

namespace DocuKnowAILayouts;

use DocuKnow\Core\Layout\Choices;
use DocuKnow\Core\Layout\Tree;
use DocuKnow\Core\Packs;
use DocuKnow\Core\Tokens;
use DocuKnowAI\Client;
use DocuKnowPro\UserPacks;

defined( 'ABSPATH' ) || exit;

final class Builder {

	/**
	 * System prompt: the rules of the tree format in short.
	 *
	 * @param string $module Module id.
	 * @return string
	 */
	private static function system( string $module ): string {
		$keys = implode( ', ', array_slice( Tokens::color_keys(), 0, 12 ) );
		return 'You design the page layout and brand colors for the "' . $module . '" page of a documentation plugin. Answer only with one JSON object: {"name":"short pack name","colors":{"color-primary":"#hex"},"layout":{tree}}. '
			. 'Tree rules: every node has a unique "id" (a-z, 0-9, - or _, at most 40 characters) and a "type". The root is {"id":"page","type":"page","children":[regions]}. A region is {"type":"region","region":"header|sidebar|main|aside|footer","children":[...]}. '
			. 'Inside a region use "component" nodes ({"type":"component","component":"name"}) or "row" nodes. A row holds only "column" nodes; a column has "span" (1 to 12, or {"desktop":n,"tablet":n,"mobile":n}) and holds rows or components. The columns of one row should add up to 12 on desktop. '
			. 'Use only the components named in the Components line, each at most once, and no other keys. Colors: use only these keys when needed: ' . $keys . '. Values are hex colors. Keep text readable: do not make the primary color very light.';
	}

	/**
	 * Ask the AI and check what comes back.
	 *
	 * @param string $module  Module id.
	 * @param string $request The owner's words.
	 * @return array{name:string,module:string,colors:array<string,string>,layout:array}|\WP_Error
	 */
	public static function generate( string $module, string $request ) {
		$all = Choices::all();
		if ( ! isset( $all[ $module ] ) ) {
			return new \WP_Error( 'docuknow_ailay_module', __( 'Choose a page type.', 'docuknow-ai-layouts' ) );
		}
		$request = mb_substr( trim( wp_strip_all_tags( $request ) ), 0, 600 );
		if ( mb_strlen( $request ) < 5 ) {
			return new \WP_Error( 'docuknow_ailay_short', __( 'Describe the look you want in a sentence or two.', 'docuknow-ai-layouts' ) );
		}
		$comps = $all[ $module ];
		$user  = 'Components: ' . implode( ', ', $comps ) . "\nRequest: " . $request;
		$out   = Client::ask( 'layout', self::system( $module ), $user, 2500 );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return self::check( (string) $out, $module, $comps );
	}

	/**
	 * Parse and validate the AI answer.
	 *
	 * @param string   $raw    Answer text.
	 * @param string   $module Module id.
	 * @param string[] $comps  Allowed components.
	 * @return array|\WP_Error
	 */
	public static function check( string $raw, string $module, array $comps ) {
		$data = null;
		if ( preg_match( '/\{.*\}/s', $raw, $m ) ) {
			$data = json_decode( $m[0], true );
		}
		if ( ! is_array( $data ) || ! isset( $data['layout'] ) ) {
			return new \WP_Error( 'docuknow_ailay_parse', __( 'The AI answer could not be read. Please try again.', 'docuknow-ai-layouts' ) );
		}
		$tree = $data['layout'];
		$res  = Tree::validate( $tree, $comps );
		if ( ! $res['ok'] ) {
			return new \WP_Error( 'docuknow_ailay_tree', __( 'The AI built a layout that breaks the layout rules. Please try again.', 'docuknow-ai-layouts' ) . ' (' . esc_html( implode( '; ', array_slice( $res['errors'], 0, 3 ) ) ) . ')' );
		}
		if ( ! self::has_component( (array) $tree ) ) {
			return new \WP_Error( 'docuknow_ailay_empty', __( 'The AI layout has no content. Please try again.', 'docuknow-ai-layouts' ) );
		}
		$colors = array();
		$keys   = Tokens::color_keys();
		foreach ( is_array( $data['colors'] ?? null ) ? $data['colors'] : array() as $key => $value ) {
			$clean = Tokens::sanitize_color( $value );
			if ( is_string( $key ) && in_array( $key, $keys, true ) && '' !== $clean ) {
				$colors[ $key ] = $clean;
			}
		}
		$name = isset( $data['name'] ) && is_string( $data['name'] ) ? trim( mb_substr( sanitize_text_field( $data['name'] ), 0, 60 ) ) : '';
		return array(
			'name'   => '' !== $name ? $name : __( 'AI layout', 'docuknow-ai-layouts' ),
			'module' => $module,
			'colors' => $colors,
			'layout' => $tree,
		);
	}

	/**
	 * Whether a tree holds at least one component.
	 *
	 * @param array $node Node.
	 */
	private static function has_component( array $node ): bool {
		if ( 'component' === ( $node['type'] ?? '' ) ) {
			return true;
		}
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( is_array( $child ) && self::has_component( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A short text outline of a tree, for the preview.
	 *
	 * @param array $node  Node.
	 * @param int   $depth Depth.
	 * @return string[]
	 */
	public static function outline( array $node, int $depth = 0 ): array {
		$type = (string) ( $node['type'] ?? '' );
		$text = 'region' === $type ? 'region: ' . (string) ( $node['region'] ?? '' ) : ( 'component' === $type ? (string) ( $node['component'] ?? '' ) : ( 'column' === $type ? 'column ' . wp_json_encode( $node['span'] ?? 12 ) : $type ) );
		$rows = array( array( $depth, $text ) );
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( is_array( $child ) ) {
				foreach ( self::outline( $child, $depth + 1 ) as $row ) {
					$rows[] = $row;
				}
			}
		}
		return 0 === $depth ? array_map(
			static function ( array $r ): array {
				return array(
					'depth' => (int) $r[0],
					'text'  => (string) $r[1],
				);
			},
			$rows
		) : $rows;
	}

	/**
	 * Save a checked draft as a user pack. Other pages keep the layouts the site uses now.
	 *
	 * @param array $draft Draft from generate().
	 * @return string|\WP_Error Pack id.
	 */
	public static function save( array $draft ) {
		if ( ! Addon::licensed() ) {
			return new \WP_Error( 'docuknow_ailay_license', __( 'Saving packs needs an active DocuKnow Pro license.', 'docuknow-ai-layouts' ) );
		}
		$module = (string) $draft['module'];
		$check  = Tree::validate( $draft['layout'], Choices::all()[ $module ] ?? array() );
		if ( ! $check['ok'] ) {
			return new \WP_Error( 'docuknow_ailay_tree', __( 'The layout is not valid.', 'docuknow-ai-layouts' ) );
		}
		$name   = trim( mb_substr( sanitize_text_field( (string) $draft['name'] ), 0, 60 ) );
		$id     = UserPacks::pack_id( $name, array_keys( Packs::all() ) );
		$dir    = UserPacks::base() . '/' . $id;
		$colors = (array) $draft['colors'];
		$tokens = array(
			'shared'  => array(),
			'light'   => $colors,
			'dark'    => $colors,
			'modules' => array(),
		);
		$set    = Tokens::sanitize_set( $tokens, false );
		$files  = array(
			'manifest.json' => array(
				'id'          => $id,
				'name'        => $name,
				'version'     => '1.0.0',
				'api'         => defined( 'DOCUKNOW_API_VERSION' ) ? (int) DOCUKNOW_API_VERSION : 1,
				'tier'        => 'pro',
				'modules'     => Tokens::MODULES,
				'description' => __( 'Built with AI Layouts.', 'docuknow-ai-layouts' ),
			),
			'tokens.json'   => $set['set'],
		);
		foreach ( Tokens::MODULES as $m ) {
			$files[ 'layouts/' . $m . '.json' ] = $m === $module ? $draft['layout'] : Packs::layout_for( $m );
		}
		$ok = true;
		foreach ( $files as $rel => $content ) {
			$ok = $ok && wp_mkdir_p( dirname( $dir . '/' . $rel ) ) && false !== file_put_contents( $dir . '/' . $rel, wp_json_encode( $content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own folder in uploads.
		}
		$loaded = $ok ? Packs::load_dir( $dir ) : array( 'ok' => false );
		if ( empty( $loaded['ok'] ) ) {
			self::remove( $dir );
			return new \WP_Error( 'docuknow_ailay_write', __( 'The pack could not be saved.', 'docuknow-ai-layouts' ) );
		}
		return $id;
	}

	/**
	 * Remove a half-written pack folder inside the packs folder.
	 *
	 * @param string $dir Folder.
	 */
	private static function remove( string $dir ): void {
		$base = realpath( UserPacks::base() );
		$real = realpath( $dir );
		if ( false === $base || false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $real, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- own folder in uploads.
		}
		rmdir( $real );
	}
}
