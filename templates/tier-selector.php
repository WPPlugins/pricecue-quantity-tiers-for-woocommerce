<?php
/**
 * PriceCue quantity tier selector.
 *
 * @var array<int,array<string,mixed>> $pcqt_cards
 * @var int $pcqt_product_id
 * @var string $pcqt_heading
 * @var array<string,string> $pcqt_storefront_formats
 */

defined('ABSPATH') || exit;

// Escape merchant text separately from WooCommerce's formatted price markup.
$pcqt_render_format = static function (string $key, array $replacements, callable $default) use ($pcqt_storefront_formats): string {
    $format = $pcqt_storefront_formats[$key] ?? '';
    return '' === $format ? $default($replacements) : strtr(esc_html($format), $replacements);
};
?>
<div class="pcqt-selector" data-pcqt-selector hidden>
    <div class="pcqt-selector__heading">
        <span><?php echo esc_html($pcqt_heading); ?></span>
    </div>

    <div class="pcqt-tier-list" role="radiogroup" aria-label="<?php esc_attr_e('Quantity pricing options', 'pricecue-quantity-tiers-for-woocommerce'); ?>">
        <?php foreach ($pcqt_cards as $pcqt_card) : ?>
            <?php
            $pcqt_threshold     = (int) $pcqt_card['threshold'];
            $pcqt_single_unit   = 1 === (int) $pcqt_card['total_qty'];
            $pcqt_available     = ! empty($pcqt_card['available']);
            $pcqt_regular_total = (float) $pcqt_card['regular_total'];
            $pcqt_tier_total    = (float) $pcqt_card['tier_total'];
            $pcqt_discount      = $pcqt_regular_total > $pcqt_tier_total;
            $pcqt_savings       = $pcqt_discount ? max(0.0, $pcqt_regular_total - $pcqt_tier_total) : 0.0;
            ?>
            <label class="pcqt-tier-card<?php echo $pcqt_available ? '' : ' is-disabled'; ?>">
                <input
                    type="radio"
                    class="pcqt-tier-card__radio"
                    name="pcqt_visual_tier_<?php echo esc_attr((string) $pcqt_product_id); ?>"
                    value="<?php echo esc_attr((string) $pcqt_threshold); ?>"
                    data-pcqt-threshold="<?php echo esc_attr((string) $pcqt_threshold); ?>"
                    <?php disabled(! $pcqt_available); ?>
                />

                <span class="pcqt-tier-card__content">
                    <span class="pcqt-tier-card__info">
                        <span class="pcqt-tier-card__title-line">
                            <span class="pcqt-tier-card__title"><?php echo esc_html((string) $pcqt_card['title']); ?></span>
                            <?php if ('' !== trim((string) $pcqt_card['badge'])) : ?>
                                <span class="pcqt-tier-card__badge"><?php echo esc_html((string) $pcqt_card['badge']); ?></span>
                            <?php endif; ?>
                        </span>

                        <span class="pcqt-tier-card__unit">
                            <?php
                            echo wp_kses_post(
                                $pcqt_render_format(
                                    $pcqt_single_unit ? 'single_unit_price' : 'unit_price',
                                    [
                                        '{price}' => wc_price((float) $pcqt_card['unit_price']),
                                        '{buy_qty}' => (string) $pcqt_threshold,
                                        '{free_qty}' => (string) $pcqt_card['free_qty'],
                                        '{total_qty}' => (string) $pcqt_card['total_qty'],
                                    ],
                                    $pcqt_single_unit
                                        ? static fn(array $values): string => sprintf(
                                            /* translators: %s: formatted unit price. */
                                            __('%s each', 'pricecue-quantity-tiers-for-woocommerce'),
                                            $values['{price}']
                                        )
                                        : static fn(array $values): string => sprintf(
                                            /* translators: 1: total units received, 2: formatted effective unit price. */
                                            __('%1$s in total, %2$s each', 'pricecue-quantity-tiers-for-woocommerce'),
                                            $values['{total_qty}'],
                                            $values['{price}']
                                        )
                                )
                            );
                            ?>
                        </span>
                    </span>

                    <span class="pcqt-tier-card__pricing">
                        <span class="pcqt-tier-card__total-row">
                            <strong class="pcqt-tier-card__total"><?php echo wp_kses_post(wc_price($pcqt_tier_total)); ?></strong>
                            <?php if ($pcqt_discount) : ?>
                                <del class="pcqt-tier-card__compare"><?php echo wp_kses_post(wc_price($pcqt_regular_total)); ?></del>
                            <?php endif; ?>
                        </span>

                        <?php if ($pcqt_savings > 0.0) : ?>
                            <span class="pcqt-tier-card__savings">
                                <?php
                                echo wp_kses_post(
                                    $pcqt_render_format(
                                        'savings',
                                        ['{savings}' => wc_price($pcqt_savings)],
                                        static fn(array $values): string => sprintf(
                                            /* translators: %s formatted savings amount */
                                            __('Save %s', 'pricecue-quantity-tiers-for-woocommerce'),
                                            $values['{savings}']
                                        )
                                    )
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                    </span>
                </span>
            </label>
        <?php endforeach; ?>
    </div>

</div>
