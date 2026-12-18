<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

use WC_Product;

defined('ABSPATH') || exit;

final class Rule_Repository
{
    public const POST_TYPE = 'pcqt_rule';

    public const META_ENABLED        = '_pcqt_enabled';
    public const META_PRODUCT_IDS    = '_pcqt_product_ids';
    public const META_TIERS          = '_pcqt_tiers';
    public const META_HEADING        = '_pcqt_heading';
    public const META_LABEL_KEY      = '_pcqt_label_key';
    public const META_LABEL_SINGULAR = '_pcqt_label_singular';
    public const META_LABEL_PLURAL   = '_pcqt_label_plural';
    public const META_STOREFRONT_FORMATS = '_pcqt_storefront_formats';

    public const STOREFRONT_FORMAT_TOKENS = [
        'single_unit_price' => ['{price}'],
        'unit_price'        => ['{total_qty}', '{price}'],
        'savings'           => ['{savings}'],
        'variation_item'    => ['{quantity}'],
    ];

    public const PRODUCT_RULE_META   = '_pcqt_rule_id';

    public function register_hooks(): void
    {
        add_action('init', [$this, 'register_post_type']);
    }

    public function register_post_type(): void
    {
        $labels = [
            'name'               => __('PriceCue Quantity Tiers', 'pricecue-quantity-tiers-for-woocommerce'),
            'singular_name'      => __('Quantity Tier Rule', 'pricecue-quantity-tiers-for-woocommerce'),
            'menu_name'          => __('PriceCue Quantity Tiers', 'pricecue-quantity-tiers-for-woocommerce'),
            'add_new'            => __('Add New', 'pricecue-quantity-tiers-for-woocommerce'),
            'add_new_item'       => __('Add Quantity Tier Rule', 'pricecue-quantity-tiers-for-woocommerce'),
            'edit_item'          => __('Edit Quantity Tier Rule', 'pricecue-quantity-tiers-for-woocommerce'),
            'new_item'           => __('New Quantity Tier Rule', 'pricecue-quantity-tiers-for-woocommerce'),
            'view_item'          => __('View Quantity Tier Rule', 'pricecue-quantity-tiers-for-woocommerce'),
            'search_items'       => __('Search Quantity Tier Rules', 'pricecue-quantity-tiers-for-woocommerce'),
            'not_found'          => __('No quantity tier rules found.', 'pricecue-quantity-tiers-for-woocommerce'),
            'not_found_in_trash' => __('No quantity tier rules found in Trash.', 'pricecue-quantity-tiers-for-woocommerce'),
        ];

        register_post_type(
            self::POST_TYPE,
            [
                'labels'              => $labels,
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'woocommerce',
                'show_in_admin_bar'   => false,
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'supports'            => ['title'],
                'capabilities'        => [
                    'edit_post'              => 'manage_woocommerce',
                    'read_post'              => 'manage_woocommerce',
                    'delete_post'            => 'manage_woocommerce',
                    'edit_posts'             => 'manage_woocommerce',
                    'edit_others_posts'      => 'manage_woocommerce',
                    'publish_posts'          => 'manage_woocommerce',
                    'read_private_posts'     => 'manage_woocommerce',
                    'delete_posts'           => 'manage_woocommerce',
                    'delete_private_posts'   => 'manage_woocommerce',
                    'delete_published_posts' => 'manage_woocommerce',
                    'delete_others_posts'    => 'manage_woocommerce',
                    'edit_private_posts'     => 'manage_woocommerce',
                    'edit_published_posts'   => 'manage_woocommerce',
                    'create_posts'           => 'manage_woocommerce',
                ],
                'map_meta_cap'        => false,
                'rewrite'             => false,
                'query_var'           => false,
            ]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get_rule(int $rule_id, bool $active_only = true): ?array
    {
        $post = get_post($rule_id);
        if (! $post || self::POST_TYPE !== $post->post_type) {
            return null;
        }

        $enabled = 'yes' === get_post_meta($rule_id, self::META_ENABLED, true);
        if ($active_only && ('publish' !== $post->post_status || ! $enabled)) {
            return null;
        }

        $tiers = get_post_meta($rule_id, self::META_TIERS, true);
        if (! is_array($tiers)) {
            $tiers = [];
        }

        usort(
            $tiers,
            static fn(array $a, array $b): int => ((int) ($a['threshold'] ?? 0)) <=> ((int) ($b['threshold'] ?? 0))
        );

        $product_ids = get_post_meta($rule_id, self::META_PRODUCT_IDS, true);
        if (! is_array($product_ids)) {
            $product_ids = [];
        }

        return [
            'id'             => $rule_id,
            'enabled'        => $enabled,
            'product_ids'    => array_values(array_unique(array_map('absint', $product_ids))),
            'tiers'          => $tiers,
            'heading'        => (string) (get_post_meta($rule_id, self::META_HEADING, true) ?: __('Choose your quantity', 'pricecue-quantity-tiers-for-woocommerce')),
            'label_key'      => (string) (get_post_meta($rule_id, self::META_LABEL_KEY, true) ?: __('Bundle', 'pricecue-quantity-tiers-for-woocommerce')),
            'label_singular' => (string) (get_post_meta($rule_id, self::META_LABEL_SINGULAR, true) ?: __('{quantity} item', 'pricecue-quantity-tiers-for-woocommerce')),
            'label_plural'   => (string) (get_post_meta($rule_id, self::META_LABEL_PLURAL, true) ?: __('{quantity} items', 'pricecue-quantity-tiers-for-woocommerce')),
            'storefront_formats' => $this->get_storefront_formats($rule_id),
        ];
    }

    /** @return array<string,string> */
    public function get_storefront_formats(int $rule_id): array
    {
        $stored = get_post_meta($rule_id, self::META_STOREFRONT_FORMATS, true);
        $formats = [];
        foreach (self::STOREFRONT_FORMAT_TOKENS as $key => $tokens) {
            $value = is_array($stored) && isset($stored[$key]) && is_string($stored[$key])
                ? trim($stored[$key]) : '';
            $formats[$key] = $value;
            // Preserve pre-1.0.17 multiple-unit wording until the merchant edits the rule.
            // New saves require both total quantity and effective price.
            $read_tokens = 'unit_price' === $key ? ['{price}'] : $tokens;
            foreach ($read_tokens as $token) {
                if (false === strpos($value, $token)) {
                    $formats[$key] = '';
                    break;
                }
            }
        }

        return $formats;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get_rule_for_product(int $product_id): ?array
    {
        $rule_id = $this->get_rule_id_for_product($product_id);
        if ($rule_id < 1) {
            return null;
        }

        $rule = $this->get_rule($rule_id, true);
        if (! $rule || ! in_array($product_id, $rule['product_ids'], true)) {
            return null;
        }

        // A product converted from variable to simple must never interpret bundle totals as unit prices.
        $product = $this->get_fresh_rule_product($product_id);
        $bundle = false;
        foreach ($rule['tiers'] as $tier) {
            if ('exact_bundle' === ($tier['pricing_mode'] ?? '')) {
                $bundle = true;
                break;
            }
        }
        if (! $product || ($product->is_type('simple') && $bundle) || ($product->is_type('variable') && ! $bundle)) {
            return null;
        }

        return $rule;
    }

    public function get_rule_id_for_product(int $product_id): int
    {
        $product = $this->get_fresh_rule_product($product_id);
        if (! $product) {
            return 0;
        }

        return absint($product->get_meta(self::PRODUCT_RULE_META, true));
    }

    public function set_rule_id_for_product(int $product_id, int $rule_id): bool
    {
        $product = $this->get_fresh_rule_product($product_id);
        if (! $product) {
            return false;
        }

        $product->update_meta_data(self::PRODUCT_RULE_META, $rule_id);
        $product->save_meta_data();

        return true;
    }

    public function clear_rule_id_for_product(int $product_id, ?int $expected_rule_id = null): bool
    {
        $product = $this->get_fresh_rule_product($product_id);
        if (! $product) {
            return false;
        }

        if (null !== $expected_rule_id && absint($product->get_meta(self::PRODUCT_RULE_META, true)) !== $expected_rule_id) {
            return false;
        }

        $product->delete_meta_data(self::PRODUCT_RULE_META);
        $product->save_meta_data();

        return true;
    }

    /** A rule is attached to a simple product or variable parent, never a variation. */
    public function get_fresh_rule_product(int $product_id): ?WC_Product
    {
        if ($product_id < 1 || ! function_exists('wc_get_product_object') || ! class_exists('WC_Product_Factory')) {
            return null;
        }
        $type = \WC_Product_Factory::get_product_type($product_id);
        if (! in_array($type, ['simple', 'variable'], true)) {
            return null;
        }
        $product = wc_get_product_object($type, $product_id);
        return $product instanceof WC_Product && $product->exists() ? $product : null;
    }

    /**
     * Return an uncached simple-product object so cart price mutations elsewhere do not
     * become the source price for a new PriceCue calculation.
     */
    public function get_fresh_simple_product(int $product_id): ?WC_Product
    {
        if ($product_id < 1 || ! function_exists('wc_get_product_object') || ! class_exists('WC_Product_Factory')) {
            return null;
        }

        if ('simple' !== \WC_Product_Factory::get_product_type($product_id)) {
            return null;
        }

        $product = wc_get_product_object('simple', $product_id);
        if (! $product instanceof WC_Product || ! $product->exists()) {
            return null;
        }

        return $product;
    }

    public function get_base_price(int $product_id): ?float
    {
        $product = $this->get_fresh_simple_product($product_id);
        if (! $product) {
            return null;
        }

        $price = $product->get_price('edit');
        if ('' === $price || ! is_numeric($price)) {
            return null;
        }

        return max(0.0, (float) $price);
    }

    /**
     * @param array<string,mixed> $rule
     */
    public function format_customer_label(array $rule, int $effective_quantity): string
    {
        $template = 1 === $effective_quantity
            ? (string) ($rule['label_singular'] ?? '{quantity} item')
            : (string) ($rule['label_plural'] ?? '{quantity} items');

        return str_replace('{quantity}', (string) $effective_quantity, $template);
    }
}
