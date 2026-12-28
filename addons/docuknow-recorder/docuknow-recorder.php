<?php
/**
 * Plugin Name:       DocuKnow Recorder
 * Description:       Record a how-to in your browser: every click becomes a step with a screenshot. Send it to DocuKnow as a draft doc. Includes the Chrome extension.
 * Version:           0.1.3
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            1HotDesigns
 * Author URI:        https://1hotdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-recorder
 *
 * @package DocuKnowRecorder
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_REC_VERSION', '0.1.3' );
define( 'DOCUKNOW_REC_FILE', __FILE__ );
define( 'DOCUKNOW_REC_DIR', plugin_dir_path( __FILE__ ) );

foreach ( array( 'Settings', 'Api', 'Screen', 'Addon' ) as $docuknow_rec_class ) {
	require_once DOCUKNOW_REC_DIR . 'includes/' . $docuknow_rec_class . '.php';
}
unset( $docuknow_rec_class );

\DocuKnowRecorder\Addon::hooks();
