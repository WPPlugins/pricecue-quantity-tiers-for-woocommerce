<?php
/**
 * Uninstall PriceCue Quantity Tiers for WooCommerce.
 *
 * Removes PriceCue rule posts and product assignment metadata. Historical
 * WooCommerce order-item metadata is intentionally preserved as part of the
 * store's order records.
 *
 * @package PriceCue_Quantity_Tiers
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$pcqt_rule_ids = get_posts(
    [
        'post_type'      => 'pcqt_rule',
        'post_status'    => 'any',
        'fields'         => 'ids',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ]
);

foreach ((array) $pcqt_rule_ids as $pcqt_rule_id) {
    wp_delete_post((int) $pcqt_rule_id, true);
}

// Clear product-level rule assignments.
delete_metadata('post', 0, '_pcqt_rule_id', '', true);
