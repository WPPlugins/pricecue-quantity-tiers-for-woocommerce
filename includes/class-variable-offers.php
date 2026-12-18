<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

use WC_Product;
use WC_Cart;

defined('ABSPATH') || exit;

/** Mixed offers for uniformly priced, fully specified variations of one parent. */
final class Variable_Offers
{
    public const MODE = 'exact_bundle';

    private Rule_Repository $rules;
    private Tier_Resolver $resolver;
    private bool $applying = false;
    private array $applied = [];

    public function __construct(Rule_Repository $rules, Tier_Resolver $resolver)
    {
        $this->rules = $rules;
        $this->resolver = $resolver;
    }

    public function register_hooks(): void
    {
        add_action('woocommerce_before_single_variation', [$this, 'render'], 15);
        add_action('template_redirect', [$this, 'handle_add'], 5);
        add_action('woocommerce_before_calculate_totals', [$this, 'apply_prices'], 21);
        add_filter('woocommerce_get_item_data', [$this, 'cart_label'], 21, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'order_meta'], 21, 4);
    }

    public static function scale(): int
    {
        return (int) pow(10, wc_get_price_decimals());
    }

    /** Amount in WooCommerce's smallest currency unit. */
    public static function minor(float $price): int
    {
        $scaled = $price * self::scale();
        return is_finite($scaled) && $scaled >= 0 && $scaled < 1e13 ? (int) round($scaled, 0, PHP_ROUND_HALF_UP) : 0;
    }

    /** Only this new mode is allowed in a variable rule. */
    public static function valid_tiers(array $tiers): bool
    {
        if (! $tiers || count($tiers) > 3) {
            return false;
        }

        $previous = 0;
        $previous_qty = 0;
        foreach (array_values($tiers) as $i => $tier) {
            if (! is_array($tier)) {
                return false;
            }
            $qty = (int) ($tier['threshold'] ?? 0);
            $value = $tier['value'] ?? null;
            $amount = is_numeric($value) ? self::minor((float) $value) : 0;
            if ($qty !== $i + 1 || self::MODE !== ($tier['pricing_mode'] ?? '') ||
                0 !== (int) ($tier['free_qty'] ?? 0) || $amount < $qty ||
                round((float) $value, wc_get_price_decimals()) != (float) $value ||
                $amount < $previous || ($previous_qty && $amount * $previous_qty > $previous * $qty)) {
                return false;
            }

            $previous_qty = $qty;
            $previous = $amount;
        }
        return true;
    }

    /** A price cap also protects against later WooCommerce catalog price reductions. */
    public static function target_minor(array $tier, int $qty, int $base_minor): int
    {
        $threshold = (int) $tier['threshold'];
        if ($qty < 1 || $base_minor < 1 || $threshold < 1 || $qty > 100000000 ||
            $base_minor * $qty > 1e15) {
            return 0;
        }
        $bundle = self::minor((float) $tier['value']);
        return min($base_minor * $qty, (int) round($bundle * ($qty / $threshold), 0, PHP_ROUND_HALF_UP));
    }

    /** Allocate the rounded parent subtotal across real cart lines, without a fee. */
    public static function allocate_minor(int $target, array $quantities): array
    {
        $total_qty = array_sum($quantities);
        if ($total_qty < 1 || $target < 1) {
            return [];
        }
        ksort($quantities, SORT_STRING);
        $seen = 0;
        $allocated = 0;
        $result = [];
        foreach ($quantities as $key => $qty) {
            $seen += $qty;
            $next = (int) round($target * ($seen / $total_qty), 0, PHP_ROUND_HALF_UP);
            $result[$key] = $next - $allocated;
            $allocated = $next;
        }
        return $result;
    }

    /**
     * Use concrete native variation attributes, never browser prices or wildcard matching.
     * All published, priced variations must share the same active price and tax treatment.
     * Out-of-stock variations remain in the catalogue but are not selectable.
     */
    public static function inspect(WC_Product $parent): ?array
    {
        if (! $parent->is_type('variable') || $parent->is_sold_individually()) {
            return null;
        }
        $attributes = $parent->get_variation_attributes();
        if (! $attributes || count($attributes) > 10) {
            return null;
        }
        $schema = [];
        foreach ($attributes as $name => $options) {
            $schema['attribute_' . sanitize_title($name)] = [
                'label' => wc_attribute_label($name, $parent),
                'name'  => $name,
                'options' => [],
            ];
        }
        $children = [];
        $base = null;
        $tax = null;
        $raw_price = null;
        foreach ($parent->get_children() as $id) {
            $child = wc_get_product_object('variation', (int) $id);
            if (! $child || ! $child->exists() || (int) $child->get_parent_id() !== $parent->get_id() || 'publish' !== $child->get_status() || ! $child->variation_is_active()) {
                continue;
            }
            $price = $child->get_price('edit');
            if ('' === $price || ! is_numeric($price) || ! $child->is_purchasable()) {
                continue;
            }
            // Catalog price is expressed in store currency precision.
            $minor = self::minor((float) $price);
            $child_tax = [$child->get_tax_status(), $child->get_tax_class()];
            if ($minor < 1 || round((float) $price, wc_get_price_decimals()) != (float) $price ||
                ($base !== null && ($minor !== $base || (float) $price !== $raw_price || $tax !== $child_tax))) {
                return null;
            }
            $base = $minor;
            $raw_price = (float) $price;
            $tax = $child_tax;
            $values = $child->get_variation_attributes();
            foreach ($schema as $key => &$entry) {
                if (! isset($values[$key]) || '' === (string) $values[$key]) {
                    return null; // Any-attribute variations are not supported in this release.
                }
                $value = (string) $values[$key];
                $label = $value;
                if (taxonomy_exists($entry['name'])) {
                    $term = get_term_by('slug', $value, $entry['name']);
                    if ($term && ! is_wp_error($term)) {
                        $label = $term->name;
                    }
                }
                $entry['options'][$value] = $label;
            }
            unset($entry);
            $max = (int) $child->get_max_purchase_quantity();
            $max = $child->is_sold_individually() ? 1 : $max;
            $stock_id = (int) $child->get_stock_managed_by_id();
            $stock_owner = $stock_id === (int) $id ? $child : wc_get_product($stock_id);
            $stock_capacity = $stock_owner && $stock_owner->managing_stock() && ! $stock_owner->backorders_allowed()
                ? max(0, min(3, (int) $stock_owner->get_stock_quantity())) : 3;
            $children[(int) $id] = [
                'id' => (int) $id,
                'attributes' => $values,
                'product' => $child,
                'stock_id' => $stock_id,
                'stock_capacity' => $stock_capacity,
                'capacity' => $child->is_in_stock() && $child->get_min_purchase_quantity() <= 1
                    ? ($max < 0 ? 3 : min(3, max(0, $max))) : 0,
            ];
        }
        if (! $children || null === $base) {
            return null;
        }
        return ['base_minor' => $base, 'children' => $children, 'attributes' => $schema];
    }

    private function context(int $product_id): ?array
    {
        $parent = $this->rules->get_fresh_rule_product($product_id);
        if (! $parent || ! $parent->is_type('variable')) {
            return null;
        }
        $rule = $this->rules->get_rule_for_product($product_id);
        if (! $rule || ! self::valid_tiers($rule['tiers'])) {
            return null;
        }
        $catalog = self::inspect($parent);
        return null === $catalog ? null : ['parent' => $parent, 'rule' => $rule, 'catalog' => $catalog];
    }

    /** PHP storefront text with escaped merchant strings and native price markup. */
    private function format(array $rule, string $key, string $fallback, array $tokens): string
    {
        $custom = $rule['storefront_formats'][$key] ?? '';
        return strtr(esc_html('' !== $custom ? $custom : $fallback), $tokens);
    }

    public function render(): void
    {
        global $product;
        if (! $product instanceof WC_Product || ! $product->is_type('variable') ||
            ! is_product() || (int) get_queried_object_id() !== $product->get_id()) {
            return;
        }
        $context = $this->context($product->get_id());
        if (! $context) {
            return;
        }
        $rule = $context['rule'];
        $catalog = $context['catalog'];
        $references = $catalog['children'];
        $reference = reset($references)['product'];
        $variations = [];
        foreach ($catalog['children'] as $entry) {
            unset($entry['product']);
            $variations[] = $entry;
        }
        $cards = [];
        foreach ($rule['tiers'] as $tier) {
            $qty = (int) $tier['threshold'];
            $total = self::target_minor($tier, $qty, $catalog['base_minor']) / self::scale();
            if ($total <= 0) {
                return;
            }
            // WooCommerce controls the tax display mode; bundle price is a catalog amount.
            $display = (float) wc_get_price_to_display($reference, ['price' => $total / $qty, 'qty' => $qty]);
            $regular = (float) wc_get_price_to_display($reference, ['price' => $catalog['base_minor'] / self::scale(), 'qty' => $qty]);
            $savings = max(0.0, $regular - $display);
            $tokens = [
                '{price}' => wc_price($display / $qty),
                '{total_qty}' => (string) $qty,
                '{buy_qty}' => (string) $qty,
                '{free_qty}' => '0',
            ];
            $cards[] = [
                'qty' => $qty,
                'title' => '' !== trim((string) $tier['title']) ? $tier['title'] : sprintf(
                    /* translators: %d: purchased quantity. */
                    __('Buy %d', 'pricecue-quantity-tiers-for-woocommerce'), $qty
                ),
                'badge' => $tier['badge'],
                'total' => wc_price($display),
                'summary' => $this->format($rule, $qty === 1 ? 'single_unit_price' : 'unit_price',
                    $qty === 1 ? __('{price} each', 'pricecue-quantity-tiers-for-woocommerce') : __('{total_qty} in total, {price} each', 'pricecue-quantity-tiers-for-woocommerce'), $tokens),
                'compare' => $savings > 0 ? wc_price($regular) : '',
                'savings' => $savings > 0 ? $this->format($rule, 'savings', __('Save {savings}', 'pricecue-quantity-tiers-for-woocommerce'), ['{savings}' => wc_price($savings)]) : '',
            ];
        }
        $unit_label = $rule['storefront_formats']['variation_item'] ?: __('Item {quantity}', 'pricecue-quantity-tiers-for-woocommerce');
        $config = [
            'product' => $product->get_id(),
            'action' => get_permalink($product->get_id()),
            'nonce' => wp_create_nonce('pcqt_variable_add_' . $product->get_id()),
            'attributes' => $catalog['attributes'],
            'variations' => $variations,
            'itemLabel' => $unit_label,
            'unavailable' => __('Not enough available stock for this offer. Choose another combination.', 'pricecue-quantity-tiers-for-woocommerce'),
            'choose' => __('Choose your product options above first.', 'pricecue-quantity-tiers-for-woocommerce'),
        ];
        wp_enqueue_style('pcqt-frontend', PCQT_URL . 'assets/css/frontend.css', [], PCQT_VERSION);
        wp_enqueue_style('pcqt-variable', PCQT_URL . 'assets/css/variable.css', ['pcqt-frontend'], PCQT_VERSION);
        wp_enqueue_script('pcqt-variable', PCQT_URL . 'assets/js/variable.js', ['jquery', 'wc-add-to-cart-variation'], PCQT_VERSION, true);
        include PCQT_PATH . 'templates/variable-selector.php';
    }

    /** Add the selected set via native WooCommerce cart operations, with rollback on failure. */
    public function handle_add(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['pcqt_variable_add'])) {
            return;
        }
        $raw_id = $_POST['pcqt_variable_add'];
        $product_id = is_string($raw_id) && ctype_digit($raw_id) ? (int) $raw_id : 0;
        $nonce = isset($_POST['pcqt_variable_nonce']) && is_string($_POST['pcqt_variable_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['pcqt_variable_nonce'])) : '';
        if ($product_id < 1 || ! wp_verify_nonce($nonce, 'pcqt_variable_add_' . $product_id)) {
            wp_die(esc_html__('Please refresh the product page and try again.', 'pricecue-quantity-tiers-for-woocommerce'), '', ['response' => 403]);
        }
        $redirect = get_permalink($product_id) ?: wc_get_cart_url();
        $context = $this->context($product_id);
        $cart = WC()->cart;
        $selected = isset($_POST['pcqt_variations']) && is_array($_POST['pcqt_variations']) ? wp_unslash($_POST['pcqt_variations']) : [];
        $qty = count($selected);
        $error = __('The selected offer is no longer available. Please choose again.', 'pricecue-quantity-tiers-for-woocommerce');
        $tier = $context ? $this->resolver->resolve($context['rule']['tiers'], $qty) : null;
        if (! $cart instanceof WC_Cart || ! $context || ! $tier || $qty !== (int) $tier['threshold'] || $qty > 3) {
            wc_add_notice($error, 'error');
            wp_safe_redirect($redirect);
            exit;
        }
        $children = $context['catalog']['children'];
        $counts = [];
        foreach ($selected as $raw) {
            if (! is_string($raw) || ! ctype_digit($raw) || ! isset($children[(int) $raw])) {
                wc_add_notice($error, 'error');
                wp_safe_redirect($redirect);
                exit;
            }
            $id = (int) $raw;
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        $before = $cart->get_cart_contents();
        // Preserve the old data objects as well as their quantities for rollback.
        $snapshot = [];
        foreach ($before as $key => $item) {
            $snapshot[$key] = $item;
            if (isset($item['data']) && $item['data'] instanceof WC_Product) {
                $snapshot[$key]['data'] = clone $item['data'];
                if (isset($this->applied[$key]) && $item['data'] === $this->applied[$key]['object']) {
                    $fresh = wc_get_product_object('variation', $item['data']->get_id());
                    if ($fresh && '' !== $fresh->get_price('edit')) {
                        $snapshot[$key]['data']->set_price($fresh->get_price('edit'));
                    }
                }
            }
        }
        try {
            $existing = $cart->get_cart_item_quantities();
            $stock_counts = [];
            foreach ($counts as $id => $number) {
                $entry = $children[$id];
                $child = $entry['product'];
                $stock_id = $entry['stock_id'];
                $stock_counts[$stock_id] = ($stock_counts[$stock_id] ?? 0) + $number;
                if ($entry['capacity'] < $number || ! $child->is_purchasable() ||
                    ! apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $number, $id, $entry['attributes'])) {
                    throw new \RuntimeException($error);
                }
            }
            foreach ($counts as $id => $number) {
                $entry = $children[$id];
                $stock_id = $entry['stock_id'];
                if (! $entry['product']->has_enough_stock(($existing[$stock_id] ?? 0) + $stock_counts[$stock_id])) {
                    throw new \RuntimeException(__('Not enough stock for the complete offer.', 'pricecue-quantity-tiers-for-woocommerce'));
                }
            }
            foreach ($counts as $id => $number) {
                if (! $cart->add_to_cart($product_id, $number, $id, $children[$id]['attributes'])) {
                    throw new \RuntimeException($error);
                }
            }
            $added = [];
            foreach ($cart->get_cart_contents() as $key => $item) {
                $id = (int) ($item['variation_id'] ?? 0);
                if ((int) ($item['product_id'] ?? 0) !== $product_id || ! isset($counts[$id])) {
                    continue;
                }
                $added[$id] = ($added[$id] ?? 0) + (int) $item['quantity'] - (int) ($before[$key]['quantity'] ?? 0);
            }
            foreach ($counts as $id => $number) {
                if (($added[$id] ?? 0) !== $number) {
                    throw new \RuntimeException($error);
                }
            }
            $cart->calculate_totals();
            // Use the native notice path, including wc_add_to_cart_message_html.
            wc_add_to_cart_message([$product_id => $qty], true);
            $custom_redirect = apply_filters('woocommerce_add_to_cart_redirect', false, $context['parent']);
            if (is_string($custom_redirect) && '' !== $custom_redirect) {
                $redirect = $custom_redirect;
            } elseif ('yes' === get_option('woocommerce_cart_redirect_after_add')) {
                $redirect = wc_get_cart_url();
            }
        } catch (\Throwable $exception) {
            // Undo only this request's attempted additions; native stock checks remain authoritative.
            $cart->set_cart_contents($snapshot);
            $cart->calculate_totals();
            wc_add_notice(__('The complete offer could not be added. Your previous cart has been restored.', 'pricecue-quantity-tiers-for-woocommerce'), 'error');
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /** Aggregate actual whole-unit cart lines per parent, and price only eligible groups. */
    private function groups(WC_Cart $cart): array
    {
        $groups = [];
        foreach ($cart->get_cart() as $key => $item) {
            $parent_id = (int) ($item['product_id'] ?? 0);
            $id = (int) ($item['variation_id'] ?? 0);
            if ($parent_id < 1 || $id < 1) {
                continue;
            }
            if (! array_key_exists($parent_id, $groups)) {
                $ctx = $this->context($parent_id);
                $groups[$parent_id] = $ctx ? ['context' => $ctx, 'lines' => [], 'valid' => true] : null;
            }
            if (! $groups[$parent_id]) {
                continue;
            }
            $qty = $item['quantity'] ?? 0;
            if (! is_numeric($qty) || (float) $qty !== (float) (int) $qty || $qty < 1 ||
                ! isset($groups[$parent_id]['context']['catalog']['children'][$id]) ||
                ! isset($item['data']) || ! $item['data'] instanceof WC_Product ||
                $item['data']->get_id() !== $id) {
                $groups[$parent_id]['valid'] = false;
                continue;
            }
            $groups[$parent_id]['lines'][$key] = (int) $qty;
        }
        return array_filter($groups, static function ($group): bool {
            return is_array($group) && $group['valid'] && ! empty($group['lines']);
        });
    }

    public function apply_prices(WC_Cart $cart): void
    {
        if ($this->applying) {
            return;
        }
        $this->applying = true;
        try {
            $contents = $cart->get_cart_contents();
            $changed = false;
            // Restore only prices previously applied by this instance, if eligibility is lost.
            foreach ($this->applied as $key => $prior) {
                if (isset($contents[$key]['data']) && $contents[$key]['data'] === $prior['object']) {
                    $fresh = wc_get_product_object('variation', $prior['object']->get_id());
                    if ($fresh && '' !== $fresh->get_price('edit')) {
                        $contents[$key]['data']->set_price($fresh->get_price('edit'));
                        $changed = true;
                    }
                }
            }
            $this->applied = [];
            foreach ($this->groups($cart) as $group) {
                $ctx = $group['context'];
                $qty = array_sum($group['lines']);
                $tier = $this->resolver->resolve($ctx['rule']['tiers'], $qty);
                $target = $tier ? self::target_minor($tier, $qty, $ctx['catalog']['base_minor']) : 0;
                if ($target < 1) {
                    continue;
                }
                $allocation = self::allocate_minor($target, $group['lines']);
                foreach ($allocation as $key => $line_minor) {
                    // Clone so two cart lines never share one mutable product price.
                    $data = clone $contents[$key]['data'];
                    $unit = $line_minor / self::scale() / $group['lines'][$key];
                    $data->set_price(number_format($unit, 12, '.', ''));
                    $contents[$key]['data'] = $data;
                    $changed = true;
                    $this->applied[$key] = [
                        'object' => $data, 'rule' => $ctx['rule'], 'tier' => $tier,
                        'quantity' => $qty, 'line_minor' => $line_minor,
                    ];
                }
            }
            if ($changed) {
                $cart->set_cart_contents($contents);
            }
        } finally {
            $this->applying = false;
        }
    }

    public function cart_label(array $metadata, array $item): array
    {
        if (empty($item['variation_id']) || ! isset($item['data'])) {
            return $metadata;
        }
        foreach ($this->applied as $key => $entry) {
            if ($item['data'] === $entry['object']) {
                $metadata[] = [
                    'key' => $entry['rule']['label_key'],
                    'value' => $this->rules->format_customer_label($entry['rule'], (int) $item['quantity']),
                ];
                break;
            }
        }
        return $metadata;
    }

    public function order_meta($item, string $key, array $values, $order): void
    {
        if (empty($values['variation_id']) || ! isset($this->applied[$key])) {
            return;
        }
        $entry = $this->applied[$key];
        if (! isset($values['data']) || $values['data'] !== $entry['object']) {
            return;
        }
        // Visible text describes this line; hidden pricing metadata still describes the parent group.
        $item->add_meta_data($entry['rule']['label_key'], $this->rules->format_customer_label($entry['rule'], (int) $values['quantity']), true);
        $item->add_meta_data('_pcqt_rule_id', (int) $entry['rule']['id'], true);
        $item->add_meta_data('_pcqt_tier_threshold', (int) $entry['tier']['threshold'], true);
        $item->add_meta_data('_pcqt_effective_quantity', $entry['quantity'], true);
        $item->add_meta_data('_pcqt_unit_price', $entry['object']->get_price('edit'), true);
        $item->add_meta_data('_pcqt_pricing_mode', self::MODE, true);
        $item->add_meta_data('_pcqt_version', PCQT_VERSION, true);
    }
}
