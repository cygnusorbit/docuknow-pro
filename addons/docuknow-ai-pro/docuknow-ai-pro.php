<?php
/**
 * Plugin Name:       DocuKnow AI Pro
 * Description:       The Pro layer for DocuKnow AI: chatbot history, analytics, unanswered questions and lead capture, missing topic finder, AI related docs and doc translation.
 * Version:           0.1.4
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            1HotDesigns
 * Author URI:        https://1hotdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-ai-pro
 *
 * @package DocuKnowAIPro
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_AIPRO_VERSION', '0.1.4' );
define( 'DOCUKNOW_AIPRO_FILE', __FILE__ );
define( 'DOCUKNOW_AIPRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'DOCUKNOW_AIPRO_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'Settings', 'Store', 'Chatx', 'Intel', 'Related', 'Translate', 'Frontend', 'Screen', 'Addon' ) as $docuknow_aipro_class ) {
	require_once DOCUKNOW_AIPRO_DIR . 'includes/' . $docuknow_aipro_class . '.php';
}
unset( $docuknow_aipro_class );

register_deactivation_hook( __FILE__, array( '\DocuKnowAIPro\Store', 'unschedule' ) );
\DocuKnowAIPro\Addon::hooks();
