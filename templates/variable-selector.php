<?php
/**
 * Mixed variation offers inside the original WooCommerce variation form.
 * No replacement form or button is rendered.
 */
defined('ABSPATH') || exit;
?>
<div class="pcqt-selector pcqt-variable-selector" data-pcqt-variable
    data-config="<?php echo esc_attr(wp_json_encode($config)); ?>" hidden>
    <div class="pcqt-selector__heading"><span><?php echo esc_html($rule['heading']); ?></span></div>
    <div class="pcqt-tier-list" role="radiogroup" aria-label="<?php esc_attr_e('Quantity pricing options', 'pricecue-quantity-tiers-for-woocommerce'); ?>">
        <?php foreach ($cards as $card) : ?>
            <div class="pcqt-variable-offer" data-offer="<?php echo esc_attr((string) $card['qty']); ?>">
                <label class="pcqt-tier-card">
                    <input type="radio" class="pcqt-tier-card__radio" name="pcqt_offer"
                        value="<?php echo esc_attr((string) $card['qty']); ?>">
                    <span class="pcqt-tier-card__content">
                        <span class="pcqt-tier-card__info">
                            <span class="pcqt-tier-card__title-line">
                                <span class="pcqt-tier-card__title"><?php echo esc_html($card['title']); ?></span>
                                <?php if ('' !== trim($card['badge'])) : ?>
                                    <span class="pcqt-tier-card__badge"><?php echo esc_html($card['badge']); ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="pcqt-tier-card__unit"><?php echo wp_kses_post($card['summary']); ?></span>
                        </span>
                        <span class="pcqt-tier-card__pricing">
                            <span class="pcqt-tier-card__total-row">
                                <strong class="pcqt-tier-card__total" data-offer-price><?php echo wp_kses_post($card['total']); ?></strong>
                                <?php if ('' !== $card['compare']) : ?>
                                    <del class="pcqt-tier-card__compare"><?php echo wp_kses_post($card['compare']); ?></del>
                                <?php endif; ?>
                            </span>
                            <?php if ('' !== $card['savings']) : ?>
                                <span class="pcqt-tier-card__savings"><?php echo wp_kses_post($card['savings']); ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                </label>
                <div class="pcqt-variable-panel" data-variation-panel hidden></div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="pcqt-variable-message" role="status" aria-live="polite" data-variation-message hidden></p>
</div>
