<?php
/**
 * Plugin Name:       DocuKnow Pro
 * Description:       Pro features for DocuKnow: more template packs, per-module themes and layouts, internal docs, custom CSS, email report, website import and Markdown export.
 * Version:           1.0.10
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  docuknow
 * Author:            1HotDesigns
 * Author URI:        https://1hotdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docuknow-pro
 * Domain Path:       /languages
 *
 * @package DocuKnowPro
 */

defined( 'ABSPATH' ) || exit;

define( 'DOCUKNOW_PRO_VERSION', '1.0.10' );
define( 'DOCUKNOW_PRO_FILE', __FILE__ );
define( 'DOCUKNOW_PRO_DIR', plugin_dir_path( __FILE__ ) );

require_once DOCUKNOW_PRO_DIR . 'includes/keylion-sdk.php';
require_once DOCUKNOW_PRO_DIR . 'includes/License.php';
foreach ( array( 'Keylion', 'LicenseScreen', 'Addons', 'AddonsScreen', 'Css', 'Settings', 'Internal', 'UserPacks', 'Report', 'Analytics', 'Health', 'AnalyticsScreen', 'Access', 'LinkHealth', 'Insights', 'Scraper', 'Markdown', 'Images', 'ImportHelper', 'ApiSpec', 'MdParse', 'ApiDocs', 'GitSync', 'HelpDeskImport', 'InstantAnswer', 'McpWrite', 'IntegrationsScreen', 'ImportExportScreens', 'Tools', 'Pro' ) as $docuknow_pro_class ) {
	require_once DOCUKNOW_PRO_DIR . 'includes/' . $docuknow_pro_class . '.php';
}
unset( $docuknow_pro_class );

\DocuKnowPro\Pro::hooks();

register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( \DocuKnowPro\GitSync::HOOK );
	}
);
