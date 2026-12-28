<?php
/**
 * Plugin Name:       DocuKnow AI Layouts
 * Description:       Describe the look of your docs in plain words. The AI builds a layout and colors, checks them against the DocuKnow layout rules, and saves them as a template pack you can pick.
 * Version:           0.1.3
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            1HotDesigns
 * Author URI:        https://1hotdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-ai-layouts
 *
 * @package DocuKnowAILayouts
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_AILAY_VERSION', '0.1.3' );
define( 'DOCUKNOW_AILAY_FILE', __FILE__ );
define( 'DOCUKNOW_AILAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'DOCUKNOW_AILAY_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'Builder', 'Screen', 'Addon' ) as $docuknow_ailay_class ) {
	require_once DOCUKNOW_AILAY_DIR . 'includes/' . $docuknow_ailay_class . '.php';
}
unset( $docuknow_ailay_class );

\DocuKnowAILayouts\Addon::hooks();
