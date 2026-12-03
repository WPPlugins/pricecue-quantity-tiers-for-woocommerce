<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

use WC_Product;

defined('ABSPATH') || exit;

final class Frontend
{
    private Rule_Repository $rules;

    private Pricing $pricing;

    public function __construct(Rule_Repository $rules, Pricing $pricing)
    {
        $this->rules   = $rules;
        $this->pricing = $pricing;
    }

    public function register_hooks(): void
    {
        add_action('woocommerce_before_add_to_cart_button', [$this, 'render_selector'], 25);
        add_filter('body_class', [$this, 'add_body_class']);
    }

    /**
     * Marks simple product pages where a PriceCue selector can render.
     *
     * This lets frontend compatibility CSS stay narrowly scoped even when a
     * caching/minification plugin aggregates PriceCue CSS globally.
     *
     * @param array<int, string> $classes Body classes.
     * @return array<int, string>
     */
    public function add_body_class(array $classes): array
    {
        if (! function_exists('is_product') || ! is_product()) {
            return $classes;
        }

        $product_id = (int) get_queried_object_id();
        if ($product_id < 1) {
            return $classes;
        }

        $product = wc_get_product($product_id);
        if (! $product instanceof WC_Product || ! $product->is_type('simple')) {
            return $classes;
        }

        $rule       = $this->rules->get_rule_for_product($product_id);
        $base_price = $this->rules->get_base_price($product_id);

        if ($rule && null !== $base_price && ! empty($rule['tiers'])) {
            $classes[] = 'pcqt-product-page';
        }

        return array_values(array_unique($classes));
    }

    public function render_selector(): void
    {
        global $product;

        if (! $product instanceof WC_Product || ! $product->is_type('simple')) {
            return;
        }

        $product_id = $product->get_id();
        $rule       = $this->rules->get_rule_for_product($product_id);
        $base_price = $this->rules->get_base_price($product_id);

        if (! $rule || null === $base_price || empty($rule['tiers'])) {
            return;
        }

        $max_quantity = (int) $product->get_max_purchase_quantity();
        $cards        = [];

        foreach ($rule['tiers'] as $tier) {
            $threshold = absint($tier['threshold'] ?? 0);
            if ($threshold < 1) {
                continue;
            }

            $unit_price    = $this->pricing->calculate_unit_price($base_price, $tier);
            $tier_total    = $unit_price * $threshold;
            $regular_total = $base_price * $threshold;
            $available     = ! ($max_quantity > 0 && $threshold > $max_quantity);
            $title         = trim((string) ($tier['title'] ?? ''));

            $cards[] = [
                'threshold'     => $threshold,
                'title'         => '' !== $title ? $title : sprintf(
                    /* translators: %d: quantity threshold. */
                    __('Buy %d', 'pricecue-quantity-tiers-for-woocommerce'),
                    $threshold
                ),
                'badge'         => (string) ($tier['badge'] ?? ''),
                'unit_price'    => $unit_price,
                'tier_total'    => $tier_total,
                'regular_total' => $regular_total,
                'available'     => $available,
            ];
        }

        if (empty($cards)) {
            return;
        }

        $heading         = trim((string) ($rule['heading'] ?? ''));
        $heading         = '' !== $heading ? $heading : __('Choose your quantity', 'pricecue-quantity-tiers-for-woocommerce');
        $final_card      = $cards[count($cards) - 1];
        $final_threshold = (int) $final_card['threshold'];
        $final_unit      = (float) $final_card['unit_price'];
        $show_final_help = ! empty($final_card['available']) && ($max_quantity < 1 || $max_quantity > $final_threshold);
        $price_format    = get_woocommerce_price_format();

        wp_enqueue_style('pcqt-frontend', PCQT_URL . 'assets/css/frontend.css', [], PCQT_VERSION);
        wp_enqueue_script('pcqt-frontend', PCQT_URL . 'assets/js/frontend.js', [], PCQT_VERSION, true);

        $pcqt_product_id      = $product_id;
        $pcqt_cards           = $cards;
        $pcqt_heading         = $heading;
        $pcqt_final_threshold = $final_threshold;
        $pcqt_final_unit      = $final_unit;
        $pcqt_show_final_help = $show_final_help;
        $pcqt_price_format    = $price_format;
        $pcqt_storefront_formats = $rule['storefront_formats'];

        $template = PCQT_PATH . 'templates/tier-selector.php';
        if (is_readable($template)) {
            include $template;
        }
    }
}
