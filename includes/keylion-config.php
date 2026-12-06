<?php
/**
 * KeyLion store link for DocuKnow Pro. Fill in the three values from your KeyLion store, then save.
 * The public key is public by design (it only lets this plugin check that answers came from your store).
 *
 * store_url   Your store address, for example https://example.com
 * product_id  The WooCommerce product (or tier) ID of DocuKnow Pro in that store.
 * public_key  Copy it from KeyLion > Settings in your store.
 *
 * Leave them empty to keep the license link off. Constants in wp-config.php, if set, take priority.
 *
 * @package DocuKnowPro
 */

defined( 'ABSPATH' ) || exit;

return array(
	'store_url'  => 'https://1hotdesigns.com',
	'product_id' => 482,
	'public_key' => 'GD8wchrIriI7eMdfHUATWQuSbT9k6a8VAkaZLxBr1Io=',
);
