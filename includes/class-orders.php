<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

use WC_Order;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

final class Orders
{
    /**
     * Machine-managed PriceCue audit keys. These remain stored on the order
     * item but are hidden from WooCommerce's generic order-item meta editor.
     *
     * @var string[]
     */
    private const INTERNAL_META_KEYS = [
        '_pcqt_rule_id',
        '_pcqt_tier_threshold',
        '_pcqt_effective_quantity',
        '_pcqt_unit_price',
        '_pcqt_pricing_mode',
        '_pcqt_version',
    ];

    private Cart $cart;

    public function __construct(Cart $cart)
    {
        $this->cart = $cart;
    }

    public function register_hooks(): void
    {
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'persist_metadata'], 20, 4);
        add_filter('woocommerce_hidden_order_itemmeta', [$this, 'hide_internal_order_item_meta']);
    }

    /**
     * Keep PriceCue's audit trail stored and queryable while preventing
     * machine-managed fields from cluttering the WooCommerce order editor.
     *
     * @param string[] $hidden_keys
     * @return string[]
     */
    public function hide_internal_order_item_meta(array $hidden_keys): array
    {
        return array_values(array_unique(array_merge($hidden_keys, self::INTERNAL_META_KEYS)));
    }

    /**
     * @param array<string,mixed> $values
     */
    public function persist_metadata(WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order): void
    {
        unset($cart_item_key, $order);

        if (! empty($values['variation_id'])) {
            return;
        }

        $product_id = absint($values['product_id'] ?? 0);
        if ($product_id < 1) {
            return;
        }

        $effective_quantity = $this->cart->get_effective_quantity_for_product($product_id, $values);
        $context            = $this->cart->get_pricing_context($product_id, $effective_quantity);
        if (! $context) {
            return;
        }

        $item->add_meta_data((string) $context['label_key'], (string) $context['label_value'], true);
        $item->add_meta_data('_pcqt_rule_id', (int) $context['rule_id'], true);
        $item->add_meta_data('_pcqt_tier_threshold', (int) $context['tier_threshold'], true);
        $item->add_meta_data('_pcqt_effective_quantity', (int) $context['effective_quantity'], true);
        $item->add_meta_data('_pcqt_unit_price', wc_format_decimal((float) $context['unit_price']), true);
        $item->add_meta_data('_pcqt_pricing_mode', (string) $context['pricing_mode'], true);
        $item->add_meta_data('_pcqt_version', PCQT_VERSION, true);
    }
}
