<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

use WC_Cart;

defined('ABSPATH') || exit;

final class Cart
{
    private Rule_Repository $rules;

    private Tier_Resolver $resolver;

    private Pricing $pricing;

    private bool $applying = false;

    public function __construct(Rule_Repository $rules, Tier_Resolver $resolver, Pricing $pricing)
    {
        $this->rules    = $rules;
        $this->resolver = $resolver;
        $this->pricing  = $pricing;
    }

    public function register_hooks(): void
    {
        add_action('woocommerce_before_calculate_totals', [$this, 'apply_prices'], 20);
        add_filter('woocommerce_get_item_data', [$this, 'add_cart_item_data'], 20, 2);
    }

    public function apply_prices(WC_Cart $cart): void
    {
        if ($this->applying || $cart->is_empty()) {
            return;
        }

        $this->applying = true;

        try {
            $quantities = $this->get_effective_quantities($cart);

            foreach ($cart->get_cart() as $cart_item) {
                $product_id = $this->supported_product_id_from_cart_item($cart_item);
                if ($product_id < 1 || ! isset($quantities[$product_id])) {
                    continue;
                }

                $context = $this->get_pricing_context($product_id, $quantities[$product_id]);
                if (! $context || ! isset($cart_item['data']) || ! $cart_item['data'] instanceof \WC_Product) {
                    continue;
                }

                $cart_item['data']->set_price($context['unit_price']);
            }
        } finally {
            $this->applying = false;
        }
    }

    /**
     * @param array<int,array<string,mixed>> $item_data
     * @param array<string,mixed> $cart_item
     * @return array<int,array<string,mixed>>
     */
    public function add_cart_item_data(array $item_data, array $cart_item): array
    {
        $product_id = $this->supported_product_id_from_cart_item($cart_item);
        if ($product_id < 1) {
            return $item_data;
        }

        $effective_quantity = $this->get_effective_quantity_for_product($product_id, $cart_item);
        $context            = $this->get_pricing_context($product_id, $effective_quantity);
        if (! $context) {
            return $item_data;
        }

        $item_data[] = [
            'key'   => $context['label_key'],
            'value' => $context['label_value'],
        ];

        return $item_data;
    }

    /**
     * @return array<int,int>
     */
    public function get_effective_quantities(WC_Cart $cart): array
    {
        $quantities = [];

        foreach ($cart->get_cart() as $cart_item) {
            $product_id = $this->supported_product_id_from_cart_item($cart_item);
            $quantity   = $this->whole_quantity($cart_item['quantity'] ?? 0);

            if ($product_id < 1 || $quantity < 1) {
                continue;
            }

            $rule = $this->rules->get_rule_for_product($product_id);
            if (! $rule) {
                continue;
            }

            $quantities[$product_id] = ($quantities[$product_id] ?? 0) + $quantity;
        }

        return $quantities;
    }

    /**
     * @param array<string,mixed> $fallback_cart_item
     */
    public function get_effective_quantity_for_product(int $product_id, array $fallback_cart_item = []): int
    {
        if (function_exists('WC') && WC()->cart instanceof WC_Cart) {
            $quantities = $this->get_effective_quantities(WC()->cart);
            if (isset($quantities[$product_id])) {
                return $quantities[$product_id];
            }
        }

        return $this->whole_quantity($fallback_cart_item['quantity'] ?? 0);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get_pricing_context(int $product_id, int $effective_quantity): ?array
    {
        if ($effective_quantity < 1) {
            return null;
        }

        $rule = $this->rules->get_rule_for_product($product_id);
        if (! $rule || empty($rule['tiers'])) {
            return null;
        }

        $tier = $this->resolver->resolve($rule['tiers'], $effective_quantity);
        if (! $tier) {
            return null;
        }

        $base_price = $this->rules->get_base_price($product_id);
        if (null === $base_price) {
            return null;
        }

        $unit_price = $this->pricing->calculate_unit_price($base_price, $tier);

        return [
            'rule_id'            => (int) $rule['id'],
            'product_id'         => $product_id,
            'effective_quantity' => $effective_quantity,
            'tier_threshold'     => absint($tier['threshold'] ?? 0),
            'pricing_mode'       => sanitize_key((string) ($tier['pricing_mode'] ?? '')),
            'pricing_value'      => (string) ($tier['value'] ?? ''),
            'base_price'         => $base_price,
            'unit_price'         => $unit_price,
            'label_key'          => (string) $rule['label_key'],
            'label_value'        => $this->rules->format_customer_label($rule, $effective_quantity),
        ];
    }

    /**
     * @param array<string,mixed> $cart_item
     */
    private function supported_product_id_from_cart_item(array $cart_item): int
    {
        if (! empty($cart_item['variation_id'])) {
            return 0;
        }

        $product_id = absint($cart_item['product_id'] ?? 0);
        if ($product_id < 1) {
            return 0;
        }

        if (isset($cart_item['data']) && $cart_item['data'] instanceof \WC_Product && ! $cart_item['data']->is_type('simple')) {
            return 0;
        }

        return $product_id;
    }

    /**
     * v1 intentionally supports normal whole-unit simple products only.
     */
    private function whole_quantity($quantity): int
    {
        if (! is_numeric($quantity)) {
            return 0;
        }

        $numeric = (float) $quantity;
        if ($numeric < 1 || abs($numeric - round($numeric)) > 0.000001) {
            return 0;
        }

        return (int) round($numeric);
    }
}
