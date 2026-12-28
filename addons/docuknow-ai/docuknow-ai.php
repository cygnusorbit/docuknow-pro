<?php
/**
 * Plugin Name:       DocuKnow AI
 * Description:       AI tools for DocuKnow with your own key: writer and summarizer in the doc editor, category suggestions for imported docs, and a chatbot that answers from your docs.
 * Version:           0.2.5
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            1HotDesigns
 * Author URI:        https://1hotdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-ai
 *
 * @package DocuKnowAI
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_AI_VERSION', '0.2.5' );
define( 'DOCUKNOW_AI_FILE', __FILE__ );
define( 'DOCUKNOW_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'DOCUKNOW_AI_URL', plugin_dir_url( __FILE__ ) );

require_once DOCUKNOW_AI_DIR . 'includes/Provider.php';
foreach ( array( 'Providers/Base', 'Providers/Mock', 'Providers/Claude', 'Providers/OpenAI', 'Settings', 'Usage', 'Client', 'Writer', 'Compile', 'Search', 'Chat', 'Screen', 'Addon' ) as $docuknow_ai_class ) {
	require_once DOCUKNOW_AI_DIR . 'includes/' . $docuknow_ai_class . '.php';
}
unset( $docuknow_ai_class );

\DocuKnowAI\Addon::hooks();
