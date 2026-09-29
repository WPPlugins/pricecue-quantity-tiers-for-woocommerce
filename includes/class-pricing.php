<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

defined('ABSPATH') || exit;

final class Pricing
{
    public const MODE_UNIT_PRICE     = 'unit_price';
    public const MODE_PERCENTAGE     = 'percentage';
    public const MODE_FIXED_DISCOUNT = 'fixed_discount';

    /**
     * @param array<string,mixed> $tier
     */
    public function calculate_unit_price(float $base_price, array $tier): float
    {
        $base_price = max(0.0, $base_price);
        $mode       = sanitize_key((string) ($tier['pricing_mode'] ?? ''));
        $value      = isset($tier['value']) && is_numeric($tier['value']) ? (float) $tier['value'] : 0.0;

        switch ($mode) {
            case self::MODE_PERCENTAGE:
                if ($value >= 100.0) {
                    $computed = $base_price;
                    break;
                }
                $value    = max(0.0, $value);
                $computed = $base_price * (1 - ($value / 100));
                break;

            case self::MODE_FIXED_DISCOUNT:
                if ($value >= $base_price) {
                    $computed = $base_price;
                    break;
                }
                $computed = $base_price - max(0.0, $value);
                break;

            case self::MODE_UNIT_PRICE:
            default:
                if ($value <= 0.0) {
                    $computed = $base_price;
                    break;
                }
                $computed = $value;
                break;
        }

        // Quantity pricing must never raise the current WooCommerce catalog/sale price.
        $computed = min($base_price, max(0.0, $computed));

        if (function_exists('wc_format_decimal') && function_exists('wc_get_price_decimals')) {
            return (float) wc_format_decimal($computed, wc_get_price_decimals());
        }

        return round($computed, 2);
    }
}
