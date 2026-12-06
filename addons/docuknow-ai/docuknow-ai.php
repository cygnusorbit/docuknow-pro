<?php
/**
 * Plugin Name:       DocuKnow AI (skeleton)
 * Description:       Add-on skeleton for AI features in DocuKnow. It registers with DocuKnow and defines the provider interface. It makes no requests and calls no model yet.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            DocuKnow
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-ai
 *
 * @package DocuKnowAI
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_AI_VERSION', '0.1.0' );
define( 'DOCUKNOW_AI_FILE', __FILE__ );
define( 'DOCUKNOW_AI_DIR', plugin_dir_path( __FILE__ ) );

require_once DOCUKNOW_AI_DIR . 'includes/Provider.php';
require_once DOCUKNOW_AI_DIR . 'includes/Addon.php';

\DocuKnowAI\Addon::hooks();
